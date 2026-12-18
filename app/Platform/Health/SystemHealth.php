<?php

namespace App\Platform\Health;

use App\Enums\BackupStatus;
use App\Models\Backup;
use App\Platform\Backup\BackupManager;
use App\Platform\Backup\Destinations\DestinationFactory;
use App\Platform\Cron\CronRecorder;
use App\Platform\Install\InstallState;
use App\Platform\Install\RequirementsChecker;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Facts and pass/warn/fail checks shown on "Stare sistem" and printed by `platform:doctor`.
 */
class SystemHealth
{
    /**
     * @return list<array{key: string, label: string, status: 'ok'|'warn'|'fail', detail: string}>
     */
    public function checks(): array
    {
        $checks = [];
        $add = function (string $key, string $label, string $status, string $detail) use (&$checks): void {
            $checks[] = compact('key', 'label', 'status', 'detail');
        };

        try {
            DB::connection()->getPdo();
            $pending = count(app('migrator')->getMigrationFiles(database_path('migrations'))) - count(app('migrator')->getRepository()->getRan());
            $add('database', 'Bază de date', $pending > 0 ? 'warn' : 'ok', $pending > 0 ? "{$pending} migrări în așteptare" : 'conectată, schema la zi');
        } catch (Throwable $e) {
            $add('database', 'Bază de date', 'fail', 'conexiune eșuată');
        }

        $production = app()->environment('production');
        $add('debug', 'Mod depanare dezactivat', config('app.debug') ? ($production ? 'fail' : 'warn') : 'ok', config('app.debug') ? 'APP_DEBUG este activ' : 'APP_DEBUG=false');
        $add('env', 'Mediu de producție', $production ? 'ok' : 'warn', 'APP_ENV='.app()->environment());
        $https = str_starts_with((string) config('app.url'), 'https://');
        $add('https', 'Adresă HTTPS', $https ? 'ok' : 'warn', (string) config('app.url'));
        $add('installed', 'Instalare blocată', app(InstallState::class)->isInstalled() ? 'ok' : ($production ? 'fail' : 'warn'),
            app(InstallState::class)->isInstalled() ? 'programul de instalare este dezactivat' : 'fișierul installed.lock lipsește');

        $unwritable = array_values(array_filter(['storage/app', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'],
            fn (string $dir): bool => ! is_writable(base_path($dir))));
        $add('writable', 'Directoare cu drept de scriere', $unwritable === [] ? 'ok' : 'fail', $unwritable === [] ? 'toate' : implode(', ', $unwritable));

        $cron = app(CronRecorder::class);
        $last = $this->safe(fn () => $cron->lastHeartbeat());
        $add('cron', 'Cron activ', $last !== null && $last->gt(now()->subMinutes(10)) ? 'ok' : 'fail',
            $last !== null ? 'ultima rulare: '.$last->timezone('Europe/Bucharest')->format('d.m.Y H:i') : 'nicio rulare înregistrată – configurați cron-ul');

        $failed = (int) $this->safe(fn () => DB::table('failed_jobs')->count(), 0);
        $add('failed_jobs', 'Sarcini eșuate', $failed === 0 ? 'ok' : 'warn', (string) $failed);
        $oldest = $this->safe(fn () => DB::table('jobs')->min('created_at'));
        $stuck = $oldest !== null && (int) $oldest < time() - 900;
        $add('queue', 'Coadă de sarcini', $stuck ? 'warn' : 'ok', $this->queueBacklog().' în așteptare'.($stuck ? ' (cea mai veche de peste 15 minute)' : ''));

        $manager = app(BackupManager::class);
        $lastBackup = $this->safe(fn () => Backup::query()->where('status', BackupStatus::Completed->value)->latest('id')->first());
        $add('backup_recent', 'Copie de siguranță recentă', $lastBackup !== null && $lastBackup->created_at?->gt(now()->subDays(2)) ? 'ok' : 'warn',
            $lastBackup !== null ? 'ultima: '.$lastBackup->created_at?->timezone('Europe/Bucharest')->format('d.m.Y H:i') : 'nu există nicio copie');
        $add('backup_encryption', 'Copii de siguranță criptate', $this->safe(fn () => $manager->encryptionEnabled(), false) ? 'ok' : 'warn',
            $this->safe(fn () => $manager->encryptionEnabled(), false) ? 'parolă setată' : 'nu este setată o parolă de criptare');
        $remote = (bool) $this->safe(fn () => DestinationFactory::configured(app(Settings::class)), false);
        $add('backup_remote', 'Destinație externă pentru backup', $remote ? 'ok' : 'warn', $remote ? 'configurată' : 'copiile rămân doar pe acest server');

        $free = @disk_free_space(storage_path());
        $add('disk', 'Spațiu liber pe disc', $free === false ? 'warn' : ($free < 500 * 1048576 ? 'fail' : ($free < 2048 * 1048576 ? 'warn' : 'ok')),
            $free === false ? 'necunoscut' : self::bytes((int) $free));

        $missing = array_values(array_filter((array) config('platform.requirements.extensions', []), fn (string $e): bool => ! extension_loaded($e)));
        $add('extensions', 'Extensii PHP necesare', $missing === [] ? 'ok' : 'fail', $missing === [] ? 'toate active' : 'lipsesc: '.implode(', ', $missing));
        $add('signature', 'Actualizări doar semnate', config('platform.allow_unsigned_updates') ? ($production ? 'fail' : 'warn') : 'ok',
            config('platform.allow_unsigned_updates') ? 'pachetele nesemnate sunt permise' : 'da');
        $add('emergency', 'Rollback de urgență dezactivat', is_file(storage_path('app/emergency-rollback.token')) ? 'warn' : 'ok',
            is_file(storage_path('app/emergency-rollback.token')) ? 'activ – dezactivați-l din „Actualizări”' : 'da');
        $add('proc_open', 'Planificator fără proc_open', 'ok', RequirementsChecker::functionAvailable('proc_open') ? 'proc_open disponibil (schedule:run)' : 'proc_open dezactivat – folosiți platform:cron sau cron-ul web');

        return $checks;
    }

    /** @return array<string, string> label => value */
    public function info(): array
    {
        $driver = (string) config('database.connections.'.config('database.default').'.driver');

        return [
            'Versiune aplicație' => (string) config('platform.version'),
            'Laravel' => app()->version(),
            'PHP' => PHP_VERSION.' ('.PHP_SAPI.')',
            'Bază de date' => $driver.' '.(string) $this->safe(fn () => DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION), ''),
            'Fus orar' => (string) config('app.timezone'),
            'memory_limit' => (string) ini_get('memory_limit'),
            'max_execution_time' => (string) ini_get('max_execution_time').' s',
            'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
            'post_max_size' => (string) ini_get('post_max_size'),
            'OPcache' => function_exists('opcache_get_status') && @opcache_get_status(false) ? 'activ' : 'inactiv',
            'Sesiuni / cache / coadă' => config('session.driver').' / '.config('cache.default').' / '.config('queue.default'),
            'Spațiu liber' => ($free = @disk_free_space(storage_path())) === false ? 'necunoscut' : self::bytes((int) $free),
            'Fișiere încărcate (storage/app)' => self::bytes($this->directorySize(storage_path('app'), ['backups'])),
            'Copii de siguranță' => self::bytes($this->directorySize((string) config('platform.backup.directory'))),
            'Jurnale (storage/logs)' => self::bytes($this->directorySize(storage_path('logs'))),
        ];
    }

