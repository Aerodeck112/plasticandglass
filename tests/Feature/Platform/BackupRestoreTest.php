<?php

namespace Tests\Feature\Platform;

use App\Enums\BackupStatus;
use App\Enums\BackupType;
use App\Filament\Pages\Platform\Backups;
use App\Models\Backup;
use App\Models\User;
use App\Platform\Backup\BackupManager;
use App\Platform\Backup\SecretStream;
use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * Real backup → damage → restore round trips on a FILE-based SQLite database (a restore cannot run
 * inside the transaction RefreshDatabase would open). The MariaDB round trip is exercised manually –
 * see docs/BACKUP_RESTORE_GUIDE.md („Ce a fost testat”).
 */
class BackupRestoreTest extends PlatformTestCase
{
    private string $originalStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalStorage = storage_path();
        // Uploaded files live under storage/app/{public,private}: isolate them per process.
        foreach (['framework/cache/data', 'framework/views', 'framework/sessions', 'logs'] as $dir) {
            mkdir($this->tmp.'/storage/'.$dir, 0755, true);
        }
        app()->useStoragePath($this->tmp.'/storage');

        touch($this->tmp.'/db.sqlite');
        config(['database.connections.sqlite.database' => $this->tmp.'/db.sqlite', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
        $this->seedRoles();
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        app()->useStoragePath($this->originalStorage);

        parent::tearDown();
    }

    private function seedData(): User
    {
        $user = $this->userWithRole('super-admin');
        file_put_contents(storage_path('app/public/photo.bin'), random_bytes(70000));
        mkdir(storage_path('app/private/claims/7'), 0755, true);
        file_put_contents(storage_path('app/private/claims/7/act.pdf'), '%PDF-1.4 document privat șț');
        mkdir(storage_path('app/private/updates'), 0755, true);
        file_put_contents(storage_path('app/private/updates/skip.txt'), 'never in a backup');
        app(Settings::class)->set('company.phone', '0700 000 000');

        return $user;
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        $out = ['users' => json_encode(DB::table('users')->orderBy('id')->get(['id', 'email', 'password'])), 'settings' => (string) settings('company.phone')];

        foreach (['app/public/photo.bin', 'app/private/claims/7/act.pdf'] as $file) {
            $out[$file] = is_file(storage_path($file)) ? hash_file('sha256', storage_path($file)) : 'missing';
        }

        return $out;
    }

    private function damage(): void
    {
        DB::table('users')->update(['email' => 'changed@example.test']);
        DB::table('settings')->where('group', 'company')->delete();
        DB::statement('CREATE TABLE junk_after_backup (id INTEGER)');
        settings()->flush();
        unlink(storage_path('app/public/photo.bin'));
        file_put_contents(storage_path('app/private/claims/7/act.pdf'), 'overwritten');
        file_put_contents(storage_path('app/public/stray.txt'), 'created after the backup');
    }

    public function test_encrypted_full_backup_is_verified_and_restores_database_and_files(): void
    {
        $user = $this->seedData();
        app(Settings::class)->setEncrypted('backup.encryption_password', 'o parolă lungă de test');
        $manager = app(BackupManager::class);
        $before = $this->snapshot();

        $backup = $manager->create(BackupType::Full, userId: $user->id, options: ['upload' => false]);

        $this->assertSame(BackupStatus::Completed, $backup->status, (string) $backup->error);
        $this->assertTrue($backup->is_encrypted);
        $path = $manager->path($backup);
        $this->assertStringStartsWith($this->tmp.'/backups/', $path);
        $this->assertTrue(SecretStream::isEncryptedFile($path));
        $this->assertSame(hash_file('sha256', $path), $backup->sha256);
        $this->assertStringNotContainsString('document privat', (string) file_get_contents($path));
        $this->assertFileExists($this->tmp.'/backups/.htaccess');
        $this->assertSame([], glob($this->tmp.'/backups/.work/job-*') ?: [], 'work directory is cleaned up');

        $verification = $manager->verify($backup);
        $this->assertTrue($verification['ok'], implode(' ', $verification['errors']));
        $this->assertGreaterThanOrEqual(2, $verification['files']);
        $this->assertGreaterThan(20, $verification['tables']);

        $this->damage();
        $this->assertNotSame($before, $this->snapshot());

        $result = $manager->restore($backup->fresh(), $user->id);

        $this->assertTrue($result['ok'], implode(' | ', $result['steps']));
        $this->assertSame($before, $this->snapshot());
        $this->assertFileDoesNotExist(storage_path('app/public/stray.txt'));
        $this->assertFileExists(storage_path('app/private/updates/skip.txt'), 'the updater area is never touched by restore');
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('junk_after_backup'));
        $this->assertFalse(app()->isDownForMaintenance());

        // The state before the restore was kept as a safety backup, and the index knows both archives.
        $this->assertNotNull($result['safety_backup']);
        $this->assertFileExists($this->tmp.'/backups/'.$result['safety_backup']);
        $this->assertSame(2, Backup::query()->where('status', BackupStatus::Completed->value)->count());
        $this->assertNotNull(Backup::query()->where('filename', $backup->filename)->value('restored_at'));
    }

