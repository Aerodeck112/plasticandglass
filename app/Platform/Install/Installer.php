<?php

namespace App\Platform\Install;

use App\Models\User;
use App\Platform\Cron\WebCron;
use App\Platform\Support\EnvWriter;
use App\Platform\Support\StorageLinker;
use App\Support\Settings;
use Database\Seeders\BaseDataSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Executes the installation (wizard step 6) as a sequence of small, idempotent tasks.
 * Each task runs in its own HTTP request, so a timeout or error never leaves a half-done step:
 * the wizard simply retries the first task that is not marked as done.
 */
class Installer
{
    /** task key => Romanian label */
    public const TASKS = [
        'env' => 'Scrierea fișierului de configurare (.env)',
        'migrate' => 'Crearea tabelelor în baza de date',
        'seed' => 'Date de bază (roluri, permisiuni, setări implicite)',
        'admin' => 'Crearea contului de administrator principal',
        'settings' => 'Salvarea setărilor (adresă site, e-mail, cron)',
        'content' => 'Importul conținutului inițial',
        'storage' => 'Legătura pentru fișiere publice și protecții de director',
        'optimize' => 'Optimizare (cache configurare, rute, vederi)',
    ];

    public function __construct(protected InstallState $state) {}

    /**
     * @return array<string, array{label: string, done: bool, note: ?string}>
     */
    public function tasks(): array
    {
        $out = [];

        foreach (self::TASKS as $key => $label) {
            $out[$key] = [
                'label' => $label,
                'done' => (bool) $this->state->get('tasks.'.$key.'.done', false),
                'note' => $this->state->get('tasks.'.$key.'.note'),
            ];
        }

        return $out;
    }

