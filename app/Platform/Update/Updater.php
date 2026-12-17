<?php

namespace App\Platform\Update;

use App\Enums\BackupStatus;
use App\Enums\BackupTrigger;
use App\Enums\BackupType;
use App\Enums\UpdateStatus;
use App\Models\Backup;
use App\Models\UpdateLog;
use App\Platform\Backup\BackupManager;
use App\Platform\Backup\DatabaseRestorer;
use App\Platform\Security\SafeZip;
use App\Platform\Support\EnvWriter;
use App\Platform\Support\Maintenance;
use Database\Seeders\BaseDataSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * ZIP update system – a state machine persisted on disk (storage/app/private/updates/<id>/state.json)
 * so the whole process survives max_execution_time: every call to step() does one short unit of work.
 *
 *   stage()   verify package (signature, manifest, versions, hashes, paths)        → status "staged"
 *   confirm() operator accepted the changelog                                     → status "running"
 *   step()    backup → extract → snapshot → maintenance → apply → caches → migrate → seed → health → finish
 *   any failure after "snapshot" switches to the rollback track:
 *             rb_files → rb_db → rb_caches → rb_finish                             → status "rolled_back"
 *   rollbackLast() starts the rollback track for the last completed update (manual action).
 *
 * Never touched: .env, storage/**, bootstrap/cache, public/storage, user media, backups, installed.lock
 * (PackageManifest::pathProblem). `public/…` payload paths are written to public_path() so the
 * public_html layout keeps working.
 */
class Updater
{
    public const STEPS = ['backup', 'extract', 'snapshot', 'maintenance', 'apply', 'caches', 'migrate', 'seed', 'health', 'finish'];

    public const ROLLBACK_STEPS = ['rb_files', 'rb_db', 'rb_caches', 'rb_finish'];

    public const LABELS = [
        'backup' => 'Copie de siguranță a bazei de date',
        'extract' => 'Extragerea și verificarea fișierelor',
        'snapshot' => 'Salvarea fișierelor care vor fi înlocuite',
        'maintenance' => 'Activarea modului mentenanță',
        'apply' => 'Înlocuirea fișierelor',
        'caches' => 'Golirea cache-urilor',
        'migrate' => 'Migrarea bazei de date',
        'seed' => 'Actualizarea datelor de bază',
        'health' => 'Verificări după actualizare',
        'finish' => 'Finalizare',
        'rb_files' => 'Rollback: restaurarea fișierelor',
        'rb_db' => 'Rollback: restaurarea bazei de date',
        'rb_caches' => 'Rollback: golirea cache-urilor',
        'rb_finish' => 'Rollback: finalizare',
    ];

    public function __construct(
        protected PackageVerifier $verifier,
        protected BackupManager $backups,
        protected Maintenance $maintenance,
        protected HealthChecker $health,
    ) {}

    // ------------------------------------------------------------------------------------------
    // Paths / state
    // ------------------------------------------------------------------------------------------