    public function test_wrong_password_fails_cleanly_and_changes_nothing(): void
    {
        $user = $this->seedData();
        $settings = app(Settings::class);
        $settings->setEncrypted('backup.encryption_password', 'parola corectă 12345');
        $manager = app(BackupManager::class);
        $backup = $manager->create(BackupType::Full, userId: $user->id, options: ['upload' => false]);
        $this->damage();
        $damaged = $this->snapshot();

        $settings->setEncrypted('backup.encryption_password', 'parola greșită 12345');

        $verification = $manager->verify($backup->fresh());
        $this->assertFalse($verification['ok']);

        $result = $manager->restore($backup->fresh(), $user->id, ['safety_backup' => false]);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('parolă greșită', implode(' ', $result['steps']));
        $this->assertSame($damaged, $this->snapshot(), 'a failed decryption must not touch data');
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('junk_after_backup'));
        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertSame([], glob($this->tmp.'/backups/.work/restore-*') ?: [], 'no decrypted leftovers');
    }

    public function test_tampered_archive_is_detected_and_not_restored(): void
    {
        $user = $this->seedData();
        $manager = app(BackupManager::class);
        $backup = $manager->create(BackupType::Database, userId: $user->id, options: ['upload' => false]);
        $this->assertFalse($backup->is_encrypted);

        $path = $manager->path($backup);
        $bytes = (string) file_get_contents($path);
        $bytes[intdiv(strlen($bytes), 2)] = chr(ord($bytes[intdiv(strlen($bytes), 2)]) ^ 0xFF);
        file_put_contents($path, $bytes);

        $this->assertFalse($manager->verify($backup)['ok']);

        $before = $this->snapshot();
        $result = $manager->restore($backup->fresh(), $user->id, ['safety_backup' => false]);
        $this->assertFalse($result['ok']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_time_boxed_backup_resumes_across_slices(): void
    {
        $user = $this->seedData();
        config(['platform.backup.chunk_rows' => 5, 'platform.backup.files_per_slice' => 1]);
        $manager = app(BackupManager::class);
        $backup = $manager->start(BackupType::Full, userId: $user->id, options: ['upload' => false]);

        $slices = 0;

        while (! $manager->advance($backup, 0.0)) {
            $this->assertLessThan(2000, ++$slices, 'backup must finish');
            $this->assertNotNull($manager->progress($backup));
        }

        $this->assertGreaterThan(3, $slices, 'the work was really split into several requests');
        $this->assertSame(BackupStatus::Completed, $backup->fresh()->status, (string) $backup->fresh()->error);
        $this->assertTrue($manager->verify($backup->fresh())['ok']);
    }

    public function test_backup_page_permissions_and_typed_restore_confirmation(): void
    {
        $super = $this->seedData();
        $admin = $this->userWithRole('admin');     // has backups.* but NOT backups.restore
        $limited = $this->userWithRole('limited');
        $manager = app(BackupManager::class);
        $backup = $manager->create(BackupType::Database, userId: $super->id, options: ['upload' => false]);

        $this->actingAs($limited);
        $this->assertFalse(Backups::canAccess());
        Livewire::test(Backups::class)->assertForbidden();
        $this->get(route('platform.backups.download', ['backup' => $backup->id]))->assertForbidden();

        $this->actingAs($admin);
        Livewire::test(Backups::class)
            ->assertOk()
            ->assertSee($backup->filename)
            ->assertSee('NECRIPTATE')
            ->assertActionHidden('restore', ['backup' => $backup->id])
            ->callAction('verify', arguments: ['backup' => $backup->id])
            ->assertSet('lastVerification.ok', true);

        $this->actingAs($super);
        DB::table('users')->where('id', $limited->id)->update(['name' => 'Modificat după backup']);

        Livewire::test(Backups::class)
            ->assertActionVisible('restore', ['backup' => $backup->id])
            ->callAction('restore', ['confirmation' => 'restaureaza', 'understood' => true], ['backup' => $backup->id])
            ->assertHasActionErrors(['confirmation']);
        $this->assertSame('Modificat după backup', DB::table('users')->where('id', $limited->id)->value('name'));

        Livewire::test(Backups::class)
            ->callAction('restore', ['confirmation' => 'RESTAUREAZA', 'understood' => true], ['backup' => $backup->id])
            ->assertHasNoActionErrors()
            ->assertSet('lastRestore.ok', true);
        $this->assertNotSame('Modificat după backup', DB::table('users')->where('id', $limited->id)->value('name'));

        // The restored database predates the backup's own row: the index is rebuilt from the files on disk.
        $restored = Backup::query()->where('filename', $backup->filename)->firstOrFail();
        $this->assertSame(BackupStatus::Completed, $restored->status, 'the archive that was restored is not left as "running"');
        $response = $this->actingAs($super)->get(route('platform.backups.download', ['backup' => $restored->id]));
        $response->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_backup_settings_keep_secrets_write_only(): void
    {
        $super = $this->seedData();
        $this->actingAs($super);

        $component = Livewire::test(Backups::class)
            ->set('data.encryption_password', 'parola-mea-foarte-lunga')
            ->set('data.keep_daily', 10)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('data.encryption_password', null);

        $this->assertStringNotContainsString('parola-mea-foarte-lunga', $component->html());
        $this->assertSame('parola-mea-foarte-lunga', settings('backup.encryption_password'));
        $this->assertTrue(app(Settings::class)->isEncrypted('backup.encryption_password'));
        $this->assertStringNotContainsString('parola-mea-foarte-lunga', (string) DB::table('settings')->where('key', 'encryption_password')->value('value'));
        $this->assertSame(10, (int) settings('backup.keep_daily'));
        $this->assertTrue(app(BackupManager::class)->encryptionEnabled());

        $this->actingAs($this->userWithRole('limited'));
        Livewire::test(Backups::class)->assertForbidden();
    }
}
