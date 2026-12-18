<?php

namespace App\Platform\Backup;

use App\Enums\BackupStatus;
use App\Enums\BackupTrigger;
use App\Enums\BackupType;
use App\Models\Backup;
use App\Platform\Backup\Destinations\DestinationFactory;
use App\Platform\Security\SafeZip;
use App\Platform\Support\EnvWriter;
use App\Platform\Support\Maintenance;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Throwable;
use ZipArchive;

/**
 * Backup & disaster recovery.
 *
 * A backup is produced by a small resumable state machine (state.json in a private work directory):
 *   init → database (table by table, in row chunks) → scan (file list) → archive (ZIP, in slices)
 *   → finalize (manifest, encryption, hash) → upload (optional external destination) → done
 * `advance()` runs it for a bounded number of seconds; web requests and the scheduler call it
 * repeatedly, `run()` loops until finished (CLI, tests, pre-update / pre-restore backups).
 *
 * Archive layout: manifest.json, database.sql, files/public/**, files/private/**,
 * optional code/** and env/.env (the latter only inside ENCRYPTED archives).
 */
class BackupManager
{
    /** Extensions stored without recompression. */
    protected const STORED = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'zip', 'gz', 'pdf', 'mp4', 'woff', 'woff2', 'docx', 'xlsx', 'enc'];

    protected const ARCHIVE_ROOTS = ['manifest.json', 'database.sql', 'files', 'code', 'env'];

    public function __construct(protected Settings $settings) {}

    // ------------------------------------------------------------------------------------------
    // Paths & configuration
    // ------------------------------------------------------------------------------------------

    public function directory(): string
    {
        $dir = (string) config('platform.backup.directory');

        if (! is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        if (is_dir($dir) && ! is_file($dir.'/.htaccess')) {
            @file_put_contents($dir.'/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
            @file_put_contents($dir.'/index.html', '');
        }

        return $dir;
    }

    public function workDirectory(?int $backupId = null): string
    {
        $dir = (string) config('platform.backup.work_directory').($backupId !== null ? '/job-'.$backupId : '');

        if (! is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        return $dir;
    }

    public function path(Backup $backup): string
    {
        return $this->directory().'/'.basename((string) $backup->filename);
    }

    public function password(): string
    {
        $password = $this->settings->get('backup.encryption_password');

        return is_string($password) ? $password : '';
    }

    public function encryptionEnabled(): bool
    {
        return $this->password() !== '';
    }

    /**
     * Directories captured by a files backup: archive prefix => [absolute root, excluded first-level names].
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public function fileRoots(): array
    {
        return [
            'files/public' => [storage_path('app/public'), ['.htaccess', '.gitignore']],
            'files/private' => [storage_path('app/private'), ['updates', 'livewire-tmp', '.gitignore']],
        ];
    }

    // ------------------------------------------------------------------------------------------
    // Creating backups
    // ------------------------------------------------------------------------------------------

    /**
     * @param  array{label?: string, include_code?: bool, upload?: bool}  $options
     */
    public function start(BackupType $type = BackupType::Full, BackupTrigger $trigger = BackupTrigger::Manual, ?int $userId = null, array $options = []): Backup
    {
        $label = Str::slug((string) ($options['label'] ?? ''));
        $name = ($label !== '' ? $label.'-' : '').'backup-'.$type->value.'-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.zip';

        $backup = Backup::query()->create([
            'filename' => $name,
            'disk' => 'backups',
            'path' => $name,
            'type' => $type,
            'trigger' => $trigger,
            'status' => BackupStatus::Running,
            'created_by' => $userId,
        ]);

        $this->saveState($backup, [
            'phase' => 'init',
            'type' => $type->value,
            'started_at' => time(),
            'include_code' => (bool) ($options['include_code'] ?? $this->settings->get('backup.include_code', false)),
            'upload' => (bool) ($options['upload'] ?? true),
            'tables' => [],
            'table_index' => 0,
            'cursor' => [],
            'structure_done' => false,
            'row_counts' => [],
            'file_index' => 0,
            'file_count' => 0,
        ]);

        return $backup;
    }

    /**
     * Create a backup synchronously (loops over advance()).
     *
     * @param  array{label?: string, include_code?: bool, upload?: bool}  $options
     */
    public function create(BackupType $type = BackupType::Full, BackupTrigger $trigger = BackupTrigger::Manual, ?int $userId = null, array $options = []): Backup
    {
        return $this->run($this->start($type, $trigger, $userId, $options));
    }

    public function run(Backup $backup): Backup
    {
        @set_time_limit(0);

        for ($i = 0; $i < 100000; $i++) {
            if ($this->advance($backup, 25.0)) {
                break;
            }
        }

        return $backup->refresh();
    }

    /**
     * Work on a running backup for at most ~$seconds. Returns true when the backup reached a final
     * state (completed or failed).
     */
    public function advance(Backup $backup, float $seconds): bool
    {
        $backup->refresh();

        if ($backup->status !== BackupStatus::Running) {
            return true;
        }

        $lock = Cache::lock('platform:backup:'.$backup->getKey(), 600);

        if (! $lock->get()) {
            return false; // another request is working on it right now
        }

        $deadline = microtime(true) + max(0.0, $seconds);

        try {
            $state = $this->loadState($backup);

            if ($state === null) {
                throw new BackupException('Starea operației de backup s-a pierdut (director de lucru șters).');
            }

            while ($state['phase'] !== 'done') {
                $state = match ($state['phase']) {
                    'init' => $this->phaseInit($backup, $state),
                    'database' => $this->phaseDatabase($backup, $state, $deadline),
                    'scan' => $this->phaseScan($backup, $state),
                    'archive' => $this->phaseArchive($backup, $state, $deadline),
                    'finalize' => $this->phaseFinalize($backup, $state),
                    'upload' => $this->phaseUpload($backup, $state, $deadline),
                };

                $this->saveState($backup, $state);

                if ($state['phase'] !== 'done' && microtime(true) >= $deadline) {
                    return false;
                }
            }

            $this->cleanupWork($backup);
            $this->applyRetention();

            return true;
        } catch (Throwable $e) {
            $this->fail($backup, $e);

            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{phase: string, percent: int}|null
     */
    public function progress(Backup $backup): ?array
    {
        $state = $this->loadState($backup);

        if ($state === null) {
            return null;
        }

        $percent = match ($state['phase']) {
            'init' => 1,
            'database' => 5 + (int) (35 * ($state['table_index'] / max(1, count($state['tables'])))),
            'scan' => 40,
            'archive' => 45 + (int) (40 * ($state['file_index'] / max(1, $state['file_count']))),
            'finalize' => 88,
            'upload' => 94,
            default => 100,
        };

        return ['phase' => $state['phase'], 'percent' => $percent];
    }

    /**
     * Mark backups stuck in "running" (lost work dir / no progress for 3 hours) as failed.
     */
    public function failStale(): int
    {
        $count = 0;

        foreach (Backup::query()->where('status', BackupStatus::Running->value)->get() as $backup) {
            $stateFile = (string) config('platform.backup.work_directory').'/job-'.$backup->getKey().'/state.json';
            $touched = is_file($stateFile) ? (int) filemtime($stateFile) : 0;

            if ($touched < time() - 3 * 3600) {
                $this->fail($backup, new BackupException('Operația a fost întreruptă și nu a mai putut fi reluată.'));
                $count++;
            }
        }

        return $count;
    }

    // --- phases ---------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function phaseInit(Backup $backup, array $state): array
    {
        $this->directory();

        if ($state['type'] !== BackupType::Files->value) {
            [$pdo, $driver] = $this->dumpConnection();
            $dumper = new DatabaseDumper($pdo, $driver);
            $state['tables'] = $dumper->tables();
            $state['driver'] = $dumper->driver();
            $state['server_version'] = $dumper->serverVersion();

            $handle = fopen($this->workDirectory((int) $backup->getKey()).'/database.sql', 'wb');
            $dumper->writeHeader($handle, ['app_version' => (string) config('platform.version')]);
            fclose($handle);
            $state['phase'] = 'database';
        } else {
            $state['phase'] = 'scan';
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function phaseDatabase(Backup $backup, array $state, float $deadline): array
    {
        [$pdo, $driver] = $this->dumpConnection();
        $dumper = new DatabaseDumper($pdo, $driver);
        $skipData = (array) config('platform.backup.skip_data', []);
        $chunk = max(1, (int) config('platform.backup.chunk_rows', 500));
        $handle = fopen($this->workDirectory((int) $backup->getKey()).'/database.sql', 'ab');

        // One consistent snapshot per slice (the whole dump when it fits in a single slice).
        $snapshot = false;

        if ($driver !== 'sqlite') {
            try {
                $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
                $snapshot = true;
            } catch (Throwable) {
                // not permitted – continue without a snapshot
            }
        }

        try {
            while ($state['table_index'] < count($state['tables'])) {
                $table = $state['tables'][$state['table_index']];

                if (! $state['structure_done']) {
                    $dumper->writeStructure($handle, $table);
                    $state['structure_done'] = true;
                    $state['cursor'] = [];
                }

                $done = true;

                if (! in_array($table, $skipData, true)) {
                    $cursor = $state['cursor'];
                    $done = $dumper->writeRows($handle, $table, $cursor, $chunk, $deadline);
                    $state['cursor'] = $cursor;
                }

                if (! $done) {
                    break; // out of time – resume this table at the cursor
                }

                $state['row_counts'][$table] = (int) ($state['cursor']['rows'] ?? 0);
                $state['table_index']++;
                $state['structure_done'] = false;
                $state['cursor'] = [];

                if (microtime(true) >= $deadline) {
                    break;
                }
            }

            if ($state['table_index'] >= count($state['tables'])) {
                $dumper->writeFooter($handle, $state['tables']);
                $state['phase'] = 'scan';
            }
        } finally {
            fclose($handle);

            if ($snapshot) {
                try {
                    $pdo->exec('COMMIT');
                } catch (Throwable) {
                }
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function phaseScan(Backup $backup, array $state): array
    {
        $work = $this->workDirectory((int) $backup->getKey());
        $list = fopen($work.'/filelist.tsv', 'wb');
        $count = 0;

        $add = function (string $archiveName, string $absolute) use ($list, &$count): void {
            if (str_contains($archiveName, "\t") || SafeZip::nameProblem($archiveName) !== null) {
                return; // names that cannot be represented safely are skipped
            }

            fwrite($list, $archiveName."\t".$absolute."\n");
            $count++;
        };

        if ($state['type'] !== BackupType::Files->value) {
            $add('database.sql', $work.'/database.sql');
        }

        if ($state['type'] !== BackupType::Database->value) {
            foreach ($this->fileRoots() as $prefix => [$root, $exclude]) {
                foreach ($this->walk($root, $exclude) as $relative => $absolute) {
                    $add($prefix.'/'.$relative, $absolute);
                }
            }

            if ($state['include_code']) {
                $exclude = ['vendor', 'node_modules', 'storage', '.git', 'dist', '.env', 'tests', '.phpunit.result.cache'];

                foreach ($this->walk(base_path(), $exclude) as $relative => $absolute) {
                    if (str_starts_with($relative, 'public/storage/') || str_starts_with($relative, 'bootstrap/cache/')) {
                        continue;
                    }

                    $add('code/'.$relative, $absolute);
                }
            }

            // The .env (APP_KEY!) is needed to read encrypted settings after a disaster; it is only
            // ever placed inside an encrypted archive.
            if ($this->encryptionEnabled() && is_file(base_path('.env'))) {
                $add('env/.env', base_path('.env'));
            }
        }

        fclose($list);

        $state['file_count'] = $count;
        $state['file_index'] = 0;
        $state['phase'] = 'archive';

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function phaseArchive(Backup $backup, array $state, float $deadline): array
    {
        $work = $this->workDirectory((int) $backup->getKey());
        $zipPath = $work.'/archive.zip';
        $maxFiles = max(1, (int) config('platform.backup.files_per_slice', 400));
        $maxBytes = max(1, (int) config('platform.backup.bytes_per_slice', 96 * 1048576));

        $lines = file($work.'/filelist.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $hashes = fopen($work.'/hashes.tsv', 'ab');

        try {
            while ($state['file_index'] < count($lines)) {
                $zip = new ZipArchive;

                if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
                    throw new BackupException('Arhiva de backup nu poate fi creată (spațiu pe disc / permisiuni).');
                }

                $files = 0;
                $bytes = 0;
                $pending = [];

                while ($state['file_index'] + $files < count($lines) && $files < $maxFiles && $bytes < $maxBytes) {
                    [$name, $absolute] = explode("\t", $lines[$state['file_index'] + $files], 2);
                    $files++;

                    if (! is_file($absolute) || is_link($absolute) || ! is_readable($absolute)) {
                        continue; // vanished since the scan
                    }

                    $size = (int) filesize($absolute);
                    $hash = hash_file('sha256', $absolute);

                    if ($hash === false || ! $zip->addFile($absolute, $name)) {
                        throw new BackupException("Fișierul nu poate fi adăugat în arhivă: {$name}");
                    }

                    if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::STORED, true)) {
                        $zip->setCompressionName($name, ZipArchive::CM_STORE);
                    }

                    $pending[] = [$name, $hash, $size];
                    $bytes += $size;
                }

                if (! $zip->close()) {
                    throw new BackupException('Arhiva de backup nu a putut fi scrisă (spațiu pe disc insuficient?).');
                }

                foreach ($pending as [$name, $hash, $size]) {
                    fwrite($hashes, $name."\t".$hash."\t".$size."\n");
                }

                $state['file_index'] += $files;

                if (microtime(true) >= $deadline) {
                    break;
                }
            }
        } finally {
            fclose($hashes);
        }

        if ($state['file_index'] >= count($lines)) {
            $state['phase'] = 'finalize';
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function phaseFinalize(Backup $backup, array $state): array
    {
        $work = $this->workDirectory((int) $backup->getKey());
        $zipPath = $work.'/archive.zip';

        $files = [];

        foreach (file($work.'/hashes.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            [$name, $hash, $size] = explode("\t", $line);
            $files[$name] = ['sha256' => $hash, 'size' => (int) $size];
        }

        $manifest = [
            'format' => 1,
            'app' => (string) config('platform.name'),
            'app_version' => (string) config('platform.version'),
            'created_at' => now()->toIso8601String(),
            'type' => $state['type'],
            'trigger' => $backup->trigger->value,
            'database' => $state['type'] === BackupType::Files->value ? null : [
                'driver' => $state['driver'] ?? null,
                'server_version' => $state['server_version'] ?? null,
                'tables' => $state['row_counts'],
                'data_skipped' => array_values(array_intersect((array) config('platform.backup.skip_data', []), $state['tables'])),
            ],
            'files' => $files,
        ];

        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
            throw new BackupException('Arhiva de backup nu poate fi deschisă pentru manifest.');
        }

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        if (! $zip->close()) {
            throw new BackupException('Manifestul nu a putut fi scris în arhivă.');
        }

        $encrypted = $this->encryptionEnabled();
        $filename = $encrypted ? $backup->filename.'.enc' : (string) $backup->filename;
        $final = $this->directory().'/'.$filename;

        if ($encrypted) {
            SecretStream::encryptFile($zipPath, $final.'.part', $this->password());
            @unlink($zipPath);
        } elseif (! @rename($zipPath, $final.'.part')) {
            throw new BackupException('Arhiva nu a putut fi mutată în directorul de backup.');
        }

        if (! @rename($final.'.part', $final)) {
            throw new BackupException('Arhiva nu a putut fi finalizată.');
        }

        @chmod($final, 0640);

        $backup->forceFill([
            'filename' => $filename,
            'path' => $filename,
            'size' => (int) filesize($final),
            'sha256' => hash_file('sha256', $final),
            'is_encrypted' => $encrypted,
        ])->save();

        $this->writeSidecar($backup, $manifest);

        $state['phase'] = $state['upload'] && DestinationFactory::configured($this->settings) ? 'upload' : 'done';
        $state['upload_state'] = [];

        if ($state['phase'] === 'done') {
            $backup->forceFill(['status' => BackupStatus::Completed, 'error' => null])->save();
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function phaseUpload(Backup $backup, array $state, float $deadline): array
    {
        $uploadError = null;

        try {
            $destination = DestinationFactory::make($this->settings);
            $uploadState = (array) ($state['upload_state'] ?? []);
            $finished = $destination->upload($this->path($backup), basename((string) $backup->filename), $uploadState, $deadline);
            $state['upload_state'] = $uploadState;

            if (! $finished) {
                return $state; // resume in the next slice
            }
        } catch (Throwable $e) {
            // The local backup is valid; only the off-site copy failed.
            $uploadError = 'Copia externă a eșuat: '.$e->getMessage();
            report($e);
        }

        $backup->forceFill(['status' => BackupStatus::Completed, 'error' => $uploadError])->save();

        if ($uploadError !== null) {
            app(BackupNotifier::class)->failed($backup, $uploadError);
        }

        $state['phase'] = 'done';

        return $state;
    }

    protected function fail(Backup $backup, Throwable $e): void
    {
        report($e);

        try {
            $backup->forceFill(['status' => BackupStatus::Failed, 'error' => Str::limit($e->getMessage(), 1000)])->save();
        } catch (Throwable) {
        }

        $this->cleanupWork($backup);

        foreach (glob($this->directory().'/'.basename((string) $backup->filename).'*.part') ?: [] as $part) {
            @unlink($part);
        }

        app(BackupNotifier::class)->failed($backup, $e->getMessage());
    }

    // ------------------------------------------------------------------------------------------
    // Verification
    // ------------------------------------------------------------------------------------------

    /**
     * Re-hash the archive, test-decrypt it, validate the ZIP and compare every entry with the manifest.
     *
     * @return array{ok: bool, errors: list<string>, files: int, tables: int}
     */
    public function verify(Backup $backup): array
    {
        @set_time_limit(0);
        $errors = [];
        $files = 0;
        $tables = 0;
        $path = $this->path($backup);
        $temp = null;

        try {
            if (! is_file($path)) {
                throw new BackupException('Fișierul copiei de siguranță lipsește de pe disc.');
            }

            if ($backup->sha256 && ! hash_equals((string) $backup->sha256, (string) hash_file('sha256', $path))) {
                throw new BackupException('Suma de control SHA-256 a fișierului nu corespunde celei înregistrate (fișier modificat sau corupt).');
            }

            [$zipPath, $temp] = $this->plainZip($backup);
            $manifest = $this->readManifest($zipPath);
            $tables = count((array) ($manifest['database']['tables'] ?? []));

            $zip = new ZipArchive;
            $zip->open($zipPath, ZipArchive::RDONLY);

            foreach ((array) $manifest['files'] as $name => $info) {
                $stream = $zip->getStream((string) $name);

                if ($stream === false) {
                    $errors[] = "Lipsește din arhivă: {$name}";

                    continue;
                }

                $ctx = hash_init('sha256');
                hash_update_stream($ctx, $stream);
                fclose($stream);

                if (! hash_equals((string) $info['sha256'], hash_final($ctx))) {
                    $errors[] = "Sumă de control diferită: {$name}";
                }

                $files++;
            }

            // manifest.json itself is the only entry allowed besides the listed files
            if ($zip->numFiles !== count((array) $manifest['files']) + 1) {
                $errors[] = 'Arhiva conține intrări care nu apar în manifest.';
            }

            $zip->close();

            if (is_array($manifest['database'] ?? null) && ! isset($manifest['files']['database.sql'])) {
                $errors[] = 'Exportul bazei de date (database.sql) lipsește.';
            }
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        } finally {
            if ($temp !== null) {
                @unlink($temp);
            }
        }

        $ok = $errors === [];

        if ($ok) {
            $backup->forceFill(['verified_at' => now()])->save();
        }

        audit($ok ? 'backup.verified' : 'backup.verification_failed', $backup, ['errors' => array_slice($errors, 0, 10)]);

        return ['ok' => $ok, 'errors' => $errors, 'files' => $files, 'tables' => $tables];
    }

    /**
     * @return array<string, mixed>
     */
    public function readManifest(string $zipPath): array
    {
        SafeZip::inspect($zipPath, ['allowed_roots' => self::ARCHIVE_ROOTS]);
        $json = SafeZip::read($zipPath, 'manifest.json', 64 * 1024 * 1024);

        if ($json === null) {
            throw new BackupException('Arhiva nu conține manifest.json.');
        }

        $manifest = json_decode($json, true);

        if (! is_array($manifest) || ($manifest['format'] ?? null) !== 1 || ! is_array($manifest['files'] ?? null) || ! isset($manifest['type'])) {
            throw new BackupException('Manifestul copiei de siguranță este invalid.');
        }

        return $manifest;
    }

    /**
     * Path of the plain ZIP for a backup: the file itself, or a decrypted temporary copy.
     *
     * @return array{0: string, 1: ?string} [zip path, temp file to delete afterwards]
     */
    public function plainZip(Backup $backup): array
    {
        $path = $this->path($backup);

        if (! is_file($path)) {
            throw new BackupException('Fișierul copiei de siguranță lipsește de pe disc.');
        }

        if (! SecretStream::isEncryptedFile($path)) {
            return [$path, null];
        }

        $temp = $this->workDirectory().'/decrypt-'.bin2hex(random_bytes(8)).'.zip';
        SecretStream::decryptFile($path, $temp, $this->password());

        return [$temp, $temp];
    }

    // ------------------------------------------------------------------------------------------
    // Restore
    // ------------------------------------------------------------------------------------------

    /**
     * Restore database and files from a backup.
     *
     * @param  array{safety_backup?: bool, maintenance?: bool}  $options
     * @return array{ok: bool, steps: list<string>, safety_backup: ?string, checks: list<string>}
     */
    public function restore(Backup $backup, ?int $userId = null, array $options = []): array
    {
        @set_time_limit(0);
        @ignore_user_abort(true);

        $options += ['safety_backup' => true, 'maintenance' => true];
        $steps = [];
        $temp = null;
        $safety = null;
        $filename = (string) $backup->filename;
        $work = $this->workDirectory().'/restore-'.bin2hex(random_bytes(6));
        $maintenance = app(Maintenance::class);
        $enabledMaintenance = false;
        $touchedData = false;

        try {
            // 1. integrity + manifest ---------------------------------------------------------
            if ($backup->sha256 && ! hash_equals((string) $backup->sha256, (string) @hash_file('sha256', $this->path($backup)))) {
                throw new BackupException('Fișierul copiei de siguranță lipsește sau a fost modificat (SHA-256 diferit) – restaurare anulată.');
            }

            [$zipPath, $temp] = $this->plainZip($backup);
            $manifest = $this->readManifest($zipPath);
            $hasDatabase = is_array($manifest['database'] ?? null);
            $hasFiles = $manifest['type'] !== BackupType::Database->value;
            $steps[] = 'Arhivă verificată (versiunea aplicației la momentul copiei: '.($manifest['app_version'] ?? '?').').';

            if ($hasDatabase) {
                $current = $this->currentDriver();

                if (($manifest['database']['driver'] ?? null) !== $current) {
                    throw new BackupException("Copia a fost făcută pe „{$manifest['database']['driver']}”, iar baza de date curentă este „{$current}”.");
                }
            }

            // 2. extract + verify hashes ------------------------------------------------------
            SafeZip::extract($zipPath, $work, ['allowed_roots' => self::ARCHIVE_ROOTS],
                fn (string $name): bool => $name === 'database.sql' || str_starts_with($name, 'files/'));

            foreach ((array) $manifest['files'] as $name => $info) {
                if ($name !== 'database.sql' && ! str_starts_with((string) $name, 'files/')) {
                    continue;
                }

                if (! is_file($work.'/'.$name) || ! hash_equals((string) $info['sha256'], (string) hash_file('sha256', $work.'/'.$name))) {
                    throw new BackupException("Fișier corupt în copie: {$name}");
                }
            }

            $steps[] = 'Conținut extras și verificat (SHA-256 per fișier).';

            // 3. safety backup ----------------------------------------------------------------
            if ($options['safety_backup']) {
                $safetyBackup = $this->create(BackupType::Full, BackupTrigger::Manual, $userId, ['label' => 'pre-restore', 'upload' => false, 'include_code' => false]);

                if ($safetyBackup->status !== BackupStatus::Completed) {
                    throw new BackupException('Copia de siguranță dinaintea restaurării a eșuat: '.$safetyBackup->error);
                }

                $safety = (string) $safetyBackup->filename;
                $steps[] = 'Copie de siguranță pre-restaurare creată: '.$safety;
            }

            // 4. maintenance ------------------------------------------------------------------
            if ($options['maintenance'] && ! $maintenance->isDown()) {
                $maintenance->enable();
                $enabledMaintenance = true;
                $steps[] = 'Mod mentenanță activat.';
            }

            // 5. database ---------------------------------------------------------------------
            $touchedData = true;

            if ($hasDatabase) {
                [$pdo, $driver] = $this->dumpConnection(fresh: true);
                $result = (new DatabaseRestorer($pdo, $driver))->restore($work.'/database.sql');
                $this->resetConnections();
                $steps[] = "Bază de date restaurată ({$result['statements']} instrucțiuni).";
            }

            // 6. files ------------------------------------------------------------------------
            if ($hasFiles) {
                $restored = 0;
                $removed = 0;

                foreach ($this->fileRoots() as $prefix => [$root, $exclude]) {
                    [$r, $d] = $this->mirror($work.'/'.$prefix, $root, $exclude);
                    $restored += $r;
                    $removed += $d;
                }

                $steps[] = "Fișiere restaurate: {$restored}; fișiere eliminate (inexistente în copie): {$removed}.";
            }

            // 7. post-checks ------------------------------------------------------------------
            $checks = $this->postRestoreChecks($manifest);
            $steps[] = 'Verificări post-restaurare trecute.';

            $this->settings->flush();

            try {
                Cache::flush();
            } catch (Throwable) {
            }

            $this->syncIndex();
            Backup::query()->where('filename', $filename)->update(['restored_at' => now()]);

            if ($enabledMaintenance) {
                $maintenance->disable();
                $steps[] = 'Mod mentenanță dezactivat.';
            }

            audit('backup.restored', Backup::query()->where('filename', $filename)->first(), ['safety_backup' => $safety, 'performed_by' => $userId]);

            return ['ok' => true, 'steps' => $steps, 'safety_backup' => $safety, 'checks' => $checks];
        } catch (Throwable $e) {
            report($e);
            $steps[] = 'EROARE: '.$e->getMessage();
            $this->resetConnections();

            // Data may be half-restored: put the safety backup back automatically.
            if ($touchedData && $safety !== null) {
                try {
                    $this->syncIndex();
                    $safetyRow = Backup::query()->where('filename', $safety)->first();
                    $rollback = $safetyRow !== null
                        ? $this->restore($safetyRow, $userId, ['safety_backup' => false, 'maintenance' => false])
                        : ['ok' => false];
                    $steps[] = $rollback['ok']
                        ? 'Starea dinaintea restaurării a fost readusă automat din copia pre-restaurare.'
                        : 'ATENȚIE: revenirea automată nu a reușit – restaurați manual copia '.$safety.'.';
                } catch (Throwable $inner) {
                    report($inner);
                    $steps[] = 'ATENȚIE: revenirea automată a eșuat – restaurați manual copia '.$safety.'.';
                }
            }

            if ($enabledMaintenance) {
                $maintenance->disable();
            }

            try {
                audit('backup.restore_failed', null, ['backup' => $filename, 'error' => Str::limit($e->getMessage(), 500)]);
            } catch (Throwable) {
            }

            return ['ok' => false, 'steps' => $steps, 'safety_backup' => $safety, 'checks' => []];
        } finally {
            if ($temp !== null) {
                @unlink($temp);
            }

            $this->deleteDirectory($work);
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    protected function postRestoreChecks(array $manifest): array
    {
        $checks = [];

        if (is_array($manifest['database'] ?? null)) {
            [$pdo, $driver] = $this->dumpConnection(fresh: true);
            $dumper = new DatabaseDumper($pdo, $driver);
            $tables = $dumper->tables();
            $skipped = (array) ($manifest['database']['data_skipped'] ?? []);

            foreach ((array) $manifest['database']['tables'] as $table => $expected) {
                if (! in_array($table, $tables, true)) {
                    throw new BackupException("Verificare eșuată: tabelul {$table} lipsește după restaurare.");
                }

                if (in_array($table, $skipped, true)) {
                    continue;
                }

                $actual = $dumper->countRows((string) $table);

                if ($actual !== (int) $expected) {
                    throw new BackupException("Verificare eșuată: tabelul {$table} are {$actual} rânduri, așteptat {$expected}.");
                }
            }

            $checks[] = count($manifest['database']['tables']).' tabele – număr de rânduri identic cu manifestul.';
        }

        if ($manifest['type'] !== BackupType::Database->value) {
            $missing = 0;

            foreach ((array) $manifest['files'] as $name => $info) {
                foreach ($this->fileRoots() as $prefix => [$root]) {
                    if (str_starts_with((string) $name, $prefix.'/')) {
                        $target = $root.'/'.substr((string) $name, strlen($prefix) + 1);

                        if (! is_file($target) || filesize($target) !== (int) $info['size']) {
                            $missing++;
                        }
                    }
                }
            }

            if ($missing > 0) {
                throw new BackupException("Verificare eșuată: {$missing} fișiere lipsesc sau au altă dimensiune după restaurare.");
            }

            $checks[] = 'Fișierele media și documentele private corespund manifestului.';
        }

        return $checks;
    }

    // ------------------------------------------------------------------------------------------
    // Housekeeping
    // ------------------------------------------------------------------------------------------

    public function delete(Backup $backup): void
    {
        $path = $this->path($backup);
        @unlink($path);
        @unlink($path.'.meta.json');
        $this->cleanupWork($backup);
        audit('backup.deleted', null, ['filename' => $backup->filename]);
        $backup->delete();
    }

    /**
     * Grandfather-father-son retention from settings (backup.keep_daily / keep_weekly / keep_monthly).
     * Backups younger than 24 hours are never removed; the newest 3 pre-update/pre-restore backups are kept.
     *
     * @return list<string> deleted file names
     */
    public function applyRetention(): array
    {
        $daily = max(1, (int) $this->settings->get('backup.keep_daily', $this->settings->get('backup.keep_last', 7)));
        $weekly = max(0, (int) $this->settings->get('backup.keep_weekly', 4));
        $monthly = max(0, (int) $this->settings->get('backup.keep_monthly', 6));

        $backups = Backup::query()->where('status', BackupStatus::Completed->value)->orderByDesc('created_at')->orderByDesc('id')->get();

        $isSafety = fn (Backup $b): bool => $b->trigger === BackupTrigger::PreUpdate || str_starts_with((string) $b->filename, 'pre-');
        $delete = RetentionPolicy::toDelete(
            $backups->reject($isSafety)->map(fn (Backup $b): array => ['id' => (int) $b->getKey(), 'at' => $b->created_at->getTimestamp()])->values()->all(),
            $daily, $weekly, $monthly, now()->getTimestamp(),
        );

        foreach ($backups->filter($isSafety)->values()->slice(3) as $old) {
            if ($old->created_at->lt(now()->subDay())) {
                $delete[] = (int) $old->getKey();
            }
        }

        $deleted = [];

        foreach ($backups->whereIn('id', $delete) as $backup) {
            $deleted[] = (string) $backup->filename;
            $this->delete($backup);
        }

        return $deleted;
    }

    /**
     * Make the `backups` table match the files on disk (after a restore the table is as old as the
     * restored dump; newer archives are re-registered from their sidecar metadata).
     */
    public function syncIndex(): int
    {
        $added = 0;

        foreach (glob($this->directory().'/*.meta.json') ?: [] as $sidecar) {
            $meta = json_decode((string) file_get_contents($sidecar), true);
            $file = substr($sidecar, 0, -strlen('.meta.json'));

            if (! is_array($meta) || ! is_file($file)) {
                continue;
            }

            $name = basename($file);

            $existing = Backup::query()->where('filename', $name)->first();

            if ($existing !== null) {
                // A database dump contains the row of the backup that was being written at that moment,
                // still marked "running". After a restore the finished archive (it has a sidecar) is the truth.
                if ($existing->status !== BackupStatus::Completed
                    && ! is_file((string) config('platform.backup.work_directory').'/job-'.$existing->getKey().'/state.json')) {
                    $existing->forceFill([
                        'status' => BackupStatus::Completed,
                        'error' => null,
                        'size' => (int) filesize($file),
                        'sha256' => $meta['sha256'] ?? $existing->sha256,
                        'is_encrypted' => (bool) ($meta['is_encrypted'] ?? false),
                    ])->save();
                }

                continue;
            }

            $backup = new Backup;
            $backup->forceFill([
                'filename' => $name,
                'disk' => 'backups',
                'path' => $name,
                'type' => BackupType::tryFrom((string) ($meta['type'] ?? '')) ?? BackupType::Full,
                'trigger' => BackupTrigger::tryFrom((string) ($meta['trigger'] ?? '')) ?? BackupTrigger::Manual,
                'size' => (int) filesize($file),
                'sha256' => $meta['sha256'] ?? null,
                'is_encrypted' => (bool) ($meta['is_encrypted'] ?? false),
                'status' => BackupStatus::Completed,
                'created_at' => $meta['created_at'] ?? now(),
                'updated_at' => now(),
            ]);
            $backup->save();
            $added++;
        }

        // Rows whose file no longer exists are marked as failed (kept for the audit trail).
        foreach (Backup::query()->where('status', BackupStatus::Completed->value)->get() as $backup) {
            if (! is_file($this->path($backup))) {
                $backup->forceFill(['status' => BackupStatus::Failed, 'error' => 'Fișierul nu mai există pe disc.'])->save();
            }
        }

        return $added;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    protected function writeSidecar(Backup $backup, array $manifest): void
    {
        EnvWriter::atomicWrite($this->path($backup).'.meta.json', json_encode([
            'filename' => $backup->filename,
            'type' => $backup->type->value,
            'trigger' => $backup->trigger->value,
            'sha256' => $backup->sha256,
            'size' => $backup->size,
            'is_encrypted' => $backup->is_encrypted,
            'app_version' => $manifest['app_version'],
            'created_at' => $backup->created_at?->toDateTimeString(),
            'tables' => count((array) ($manifest['database']['tables'] ?? [])),
            'files' => count((array) $manifest['files']),
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0640);
    }

    // ------------------------------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------------------------------

    public function currentDriver(): string
    {
        $driver = DB::connection()->getDriverName();

        return in_array($driver, ['mysql', 'mariadb'], true) ? 'mysql' : $driver;
    }

    /**
     * A PDO handle for dumping/restoring. MySQL/MariaDB use a dedicated connection (so session
     * settings such as time_zone / sql_mode never leak into the application's connection).
     *
     * @return array{0: PDO, 1: string}
     */
    public function dumpConnection(bool $fresh = false): array
    {
        $default = (string) config('database.default');
        $driver = $this->currentDriver();

        if ($driver === 'sqlite') {
            return [DB::connection()->getPdo(), 'sqlite'];
        }

        if ($driver !== 'mysql') {
            throw new BackupException("Tipul de bază de date „{$driver}” nu este suportat pentru backup.");
        }

        config(['database.connections.platform_backup' => config("database.connections.{$default}")]);

        if ($fresh) {
            DB::purge('platform_backup');
        }

        $pdo = DB::connection('platform_backup')->getPdo();
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec('SET NAMES utf8mb4');

        return [$pdo, 'mysql'];
    }

    protected function resetConnections(): void
    {
        try {
            DB::purge('platform_backup');

            if ($this->currentDriver() !== 'sqlite') {
                DB::reconnect();
            }
        } catch (Throwable) {
        }
    }

    /**
     * @param  list<string>  $excludeFirstLevel
     * @return \Generator<string, string> relative path => absolute path (regular files only, no symlinks)
     */
    protected function walk(string $root, array $excludeFirstLevel = []): \Generator
    {
        if (! is_dir($root)) {
            return;
        }

        $root = rtrim($root, '/');
        $stack = [''];

        while ($stack !== []) {
            $relativeDir = array_pop($stack);
            $entries = @scandir($root.($relativeDir === '' ? '' : '/'.$relativeDir)) ?: [];

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $relative = $relativeDir === '' ? $entry : $relativeDir.'/'.$entry;

                if ($relativeDir === '' && in_array($entry, $excludeFirstLevel, true)) {
                    continue;
                }

                $absolute = $root.'/'.$relative;

                if (is_link($absolute)) {
                    continue;
                }

                if (is_dir($absolute)) {
                    $stack[] = $relative;
                } elseif (is_file($absolute)) {
                    yield $relative => $absolute;
                }
            }
        }
    }

    /**
     * Make $target contain exactly the files of $source (excluded first-level names are left alone).
     *
     * @param  list<string>  $exclude
     * @return array{0: int, 1: int} [copied, deleted]
     */
    protected function mirror(string $source, string $target, array $exclude): array
    {
        $copied = 0;
        $deleted = 0;
        $wanted = [];

        if (! is_dir($target)) {
            @mkdir($target, 0755, true);
        }

        foreach ($this->walk($source) as $relative => $absolute) {
            $wanted[$relative] = true;
            $destination = $target.'/'.$relative;

            if (! is_dir(dirname($destination))) {
                @mkdir(dirname($destination), 0755, true);
            }

            if (! @copy($absolute, $destination.'.restore-tmp') || ! @rename($destination.'.restore-tmp', $destination)) {
                @unlink($destination.'.restore-tmp');

                throw new BackupException("Fișierul nu a putut fi restaurat: {$relative}");
            }

            $copied++;
        }

        $stale = [];

        foreach ($this->walk($target, $exclude) as $relative => $absolute) {
            if (! isset($wanted[$relative])) {
                $stale[] = $absolute;
            }
        }

        foreach ($stale as $absolute) {
            @unlink($absolute);
            $deleted++;
        }

        $this->removeEmptyDirectories($target, $exclude);

        return [$copied, $deleted];
    }

    /**
     * @param  list<string>  $exclude
     */
    protected function removeEmptyDirectories(string $root, array $exclude): void
    {
        if (! is_dir($root)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if (! $item->isDir() || $item->isLink()) {
                continue;
            }

            $first = explode('/', ltrim(substr($item->getPathname(), strlen($root)), '/'))[0];

            if (in_array($first, $exclude, true)) {
                continue;
            }

            if (count(scandir($item->getPathname()) ?: []) === 2) {
                @rmdir($item->getPathname());
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function loadState(Backup $backup): ?array
    {
        $file = (string) config('platform.backup.work_directory').'/job-'.$backup->getKey().'/state.json';

        if (! is_file($file)) {
            return null;
        }

        $state = json_decode((string) file_get_contents($file), true);

        return is_array($state) ? $state : null;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function saveState(Backup $backup, array $state): void
    {
        EnvWriter::atomicWrite($this->workDirectory((int) $backup->getKey()).'/state.json', json_encode($state, JSON_THROW_ON_ERROR), 0600);
    }

    protected function cleanupWork(Backup $backup): void
    {
        $this->deleteDirectory((string) config('platform.backup.work_directory').'/job-'.$backup->getKey());
    }

    public function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir) || is_link($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }
}