    public function directory(?string $id = null): string
    {
        $dir = (string) config('platform.update.directory').($id !== null ? '/'.$id : '');

        if (! is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $root = (string) config('platform.update.directory');

        if (is_dir($root) && ! is_file($root.'/.htaccess')) {
            @file_put_contents($root.'/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }

        return $dir;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function state(string $id): ?array
    {
        if (! preg_match('/^[a-z0-9]{8,40}$/D', $id)) {
            return null;
        }

        $file = (string) config('platform.update.directory').'/'.$id.'/state.json';

        if (! is_file($file)) {
            return null;
        }

        $state = json_decode((string) file_get_contents($file), true);

        return is_array($state) ? $state : null;
    }

    /**
     * The staged / running update, if any.
     *
     * @return array<string, mixed>|null
     */
    public function current(): ?array
    {
        $pointer = (string) config('platform.update.directory').'/current.json';

        if (! is_file($pointer)) {
            return null;
        }

        $id = json_decode((string) file_get_contents($pointer), true)['id'] ?? null;
        $state = is_string($id) ? $this->state($id) : null;

        if ($state === null || in_array($state['status'], ['completed', 'rolled_back', 'failed', 'discarded'], true)) {
            return null;
        }

        return $state;
    }

    /**
     * Most recent completed update that can still be rolled back (snapshot kept on disk).
     *
     * @return array<string, mixed>|null
     */
    public function lastCompleted(): ?array
    {
        $best = null;

        foreach (glob((string) config('platform.update.directory').'/*/state.json') ?: [] as $file) {
            $state = json_decode((string) file_get_contents($file), true);

            if (is_array($state) && ($state['status'] ?? null) === 'completed' && is_dir(dirname($file).'/snapshot')
                && ($best === null || ($state['finished_at'] ?? 0) > ($best['finished_at'] ?? 0))) {
                $best = $state;
            }
        }

        // Only the update that produced the running version can be undone.
        return $best !== null && ($best['to_version'] ?? null) === (string) config('platform.version') ? $best : null;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function save(array $state): void
    {
        EnvWriter::atomicWrite($this->directory($state['id']).'/state.json', json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 0600);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function log(array &$state, string $message): void
    {
        $state['log'][] = '['.date('Y-m-d H:i:s').'] '.$message;
    }

    // ------------------------------------------------------------------------------------------
    // Stage / confirm / discard
    // ------------------------------------------------------------------------------------------

    /**
     * Verify an uploaded package and keep it in the private staging area.
     *
     * @return array<string, mixed> state (status "staged")
     */
    public function stage(string $uploadedZip, ?int $userId = null): array
    {
        if ($this->current() !== null && $this->current()['status'] === 'running') {
            throw new UpdateException('O actualizare este deja în curs.');
        }

        $maxBytes = (int) config('platform.update.max_package_mb', 256) * 1048576;

        if (! is_file($uploadedZip) || filesize($uploadedZip) > $maxBytes) {
            throw new UpdateException('Pachetul lipsește sau depășește dimensiunea maximă permisă.');
        }

        $id = date('YmdHis').Str::lower(Str::random(8));
        $dir = $this->directory($id);
        $package = $dir.'/package.zip';

        if (! @copy($uploadedZip, $package)) {
            $this->backups->deleteDirectory($dir);

            throw new UpdateException('Pachetul nu a putut fi copiat în zona privată de lucru.');
        }

        try {
            $result = $this->verifier->verify($package);
            $manifest = $result['manifest'];
            $current = (string) config('platform.version');
            $problems = $manifest->compatibilityProblems($current);

            if ($problems !== []) {
                throw new UpdateException(implode(' ', $problems));
            }
        } catch (Throwable $e) {
            $this->backups->deleteDirectory($dir);

            audit('update.rejected', null, ['reason' => Str::limit($e->getMessage(), 500)]);

            throw $e instanceof UpdateException ? $e : new UpdateException('Pachet respins: '.$e->getMessage(), 0, $e);
        }

        $new = $changed = 0;

        foreach ($manifest->files as $path => $info) {
            is_file($this->target($path)) ? $changed++ : $new++;
        }

        // A previously staged (never confirmed) package is replaced.
        if (($previous = $this->current()) !== null) {
            $this->discard($previous['id']);
        }

        $state = [
            'id' => $id,
            'status' => 'staged',
            'mode' => 'update',
            'step' => self::STEPS[0],
            'from_version' => $current,
            'to_version' => $manifest->version,
            'signed' => $result['signed'],
            'package_sha256' => $result['sha256'],
            'changelog' => $manifest->changelog,
            'has_migrations' => $manifest->migrations,
            'summary' => ['new' => $new, 'changed' => $changed, 'removed' => count($manifest->removed), 'total' => count($manifest->files)],
            'files' => array_keys($manifest->files),
            'removed' => $manifest->removed,
            'hashes' => array_map(fn (array $f): string => $f['sha256'], $manifest->files),
            'staged_by' => $userId,
            'staged_at' => time(),
            'cursor' => 0,
            'migrated' => false,
            'applied' => false,
            'backup_id' => null,
            'update_log_id' => null,
            'error' => null,
            'log' => [],
        ];

        $this->log($state, "Pachet verificat: {$current} → {$manifest->version}".($result['signed'] ? ' (semnătură validă)' : ' (NESEMNAT – permis doar în dezvoltare)').'.');
        $this->save($state);
        EnvWriter::atomicWrite((string) config('platform.update.directory').'/current.json', json_encode(['id' => $id]), 0600);

        audit('update.staged', null, ['to' => $manifest->version, 'sha256' => $result['sha256'], 'signed' => $result['signed']]);

        return $state;
    }

    public function discard(string $id): void
    {
        $state = $this->state($id);

        if ($state === null || $state['status'] !== 'staged') {
            return;
        }

        $this->backups->deleteDirectory($this->directory($id));
        @unlink((string) config('platform.update.directory').'/current.json');
    }

    /**
     * @return array<string, mixed>
     */
    public function confirm(string $id, ?int $userId = null): array
    {
        $state = $this->state($id);

        if ($state === null || $state['status'] !== 'staged') {
            throw new UpdateException('Pachetul nu mai este disponibil pentru confirmare.');
        }

        if ($state['from_version'] !== (string) config('platform.version')) {
            throw new UpdateException('Versiunea instalată s-a schimbat de la verificarea pachetului. Încărcați pachetul din nou.');
        }

        $log = UpdateLog::query()->create([
            'from_version' => $state['from_version'],
            'to_version' => $state['to_version'],
            'status' => UpdateStatus::Running,
            'package_sha256' => $state['package_sha256'],
            'started_at' => now(),
            'performed_by' => $userId,
        ]);

        $state['status'] = 'running';
        $state['update_log_id'] = (int) $log->getKey();
        $state['performed_by'] = $userId;
        $state['started_at'] = time();
        $this->log($state, 'Actualizare confirmată de operator.');
        $this->save($state);

        audit('update.started', $log, ['from' => $state['from_version'], 'to' => $state['to_version']]);

        return $state;
    }

    // ------------------------------------------------------------------------------------------
    // Stepping
    // ------------------------------------------------------------------------------------------

    /**
     * Run one unit of work. Returns the new state.
     *
     * @return array<string, mixed>
     */
    public function step(string $id): array
    {
        $state = $this->state($id);

        if ($state === null) {
            throw new UpdateException('Actualizarea nu a fost găsită.');
        }

        if ($state['status'] !== 'running') {
            return $state;
        }

        @set_time_limit(max(120, (int) ini_get('max_execution_time')));
        @ignore_user_abort(true);

        $step = $state['step'];

        try {
            $state = match ($step) {
                'backup' => $this->stepBackup($state),
                'extract' => $this->stepExtract($state),
                'snapshot' => $this->stepSnapshot($state),
                'maintenance' => $this->stepMaintenance($state),
                'apply' => $this->stepApply($state),
                'caches' => $this->stepCaches($state, 'migrate'),
                'migrate' => $this->stepMigrate($state),
                'seed' => $this->stepSeed($state),
                'health' => $this->stepHealth($state),
                'finish' => $this->stepFinish($state),
                'rb_files' => $this->rollbackFiles($state),
                'rb_db' => $this->rollbackDatabase($state),
                'rb_caches' => $this->stepCaches($state, 'rb_finish'),
                'rb_finish' => $this->rollbackFinish($state),
            };
        } catch (Throwable $e) {
            report($e);
            $state = $this->state($id) ?? $state; // steps persist progress themselves
            $state = $this->handleFailure($state, $step, $e);
        }

        $this->save($state);

        return $state;
    }

    /**
     * Run every remaining step in this process (CLI / tests). Web requests call step() one at a time.
     *
     * @return array<string, mixed>
     */
    public function runToEnd(string $id, int $maxSteps = 5000): array
    {
        $state = $this->state($id);

        for ($i = 0; $i < $maxSteps && $state !== null && $state['status'] === 'running'; $i++) {
            $state = $this->step($id);
        }

        return $state ?? throw new UpdateException('Actualizarea nu a fost găsită.');
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function handleFailure(array $state, string $step, Throwable $e): array
    {
        $message = Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()), 1500);
        $this->log($state, 'EROARE la pasul „'.(self::LABELS[$step] ?? $step).'”: '.$message);

        if (str_starts_with($step, 'rb_')) {
            // The rollback itself failed: stop here, keep maintenance on, operator must intervene.
            $state['status'] = 'failed';
            $state['error'] = 'Rollback eșuat: '.$message;
            $this->log($state, 'Rollback-ul automat a eșuat. Folosiți scriptul de urgență public/emergency-rollback.php (vedeți docs/UPDATE_SYSTEM_GUIDE.md).');
            $this->writeLog($state, UpdateStatus::Failed);

            return $state;
        }

        $state['error'] = $message;

        // Nothing on disk or in the database has been changed before the "apply" step.
        $changed = ! empty($state['applied']) || ! empty($state['migrated']) || $step === 'apply';

        if (! $changed) {
            $state['status'] = 'failed';
            $this->maintenance->disable();
            $this->log($state, 'Actualizare oprită înainte de orice modificare. Nimic de restaurat.');
            $this->writeLog($state, UpdateStatus::Failed);

            return $state;
        }

        $state['mode'] = 'rollback';
        $state['rollback_reason'] = 'automatic';
        $state['step'] = 'rb_files';
        $state['cursor'] = 0;
        $this->log($state, 'Se pornește rollback-ul automat.');

        return $state;
    }

    /** @param array<string, mixed> $state */
    protected function next(array $state, string $from): array
    {
        $steps = $state['mode'] === 'rollback' ? self::ROLLBACK_STEPS : self::STEPS;
        $index = array_search($from, $steps, true);
        $state['step'] = $steps[$index + 1] ?? $from;
        $state['cursor'] = 0;

        return $state;
    }

    // --- update track -----------------------------------------------------------------------

    /** @param array<string, mixed> $state */
    protected function stepBackup(array $state): array
    {
        if ($state['backup_id'] === null) {
            $backup = $this->backups->start(BackupType::Database, BackupTrigger::PreUpdate, $state['performed_by'] ?? null, ['label' => 'pre-update-'.$state['to_version'], 'upload' => false]);
            $state['backup_id'] = (int) $backup->getKey();
            $this->save($state);
        } else {
            $backup = Backup::query()->findOrFail($state['backup_id']);
        }

        if (! $this->backups->advance($backup, (float) config('platform.backup.web_time_budget', 15))) {
            return $state; // continue in the next request
        }

        $backup->refresh();

        if ($backup->status !== BackupStatus::Completed) {
            throw new UpdateException('Copia de siguranță dinaintea actualizării a eșuat: '.$backup->error);
        }

        // Plain SQL copy for rollback (also usable by the standalone emergency script).
        [$zip, $temp] = $this->backups->plainZip($backup);

        try {
            SafeZip::extract($zip, $this->directory($state['id']).'/snapshot', [], fn (string $name): bool => $name === 'database.sql');
        } finally {
            if ($temp !== null) {
                @unlink($temp);
            }
        }

        if (! is_file($this->directory($state['id']).'/snapshot/database.sql')) {
            throw new UpdateException('Exportul bazei de date nu a putut fi pregătit pentru rollback.');
        }

        UpdateLog::query()->whereKey($state['update_log_id'])->update(['backup_id' => $backup->getKey()]);
        $this->log($state, 'Copie de siguranță creată: '.$backup->filename);

        return $this->next($state, 'backup');
    }

    /** @param array<string, mixed> $state */
    protected function stepExtract(array $state): array
    {
        $dir = $this->directory($state['id']);
        $this->backups->deleteDirectory($dir.'/payload-extract');

        SafeZip::extract($dir.'/package.zip', $dir.'/payload-extract', ['allowed_roots' => ['manifest.json', 'manifest.sig', 'payload']],
            fn (string $name): bool => str_starts_with($name, 'payload/'));

        foreach ($state['files'] as $path) {
            $file = $dir.'/payload-extract/payload/'.$path;

            if (! is_file($file) || ! hash_equals($state['hashes'][$path], (string) hash_file('sha256', $file))) {
                throw new UpdateException("Fișier extras corupt: {$path}");
            }
        }

        $this->log($state, count($state['files']).' fișiere extrase și verificate (SHA-256).');

        return $this->next($state, 'extract');
    }

    /** @param array<string, mixed> $state */
    protected function stepSnapshot(array $state): array
    {
        $snapshot = $this->directory($state['id']).'/snapshot/files';
        $existing = [];
        $created = [];

        foreach ([...$state['files'], ...$state['removed']] as $path) {
            $target = $this->target($path);

            if (is_file($target) && ! is_link($target)) {
                $copy = $snapshot.'/'.$path;

                if (! is_dir(dirname($copy))) {
                    @mkdir(dirname($copy), 0750, true);
                }

                if (! @copy($target, $copy)) {
                    throw new UpdateException("Fișierul nu a putut fi salvat pentru rollback: {$path}");
                }

                $existing[] = $path;
            } elseif (in_array($path, $state['files'], true)) {
                $created[] = $path;
            }
        }

        EnvWriter::atomicWrite($this->directory($state['id']).'/snapshot/index.json', json_encode([
            'from_version' => $state['from_version'],
            'to_version' => $state['to_version'],
            'existing' => $existing,
            'created' => $created,
            'public_path' => public_path(),
            'base_path' => base_path(),
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);

        $state['cache_files'] = array_values(array_filter(['config.php', 'routes-v7.php', 'events.php'], fn (string $f): bool => is_file(base_path('bootstrap/cache/'.$f))));
        $this->log($state, count($existing).' fișiere existente salvate pentru rollback; '.count($created).' fișiere noi.');

        return $this->next($state, 'snapshot');
    }

    /** @param array<string, mixed> $state */
    protected function stepMaintenance(array $state): array
    {
        if (! $this->maintenance->isDown()) {
            $state['maintenance_secret'] = $this->maintenance->enable(180);
            $state['maintenance_by_update'] = true;
        } else {
            $state['maintenance_secret'] = $this->maintenance->secret();
        }

        $this->log($state, 'Mod mentenanță activat.');

        return $this->next($state, 'maintenance');
    }

    /** @param array<string, mixed> $state */
    protected function stepApply(array $state): array
    {
        $source = $this->directory($state['id']).'/payload-extract/payload';
        $limit = max(1, (int) config('platform.update.files_per_step', 1500));
        $files = $state['files'];
        $end = min(count($files), $state['cursor'] + $limit);

        $state['applied'] = true;
        $this->save($state); // from here on a failure requires a rollback

        for ($i = $state['cursor']; $i < $end; $i++) {
            $path = $files[$i];
            $target = $this->target($path);

            if (PackageManifest::pathProblem($path) !== null) {
                throw new UpdateException("Cale interzisă: {$path}");
            }

            if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
                throw new UpdateException('Directorul nu poate fi creat: '.dirname($path));
            }

            $temp = $target.'.pgupd-'.bin2hex(random_bytes(4));

            if (! @copy($source.'/'.$path, $temp)) {
                @unlink($temp);

                throw new UpdateException("Fișierul nu poate fi scris (permisiuni / spațiu pe disc): {$path}");
            }

            @chmod($temp, is_file($target) ? (fileperms($target) & 0777) : 0644);

            if (! @rename($temp, $target)) {
                @unlink($temp);

                throw new UpdateException("Fișierul nu poate fi înlocuit: {$path}");
            }

            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($target, true);
            }

            $state['cursor'] = $i + 1;
        }

        if ($state['cursor'] < count($files)) {
            return $state; // more files in the next request
        }

        foreach ($state['removed'] as $path) {
            $target = $this->target($path);

            if (PackageManifest::pathProblem($path) === null && is_file($target) && ! is_link($target)) {
                @unlink($target);
            }
        }

        $this->log($state, count($files).' fișiere scrise, '.count($state['removed']).' eliminate.');

        return $this->next($state, 'apply');
    }

    /** @param array<string, mixed> $state */
    protected function stepCaches(array $state, string $nextStep): array
    {
        $this->clearCaches();
        $this->log($state, 'Cache-uri golite (configurare, rute, vederi, opcache).');
        $state['step'] = $nextStep;
        $state['cursor'] = 0;

        return $state;
    }

    public function clearCaches(): void
    {
        foreach (glob(base_path('bootstrap/cache/*.php')) ?: [] as $file) {
            @unlink($file);
        }

        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $file) {
            @unlink($file);
        }

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /** @param array<string, mixed> $state */
    protected function stepMigrate(array $state): array
    {
        // Loaded code must be the new version (this is a fresh request after "apply").
        $state['migrated'] = true;
        $this->save($state);

        $code = Artisan::call('migrate', ['--force' => true]);
        $output = trim(Artisan::output());

        if ($code !== 0) {
            throw new UpdateException('Migrarea bazei de date a eșuat: '.Str::limit($output, 800));
        }

        $this->log($state, 'Migrări rulate. '.Str::limit(preg_replace('/\s+/', ' ', $output), 400));

        return $this->next($state, 'migrate');
    }

    /** @param array<string, mixed> $state */
    protected function stepSeed(array $state): array
    {
        $code = Artisan::call('db:seed', ['--class' => BaseDataSeeder::class, '--force' => true]);

        if ($code !== 0) {
            throw new UpdateException('Actualizarea datelor de bază a eșuat: '.Str::limit(trim(Artisan::output()), 800));
        }

        $this->log($state, 'Date de bază actualizate (BaseDataSeeder).');

        return $this->next($state, 'seed');
    }

    /** @param array<string, mixed> $state */
    protected function stepHealth(array $state): array
    {
        $report = $this->health->run($state['to_version'], $state['maintenance_secret'] ?? null);

        foreach ($report['checks'] as $check) {
            $this->log($state, 'Verificare: '.$check['label'].' – '.($check['ok'] ? 'OK' : 'EȘEC').($check['detail'] ? ' ('.$check['detail'].')' : ''));
        }

        if (! $report['ok']) {
            throw new UpdateException('Verificările de după actualizare au eșuat: '.implode('; ', array_map(
                fn (array $c): string => $c['label'].($c['detail'] ? ' ('.$c['detail'].')' : ''),
                array_filter($report['checks'], fn (array $c): bool => ! $c['ok']),
            )));
        }

        return $this->next($state, 'health');
    }

    /** @param array<string, mixed> $state */
    protected function stepFinish(array $state): array
    {
        $this->recache($state);

        if (! empty($state['maintenance_by_update'])) {
            $this->maintenance->disable();
        }

        $state['status'] = 'completed';
        $state['finished_at'] = time();
        $this->log($state, "Actualizare încheiată: versiunea {$state['to_version']} este activă.");
        $this->writeLog($state, UpdateStatus::Completed);

        // Staging files are no longer needed; the snapshot stays for a manual rollback.
        $dir = $this->directory($state['id']);
        $this->backups->deleteDirectory($dir.'/payload-extract');
        @unlink($dir.'/package.zip');
        $this->pruneSnapshots($state['id']);

        audit('update.completed', UpdateLog::query()->find($state['update_log_id']), ['from' => $state['from_version'], 'to' => $state['to_version']]);

        return $state;
    }

    // --- rollback track ---------------------------------------------------------------------

    /**
     * Manual rollback of the last completed update.
     *
     * @return array<string, mixed> state (status "running", mode "rollback")
     */
    public function rollbackLast(?int $userId = null, bool $restoreDatabase = true): array
    {
        $state = $this->lastCompleted();

        if ($state === null) {
            throw new UpdateException('Nu există o actualizare încheiată care să poată fi anulată (instantaneul nu mai este disponibil).');
        }

        if ($this->current() !== null && $this->current()['status'] === 'running') {
            throw new UpdateException('O actualizare este deja în curs.');
        }

        if ($restoreDatabase) {
            // Everything entered since the update would be lost: keep a copy first.
            $safety = $this->backups->create(BackupType::Database, BackupTrigger::PreUpdate, $userId, ['label' => 'pre-rollback-'.$state['to_version'], 'upload' => false]);

            if ($safety->status !== BackupStatus::Completed) {
                throw new UpdateException('Copia de siguranță dinaintea rollback-ului a eșuat: '.$safety->error);
            }

            $state['pre_rollback_backup'] = $safety->filename;
        }

        $state['status'] = 'running';
        $state['mode'] = 'rollback';
        $state['rollback_reason'] = 'manual';
        $state['step'] = 'rb_files';
        $state['cursor'] = 0;
        $state['applied'] = true;
        $state['migrated'] = $restoreDatabase;
        $state['error'] = null;
        $state['performed_by'] = $userId;
        $state['maintenance_secret'] = $this->maintenance->isDown() ? $this->maintenance->secret() : $this->maintenance->enable(180);
        $state['maintenance_by_update'] = true;
        $this->log($state, 'Rollback manual pornit de operator'.($restoreDatabase ? ' (fișiere + bază de date).' : ' (doar fișiere).'));
        $this->save($state);
        EnvWriter::atomicWrite((string) config('platform.update.directory').'/current.json', json_encode(['id' => $state['id']]), 0600);

        return $state;
    }

    /** @param array<string, mixed> $state */
    protected function rollbackFiles(array $state): array
    {
        $dir = $this->directory($state['id']).'/snapshot';
        $index = json_decode((string) @file_get_contents($dir.'/index.json'), true);

        if (! is_array($index)) {
            throw new UpdateException('Instantaneul fișierelor (snapshot/index.json) lipsește.');
        }

        foreach ($index['existing'] as $path) {
            $target = $this->target($path);

            if (! is_dir(dirname($target))) {
                @mkdir(dirname($target), 0755, true);
            }

            $temp = $target.'.pgrb-'.bin2hex(random_bytes(4));

            if (! @copy($dir.'/files/'.$path, $temp) || ! @rename($temp, $target)) {
                @unlink($temp);

                throw new UpdateException("Fișierul nu a putut fi restaurat: {$path}");
            }

            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($target, true);
            }
        }

        foreach ($index['created'] as $path) {
            $target = $this->target($path);

            if (is_file($target) && ! is_link($target)) {
                @unlink($target);
            }
        }

        $this->log($state, count($index['existing']).' fișiere restaurate, '.count($index['created']).' fișiere noi eliminate.');

        return $this->next($state, 'rb_files');
    }

    /** @param array<string, mixed> $state */
    protected function rollbackDatabase(array $state): array
    {
        if (empty($state['migrated'])) {
            $this->log($state, 'Baza de date nu a fost modificată – nu este necesară restaurarea.');

            return $this->next($state, 'rb_db');
        }

        $sql = $this->directory($state['id']).'/snapshot/database.sql';

        if (! is_file($sql)) {
            throw new UpdateException('Exportul bazei de date dinaintea actualizării lipsește.');
        }

        [$pdo, $driver] = $this->backups->dumpConnection(fresh: true);
        $result = (new DatabaseRestorer($pdo, $driver))->restore($sql);

        DB::purge('platform_backup');

        if ($driver !== 'sqlite') {
            DB::reconnect();
        }

        settings()->flush();
        $this->backups->syncIndex();
        $this->log($state, "Bază de date restaurată din copia dinaintea actualizării ({$result['statements']} instrucțiuni).");

        return $this->next($state, 'rb_db');
    }

    /** @param array<string, mixed> $state */
    protected function rollbackFinish(array $state): array
    {
        $this->recache($state);

        if (! empty($state['maintenance_by_update'])) {
            $this->maintenance->disable();
        }

        $state['status'] = 'rolled_back';
        $state['finished_at'] = time();
        $this->log($state, "Rollback încheiat: versiunea {$state['from_version']} este din nou activă.");
        $this->writeLog($state, UpdateStatus::RolledBack);

        $dir = $this->directory($state['id']);
        $this->backups->deleteDirectory($dir.'/payload-extract');
        @unlink($dir.'/package.zip');

        audit('update.rolled_back', null, ['from' => $state['to_version'], 'to' => $state['from_version'], 'reason' => $state['rollback_reason'] ?? null, 'error' => $state['error']]);

        return $state;
    }

    // ------------------------------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------------------------------

    /**
     * Absolute target of a payload path. `public/...` follows public_path() (public_html layout).
     */
    public function target(string $path): string
    {
        return str_starts_with($path, 'public/') ? public_path(substr($path, 7)) : base_path($path);
    }

    /**
     * Persist the outcome in `update_logs` (the row may have been re-created by a database rollback).
     *
     * @param  array<string, mixed>  $state
     */
    protected function writeLog(array $state, UpdateStatus $status): void
    {
        try {
            $log = UpdateLog::query()->find($state['update_log_id']) ?? new UpdateLog;

            $log->forceFill([
                'from_version' => $state['from_version'],
                'to_version' => $state['to_version'],
                'status' => $status,
                'package_sha256' => $state['package_sha256'],
                'backup_id' => $state['backup_id'] && Backup::query()->whereKey($state['backup_id'])->exists() ? $state['backup_id'] : null,
                'log' => implode("\n", $state['log']),
                'started_at' => isset($state['started_at']) ? date('Y-m-d H:i:s', $state['started_at']) : now(),
                'finished_at' => now(),
                'rolled_back_at' => $status === UpdateStatus::RolledBack ? now() : null,
            ])->save();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Re-create the caches that existed before the update (best effort).
     *
     * @param  array<string, mixed>  $state
     */
    protected function recache(array $state): void
    {
        $map = ['config.php' => 'config:cache', 'routes-v7.php' => 'route:cache', 'events.php' => 'event:cache'];

        foreach ((array) ($state['cache_files'] ?? []) as $file) {
            if (! isset($map[$file])) {
                continue;
            }

            try {
                if (Artisan::call($map[$file]) !== 0) {
                    @unlink(base_path('bootstrap/cache/'.$file));
                }
            } catch (Throwable) {
                @unlink(base_path('bootstrap/cache/'.$file));
            }
        }
    }

    protected function pruneSnapshots(string $keepId): void
    {
        $keep = max(1, (int) config('platform.update.keep_snapshots', 2));
        $dirs = array_filter(glob((string) config('platform.update.directory').'/*', GLOB_ONLYDIR) ?: [], fn (string $d): bool => basename($d) !== $keepId);
        rsort($dirs); // ids start with a timestamp

        foreach (array_slice(array_values($dirs), $keep - 1) as $dir) {
            $state = json_decode((string) @file_get_contents($dir.'/state.json'), true);

            if (! is_array($state) || in_array($state['status'] ?? '', ['completed', 'rolled_back', 'failed'], true)) {
                $this->backups->deleteDirectory($dir);
            }
        }
    }
}