    public function queueBacklog(): int
    {
        return (int) $this->safe(fn () => Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0, 0);
    }

    public function worstStatus(): string
    {
        $statuses = array_column($this->checks(), 'status');

        return in_array('fail', $statuses, true) ? 'fail' : (in_array('warn', $statuses, true) ? 'warn' : 'ok');
    }

    /** @param list<string> $skipTop */
    public function directorySize(string $dir, array $skipTop = [], int $limit = 200000): int
    {
        if (! is_dir($dir)) {
            return 0;
        }

        $total = 0;
        $count = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($skipTop !== [] && in_array(explode('/', ltrim(substr($file->getPathname(), strlen($dir)), '/'))[0], $skipTop, true)) {
                continue;
            }

            if ($file->isFile() && ! $file->isLink()) {
                $total += $file->getSize();
            }

            if (++$count >= $limit) {
                break;
            }
        }

        return $total;
    }

    public static function bytes(int $bytes): string
    {
        return match (true) {
            $bytes >= 1073741824 => number_format($bytes / 1073741824, 2, ',', '.').' GB',
            $bytes >= 1048576 => number_format($bytes / 1048576, 1, ',', '.').' MB',
            default => number_format($bytes / 1024, 0, ',', '.').' KB',
        };
    }

    protected function safe(callable $callback, mixed $default = null): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return $default;
        }
    }
}
