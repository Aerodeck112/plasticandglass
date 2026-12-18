<?php

namespace Tests\Feature\Platform;

use App\Filament\Pages\Platform\Updates;
use App\Platform\Update\PackageBuilder;
use App\Platform\Update\PackageManifest;
use App\Platform\Update\PackageVerifier;
use App\Platform\Update\UpdateException;
use App\Platform\Update\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

/**
 * Update package verification: everything that must be rejected BEFORE a single file is written.
 * (The full apply / automatic rollback flow replaces application files and is exercised end to end
 * in a scratch installation – see docs/UPDATE_SYSTEM_GUIDE.md „Ce a fost testat”.)
 */
class UpdatePackageTest extends PlatformTestCase
{
    use RefreshDatabase;

    private string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();

        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = base64_encode(sodium_crypto_sign_secretkey($pair));
        config(['platform.update_public_key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'platform.allow_unsigned_updates' => false, 'platform.version' => '1.0.0']);
    }

    /**
     * @param  array<string, string>  $files  payload path => content
     * @param  array<string, mixed>  $manifestOverrides
     * @param  null|callable(ZipArchive, string): void  $tweak
     */
    private function package(array $files = ['app/E2e/Hello.php' => '<?php // hello'], array $manifestOverrides = [], bool|string $sign = true, ?callable $tweak = null): string
    {
        $entries = [];

        foreach ($files as $path => $content) {
            $entries[$path] = ['sha256' => hash('sha256', $content), 'size' => strlen($content)];
        }

        $manifest = json_encode($manifestOverrides + [
            'format' => 1, 'name' => 'plasticandglass', 'type' => 'update', 'version' => '1.0.1', 'min_from_version' => '1.0.0',
            'requires' => ['php' => '8.3.0', 'extensions' => ['sodium']], 'files' => $entries, 'removed' => [], 'migrations' => false, 'changelog' => 'Test',
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $path = $this->tmp.'/pkg-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('manifest.json', $manifest);

        if ($sign !== false) {
            $zip->addFromString('manifest.sig', is_string($sign) ? $sign : PackageBuilder::sign($manifest, $this->secretKey));
        }

        foreach ($files as $name => $content) {
            $zip->addFromString('payload/'.$name, $content);
        }

        if ($tweak) {
            $tweak($zip, $manifest);
        }

        $zip->close();

        return $path;
    }

    private function assertRejected(string $package, string $needle = ''): void
    {
        try {
            app(Updater::class)->stage($package);
            $this->fail('The package must be rejected.');
        } catch (UpdateException $e) {
            if ($needle !== '') {
                $this->assertStringContainsStringIgnoringCase($needle, $e->getMessage());
            }
        }

        $this->assertNull(app(Updater::class)->current(), 'nothing may stay staged');
        $this->assertSame([], glob($this->tmp.'/updates/*/package.zip') ?: [], 'rejected packages are not kept');
        $this->assertFileDoesNotExist(base_path('app/E2e/Hello.php'));
    }

    public function test_a_valid_signed_package_is_staged_but_nothing_is_installed(): void
    {
        $result = app(PackageVerifier::class)->verify($this->package());
        $this->assertTrue($result['signed']);

        $state = app(Updater::class)->stage($this->package());

        $this->assertSame('staged', $state['status']);
        $this->assertSame(['1.0.0', '1.0.1'], [$state['from_version'], $state['to_version']]);
        $this->assertSame(['new' => 1, 'changed' => 0, 'removed' => 0, 'total' => 1], $state['summary']);
        $this->assertFileDoesNotExist(base_path('app/E2e/Hello.php'));
        $this->assertFileExists($this->tmp.'/updates/.htaccess');

        app(Updater::class)->discard($state['id']);
        $this->assertNull(app(Updater::class)->current());
    }

    public function test_unsigned_packages_are_rejected_unless_explicitly_allowed(): void
    {
        $this->assertRejected($this->package(sign: false), 'nu este semnat');

        config(['platform.allow_unsigned_updates' => true]);
        $state = app(Updater::class)->stage($this->package(sign: false));
        $this->assertFalse($state['signed']);
    }

    public function test_bad_signatures_are_rejected(): void
    {
        $other = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $manifestOfAnother = PackageBuilder::sign('{"something":"else"}', $this->secretKey);

        $this->assertRejected($this->package(sign: 'not-base64!!'), 'semnătura');
        $this->assertRejected($this->package(sign: base64_encode(random_bytes(64))), 'semnătura');
        $this->assertRejected($this->package(sign: $manifestOfAnother), 'semnătura');

        $this->secretKey = $other; // signed with a key that is not the pinned publisher key
        $this->assertRejected($this->package(), 'semnătura');
    }

    public function test_tampering_after_signing_is_detected(): void
    {
        // Manifest changed after signing.
        $this->assertRejected($this->package(tweak: function (ZipArchive $zip, string $manifest): void {
            $zip->addFromString('manifest.json', str_replace('"1.0.1"', '"9.9.9"', $manifest));
        }), 'semnătura');

        // Payload file changed (same size) → SHA-256 mismatch.
        $this->assertRejected($this->package(tweak: function (ZipArchive $zip): void {
            $zip->addFromString('payload/app/E2e/Hello.php', '<?php // hellO');
        }), 'SHA-256');

        // Payload file changed (different size).
        $this->assertRejected($this->package(tweak: function (ZipArchive $zip): void {
            $zip->addFromString('payload/app/E2e/Hello.php', '<?php system($_GET["c"]);');
        }), 'manifest');

        // Extra file smuggled in next to the signed manifest.
        $this->assertRejected($this->package(tweak: function (ZipArchive $zip): void {
            $zip->addFromString('payload/app/E2e/Backdoor.php', '<?php');
        }), 'nu apare în manifest');

        // Listed file missing from the payload.
        $this->assertRejected($this->package(tweak: function (ZipArchive $zip): void {
            $zip->deleteName('payload/app/E2e/Hello.php');
        }), 'absent');

        // Entry outside manifest/payload.
        $this->assertRejected($this->package(tweak: function (ZipArchive $zip): void {
            $zip->addFromString('evil.php', '<?php');
        }));
    }

    public static function forbiddenPaths(): array
    {
        return [
            ['.env'], ['.env.production'], ['storage/app/installed.lock'], ['storage/logs/x.php'], ['bootstrap/cache/config.php'],
            ['public/.htaccess'], ['public/storage/shell.php'], ['public/uploads/x.php'], ['public/app-path.php'], ['database/database.sqlite'],
            ['../outside.php'], ['app/../../outside.php'], ['/etc/passwd'], ['app\\Evil.php'], ['unknown-root/x.php'], ['index.php'],
            ['app/.hidden/x.php'], ['.git/config'], ['APP/../.env'], ['Storage/app/x.php'], ['public/emergency-rollback.token'],
        ];
    }

    #[DataProvider('forbiddenPaths')]
    public function test_validly_signed_packages_cannot_touch_protected_or_outside_paths(string $path): void
    {
        $this->assertNotNull(PackageManifest::pathProblem($path), $path);
        $this->assertRejected($this->package([$path => 'x']));
        $this->assertRejected($this->package(manifestOverrides: ['removed' => [$path]]));
    }

    public function test_allowed_paths_pass_the_path_policy(): void
    {
        foreach (['app/Models/User.php', 'public/build/assets/app-abc.js', 'vendor/laravel/framework/src/x.php', 'database/migrations/2027_01_01_000000_x.php', 'CHANGELOG.md', 'public/index.php', 'public/emergency-rollback.php'] as $path) {
            $this->assertNull(PackageManifest::pathProblem($path), $path);
        }
    }

    public function test_version_and_compatibility_rules(): void
    {
        $this->assertRejected($this->package(manifestOverrides: ['version' => '1.0.0']), 'nu este mai nouă');
        $this->assertRejected($this->package(manifestOverrides: ['version' => '0.9.9']), 'nu este mai nouă');
        $this->assertRejected($this->package(manifestOverrides: ['version' => '1.0.1-beta.1', 'min_from_version' => '1.0.1-alpha']), 'doar peste versiunea');
        $this->assertRejected($this->package(manifestOverrides: ['version' => '2.0.0', 'min_from_version' => '1.5.0']), 'doar peste versiunea');
        $this->assertRejected($this->package(manifestOverrides: ['version' => 'latest']), 'semantică');
        $this->assertRejected($this->package(manifestOverrides: ['requires' => ['php' => '99.0.0', 'extensions' => []]]), 'PHP 99.0.0');
        $this->assertRejected($this->package(manifestOverrides: ['requires' => ['php' => '8.3.0', 'extensions' => ['no_such_extension']]]), 'no_such_extension');
        $this->assertRejected($this->package(manifestOverrides: ['type' => 'full']), 'nu este un pachet de actualizare');
        $this->assertRejected($this->package(manifestOverrides: ['name' => 'another-app']), 'nu este destinat');
    }

    public function test_non_zip_uploads_are_rejected(): void
    {
        file_put_contents($this->tmp.'/fake.zip', '<?php echo "not a zip";');

        $this->assertRejected($this->tmp.'/fake.zip');
    }

    public function test_updates_page_requires_permissions_and_stages_packages_from_the_incoming_directory(): void
    {
        $this->seedRoles();
        $super = $this->userWithRole('super-admin');
        $admin = $this->userWithRole('admin');       // updates.view but NOT updates.install
        $limited = $this->userWithRole('limited');

        $this->actingAs($limited);
        Livewire::test(Updates::class)->assertForbidden();
        $this->postJson(route('platform.update.step'), ['id' => 'x'])->assertForbidden();

        mkdir($this->tmp.'/updates/incoming', 0755, true);
        copy($this->package(), $this->tmp.'/updates/incoming/update.zip');

        $this->actingAs($admin);
        Livewire::test(Updates::class)
            ->assertOk()
            ->assertSee('1.0.0')
            ->assertActionHidden('upload')
            ->assertDontSee('Verifică pachetul')
            ->call('stageIncoming', 0)
            ->assertForbidden();
        $this->assertNull(app(Updater::class)->current());
        $this->postJson(route('platform.update.step'), ['id' => 'x'])->assertForbidden();

        $this->actingAs($super);
        Livewire::test(Updates::class)
            ->assertSee('Verifică pachetul')
            ->call('stageIncoming', 5)      // no such package
            ->call('stageIncoming', 0)
            ->assertSee('1.0.0 → 1.0.1')
            ->assertSee('validă')
            ->call('discard');

        $this->assertNull(app(Updater::class)->current());
        $this->assertFileDoesNotExist($this->tmp.'/updates/incoming/update.zip');
        $this->postJson(route('platform.update.step'), ['id' => 'doesnotexist1'])->assertNotFound();
        $this->postJson(route('platform.update.step'), ['id' => '../../etc'])->assertNotFound();
    }

    public function test_emergency_rollback_is_disabled_by_default_and_stores_only_a_token_hash(): void
    {
        $this->seedRoles();
        $this->assertFileDoesNotExist(Updates::emergencyTokenPath());
        $script = (string) file_get_contents(public_path('emergency-rollback.php'));
        $this->assertStringContainsString('hash_equals', $script);
        $this->assertStringContainsString("@unlink(\$pgTokenFile);", $script);
        $this->assertStringNotContainsString('vendor/autoload.php', $script, 'the script must not depend on the framework');
    }
}