    public function nextTask(): ?string
    {
        foreach ($this->tasks() as $key => $task) {
            if (! $task['done']) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Run the next pending task. Returns its key (null when everything is done). Throws on failure.
     */
    public function runNext(): ?string
    {
        $task = $this->nextTask();

        if ($task === null) {
            return null;
        }

        if ($task !== 'env') {
            $this->applyRuntimeConfig();
        }

        $note = match ($task) {
            'env' => $this->writeEnv(),
            'migrate' => $this->migrate(),
            'seed' => $this->seed(),
            'admin' => $this->createAdmin(),
            'settings' => $this->saveSettings(),
            'content' => $this->importContent(),
            'storage' => $this->linkStorage(),
            'optimize' => $this->optimize(),
        };

        $this->state->put(['tasks.'.$task => ['done' => true, 'note' => $note]]);

        return $task;
    }

    /**
     * Point the running application at the database chosen in the wizard (the new .env is only
     * read by the NEXT request, and never under PHPUnit).
     */
    public function applyRuntimeConfig(): void
    {
        $db = (array) $this->state->get('database', []);

        if ($db === []) {
            throw new RuntimeException('Configurația bazei de date lipsește – reluați pasul 2.');
        }

        if (($db['driver'] ?? 'mysql') === 'sqlite') {
            config(['database.connections.sqlite.database' => $db['database'], 'database.default' => 'sqlite']);
        } else {
            $name = ($db['server'] ?? '') === 'MariaDB' ? 'mariadb' : 'mysql';

            foreach (['mysql', 'mariadb'] as $connection) {
                config([
                    "database.connections.{$connection}.host" => $db['host'] ?? '127.0.0.1',
                    "database.connections.{$connection}.port" => (string) ($db['port'] ?? '3306'),
                    "database.connections.{$connection}.database" => $db['database'] ?? '',
                    "database.connections.{$connection}.username" => $db['username'] ?? '',
                    "database.connections.{$connection}.password" => $db['password'] ?? '',
                    "database.connections.{$connection}.unix_socket" => $db['socket'] ?? '',
                ]);
            }

            config(['database.default' => $name]);
        }

        DB::purge();
        app(Settings::class)->flush();

        if ($timezone = $this->state->get('site.timezone')) {
            config(['app.timezone' => $timezone]);
            date_default_timezone_set($timezone);
        }

        if ($url = $this->state->get('site.url')) {
            config(['app.url' => $url]);
        }
    }

    /**
     * @return array<string, string|int|bool|null>
     */
    public function envValues(): array
    {
        $db = (array) $this->state->get('database', []);
        $existing = (new EnvWriter($this->state->envPath()))->read();
        $key = $existing['APP_KEY'] ?? '';

        if ($key === '') {
            $key = (string) config('app.key') ?: 'base64:'.base64_encode(random_bytes(32));
        }

        $values = [
            'APP_NAME' => (string) $this->state->get('site.name', config('platform.name', 'Plastic and Glass')),
            'APP_ENV' => 'production',
            'APP_KEY' => $key,
            'APP_DEBUG' => false,
            'APP_URL' => (string) $this->state->get('site.url', 'http://localhost'),
            'APP_TIMEZONE' => (string) $this->state->get('site.timezone', 'Europe/Bucharest'),
            'APP_LOCALE' => 'ro',
            'LOG_CHANNEL' => 'stack',
            'LOG_STACK' => 'daily',
            'LOG_LEVEL' => 'warning',
            'SESSION_DRIVER' => 'file',
            'SESSION_ENCRYPT' => true,
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'database',
            'FILESYSTEM_DISK' => 'local',
        ];

        if (($db['driver'] ?? 'mysql') === 'sqlite') {
            $values += ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => (string) $db['database']];
        } else {
            $values += [
                'DB_CONNECTION' => ($db['server'] ?? '') === 'MariaDB' ? 'mariadb' : 'mysql',
                'DB_HOST' => (string) ($db['host'] ?? 'localhost'),
                'DB_PORT' => (string) ($db['port'] ?? '3306'),
                'DB_DATABASE' => (string) ($db['database'] ?? ''),
                'DB_USERNAME' => (string) ($db['username'] ?? ''),
                'DB_PASSWORD' => (string) ($db['password'] ?? ''),
                'DB_SOCKET' => (string) ($db['socket'] ?? ''),
            ];
        }

        return $values;
    }

    protected function writeEnv(): ?string
    {
        $path = $this->state->envPath();

        if (! is_file($path) && is_file(base_path('.env.example'))) {
            @copy(base_path('.env.example'), $path);
        }

        (new EnvWriter($path))->write($this->envValues());

        return null;
    }

    protected function migrate(): ?string
    {
        @set_time_limit(300);

        $code = Artisan::call('migrate', ['--force' => true]);

        if ($code !== 0) {
            throw new RuntimeException('Migrarea bazei de date a eșuat: '.trim(Artisan::output()));
        }

        return null;
    }

    protected function seed(): ?string
    {
        @set_time_limit(300);

        $code = Artisan::call('db:seed', ['--class' => BaseDataSeeder::class, '--force' => true]);

        if ($code !== 0) {
            throw new RuntimeException('Datele de bază nu au putut fi create: '.trim(Artisan::output()));
        }

        return null;
    }

    protected function createAdmin(): ?string
    {
        $admin = (array) $this->state->get('admin', []);

        if (empty($admin['email']) || empty($admin['password_hash'])) {
            throw new RuntimeException('Datele administratorului lipsesc – reluați pasul 4.');
        }

        $user = User::query()->where('email', $admin['email'])->first() ?? new User;
        $user->forceFill([
            'name' => $admin['name'],
            'email' => $admin['email'],
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        // The hash was produced in step 4; bypass the "hashed" cast so it is not hashed twice.
        $user->setRawAttributes(array_merge($user->getAttributes(), ['password' => $admin['password_hash']]));
        $user->save();

        if (! Hash::isHashed($user->getAttributes()['password'])) {
            throw new RuntimeException('Parola administratorului nu a putut fi salvată în siguranță.');
        }

        $user->syncRoles(['super-admin']);

        return $admin['email'];
    }

    protected function saveSettings(): ?string
    {
        $settings = app(Settings::class);
        $settings->set('company.website', (string) $this->state->get('site.url'));

        $mail = (array) $this->state->get('mail', []);

        if (! empty($mail['configured'])) {
            $settings->setMany([
                'mail.smtp_host' => $mail['host'] ?? null,
                'mail.smtp_port' => isset($mail['port']) ? (int) $mail['port'] : null,
                'mail.smtp_username' => $mail['username'] ?? null,
                'mail.smtp_encryption' => $mail['encryption'] ?? null,
                'mail.from_address' => $mail['from_address'] ?? null,
                'mail.from_name' => $mail['from_name'] ?? null,
            ], encrypted: false);
            $settings->setEncrypted('mail.smtp_password', $mail['password'] ?? null);
        }

        // Web-cron secret: only its hash is stored; the plain value stays in the encrypted wizard
        // state until the lock is written (shown once in step 7).
        $secret = $this->state->get('cron.secret');

        if (! is_string($secret) || $secret === '') {
            $secret = WebCron::generateSecret();
            $this->state->put(['cron.secret' => $secret]);
        }

        app(WebCron::class)->storeSecret($secret);

        return null;
    }

    protected function importContent(): ?string
    {
        $class = 'Database\\Seeders\\InitialContentSeeder';

        if (! $this->state->get('site.import_content', true)) {
            return 'Omis la cererea operatorului.';
        }

        if (! class_exists($class)) {
            return 'Pachetul nu conține conținut inițial – pas omis.';
        }

        @set_time_limit(300);

        $code = Artisan::call('db:seed', ['--class' => $class, '--force' => true]);

        if ($code !== 0) {
            throw new RuntimeException('Importul conținutului inițial a eșuat: '.trim(Artisan::output()));
        }

        return 'Conținut inițial importat.';
    }

    protected function linkStorage(): ?string
    {
        $linker = app(StorageLinker::class);
        $mode = $linker->link();
        $linker->writeProtections();
        $linker->rememberPublicPath();

        return match ($mode) {
            'symlink' => 'Legătură simbolică public/storage creată.',
            'exists' => 'Legătura public/storage exista deja.',
            default => 'symlink() indisponibil – fișierele publice sunt servite prin ruta /storage (fallback PHP).',
        };
    }

    protected function optimize(): ?string
    {
        $notes = [];

        foreach (['view:cache' => 'vederi', 'config:cache' => 'configurare', 'route:cache' => 'rute'] as $command => $label) {
            try {
                $code = Artisan::call($command);
                $notes[] = $label.($code === 0 ? ': ok' : ': omis');

                if ($code !== 0) {
                    $this->clearCache($command);
                }
            } catch (Throwable $e) {
                $this->clearCache($command);
                $notes[] = $label.': omis ('.class_basename($e).')';
            }
        }

        return implode(', ', $notes);
    }

    protected function clearCache(string $command): void
    {
        try {
            Artisan::call(str_replace(':cache', ':clear', $command));
        } catch (Throwable) {
            // best effort
        }
    }

    /**
     * Final verification list (step 8).
     *
     * @return list<array{key: string, label: string, status: string, value: string}>
     */
    public function verification(): array
    {
        $checks = [];
        $add = function (string $key, string $label, string $status, string $value) use (&$checks): void {
            $checks[] = compact('key', 'label', 'status', 'value');
        };

        try {
            $this->applyRuntimeConfig();
            DB::connection()->getPdo();
            $ok = Schema::hasTable('migrations') && Schema::hasTable('users') && User::query()->count() > 0;
            $add('db', 'Bază de date conectată, tabele și administrator create', $ok ? 'ok' : 'fail', $ok ? 'da' : 'incomplet');
        } catch (Throwable $e) {
            $add('db', 'Bază de date conectată', 'fail', class_basename($e));
        }

        $writable = is_writable(storage_path()) && is_writable(storage_path('app')) && is_writable(base_path('bootstrap/cache'));
        $add('storage', 'Directoarele storage/ și bootstrap/cache pot fi scrise', $writable ? 'ok' : 'fail', $writable ? 'da' : 'nu');

        $url = (string) $this->state->get('site.url', '');
        $https = str_starts_with($url, 'https://');
        $add('https', 'Site servit prin HTTPS', $https ? 'ok' : 'warn', $https ? 'da' : 'nu – activați certificatul SSL (cPanel → „SSL/TLS Status”) și treceți APP_URL pe https');

        $env = (new EnvWriter($this->state->envPath()))->read();
        $debugOff = ($env['APP_DEBUG'] ?? 'false') === 'false' && ($env['APP_ENV'] ?? '') === 'production';
        $add('debug', 'Mod depanare dezactivat (APP_DEBUG=false, APP_ENV=production)', $debugOff ? 'ok' : 'fail', $debugOff ? 'da' : 'nu');

        $probe = app(ExposureProbe::class)->run($url);
        $add('exposure', 'Fișierele sensibile (.env, storage/) NU sunt accesibile din browser', $probe['status'], $probe['message']);

        $cron = app(\App\Platform\Cron\CronRecorder::class)->lastHeartbeat();
        $add('cron', 'Cron activ (ultima rulare înregistrată)', $cron ? 'ok' : 'warn',
            $cron ? $cron->timezone(config('app.timezone'))->format('d.m.Y H:i:s') : 'încă nicio rulare – configurați cron-ul conform pasului 7 (puteți finaliza și reveni în „Stare sistem”)');

        return $checks;
    }
}
