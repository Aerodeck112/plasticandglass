<?php

namespace App\Platform\Http\Controllers;

use App\Http\Middleware\InstallerAccess;
use App\Platform\Cron\CronInstructions;
use App\Platform\Install\DatabaseTester;
use App\Platform\Install\Installer;
use App\Platform\Install\InstallState;
use App\Platform\Install\RequirementsChecker;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

/**
 * Web installer wizard (/install). Self-contained: no database, no built assets, file sessions.
 * State lives encrypted on disk (InstallState), so every step can be resumed after a failure.
 */
class InstallController extends Controller
{
    public function __construct(
        protected InstallState $state,
        protected RequirementsChecker $requirements,
        protected Installer $installer,
    ) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('install.step', $this->state->currentStep());
    }

    // --- token gate -------------------------------------------------------------------------

    public function showToken(Request $request): View|RedirectResponse
    {
        if ($this->authorized($request)) {
            return redirect()->route('install.index');
        }

        return view('install.token', ['tokenPath' => $this->displayPath($this->state->tokenPath())]);
    }

    public function verifyToken(Request $request): RedirectResponse
    {
        $key = 'install-token:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['token' => __('platform.install.token_throttled')]);
        }

        if (! $this->state->verifyToken($request->string('token')->toString())) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['token' => __('platform.install.token_invalid')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put(InstallerAccess::SESSION_KEY, hash('sha256', $this->state->token()));

        return redirect()->route('install.index');
    }

    protected function authorized(Request $request): bool
    {
        $value = $request->session()->get(InstallerAccess::SESSION_KEY);

        return is_string($value) && hash_equals(hash('sha256', $this->state->token()), $value);
    }

    // --- steps ------------------------------------------------------------------------------

    public function show(Request $request, string $step): View|RedirectResponse
    {
        if (! $this->state->canAccess($step)) {
            return redirect()->route('install.step', $this->state->currentStep());
        }

        $data = match ($step) {
            'requirements' => $this->requirementsData(),
            'database' => ['db' => array_diff_key((array) $this->state->get('database', []), ['password' => 1]), 'allowSqlite' => (bool) config('platform.install.allow_sqlite')],
            'site' => $this->siteData($request),
            'admin' => ['admin' => array_diff_key((array) $this->state->get('admin', []), ['password_hash' => 1])],
            'mail' => ['mail' => array_diff_key((array) $this->state->get('mail', []), ['password' => 1])],
            'run' => ['tasks' => $this->installer->tasks(), 'next' => $this->installer->nextTask()],
            'cron' => $this->cronData(),
            'finish' => ['checks' => $this->installer->verification(), 'probeUrl' => rtrim((string) $this->state->get('site.url'), '/').'/.env'],
        };

        return view('install.'.$step, $data + [
            'step' => $step,
            'steps' => InstallState::STEPS,
            'state' => $this->state,
        ]);
    }

    public function store(Request $request, string $step): RedirectResponse|Response
    {
        if (! $this->state->canAccess($step)) {
            return redirect()->route('install.step', $this->state->currentStep());
        }

        return match ($step) {
            'requirements' => $this->storeRequirements(),
            'database' => $this->storeDatabase($request),
            'site' => $this->storeSite($request),
            'admin' => $this->storeAdmin($request),
            'mail' => $this->storeMail($request),
            'run' => $this->storeRun(),
            'cron' => $this->advance('cron'),
            'finish' => $this->storeFinish(),
        };
    }

    protected function advance(string $step): RedirectResponse
    {
        $this->state->complete($step);

        return redirect()->route('install.step', $this->state->currentStep());
    }

    /** @return array<string, mixed> */
    protected function requirementsData(): array
    {
        $checks = $this->requirements->all();

        return ['checks' => $checks, 'passes' => $this->requirements->passes($checks)];
    }

    protected function storeRequirements(): RedirectResponse
    {
        if (! $this->requirements->passes($this->requirements->all())) {
            return back()->withErrors(['requirements' => 'Serverul nu îndeplinește toate cerințele obligatorii (marcate cu roșu). Corectați-le și reîncărcați pagina.']);
        }

        return $this->advance('requirements');
    }

    protected function storeDatabase(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'driver' => ['required', Rule::in(config('platform.install.allow_sqlite') ? ['mysql', 'sqlite'] : ['mysql'])],
            'host' => ['required_if:driver,mysql', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._:\-\/]+$/'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F]/'],
            'username' => ['required_if:driver,mysql', 'nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F]/'],
            'password' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F]/'],
            'socket' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._\-\/]+$/'],
        ], [], ['host' => 'gazdă', 'port' => 'port', 'database' => 'nume bază de date', 'username' => 'utilizator', 'password' => 'parolă']);

        $data['port'] = (int) ($data['port'] ?? 3306);
        $data['password'] = (string) ($data['password'] ?? '');

        // Keep the stored password when the field is left empty on a re-visit of the step.
        if ($data['password'] === '' && $request->boolean('keep_password')) {
            $data['password'] = (string) $this->state->get('database.password', '');
        }

        $result = app(DatabaseTester::class)->test($data);

        if (! $result['ok']) {
            return back()->withInput($request->except('password'))->withErrors(['database' => $result['message']]);
        }

        $data['server'] = $result['details']['server'] ?? null;

        // A different database invalidates anything the "run" step already did.
        $this->state->put(['database' => $data, 'tasks' => [], 'done.run' => false, 'db_result' => $result]);
        $this->state->complete('database');

        return redirect()->route('install.step', $this->state->currentStep())
            ->with('notice', $result['message'])
            ->with('warnings', $result['warnings']);
    }

    /** @return array<string, mixed> */
    protected function siteData(Request $request): array
    {
        $detected = rtrim($request->getSchemeAndHttpHost().$request->getBasePath(), '/');
        $httpsAvailable = null;

        if (! $request->isSecure()) {
            try {
                $httpsAvailable = Http::timeout(3)->connectTimeout(2)->withoutRedirecting()
                    ->get('https://'.$request->getHttpHost().$request->getBasePath().'/up')->status() < 500;
            } catch (Throwable) {
                $httpsAvailable = false;
            }
        }

        return [
            'site' => (array) $this->state->get('site', []) + ['url' => $detected, 'timezone' => 'Europe/Bucharest', 'name' => config('platform.name')],
            'detected' => $detected,
            'isSecure' => $request->isSecure(),
            'httpsAvailable' => $httpsAvailable,
            'timezones' => DateTimeZone::listIdentifiers(),
            'hasContentSeeder' => class_exists('Database\\Seeders\\InitialContentSeeder'),
        ];
    }

    protected function storeSite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'not_regex:/[\x00-\x1F]/'],
            'url' => ['required', 'url:http,https', 'max:255', 'not_regex:/[\s"\'<>\\\\]/'],
            'timezone' => ['required', 'timezone:all'],
        ], [], ['name' => 'numele site-ului', 'url' => 'adresa site-ului', 'timezone' => 'fus orar']);

        $data['url'] = rtrim($data['url'], '/');
        $data['import_content'] = $request->boolean('import_content');

        $this->state->put(['site' => $data, 'tasks.env' => null, 'tasks.settings' => null, 'tasks.content' => null, 'tasks.optimize' => null, 'done.run' => false]);

        return $this->advance('site');
    }

    protected function storeAdmin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
        ], [
            'password.confirmed' => 'Cele două parole nu coincid.',
        ], ['name' => 'nume', 'email' => 'e-mail', 'password' => 'parolă']);

        $this->state->put([
            'admin' => ['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'password_hash' => Hash::make($data['password'])],
            'tasks.admin' => null,
            'done.run' => false,
        ]);

        return $this->advance('admin');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateMail(Request $request): array
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['required', 'email:rfc', 'max:190'],
            'from_name' => ['nullable', 'string', 'max:120'],
        ], [], ['host' => 'server SMTP', 'port' => 'port', 'encryption' => 'criptare', 'username' => 'utilizator', 'password' => 'parolă', 'from_address' => 'adresă expeditor', 'from_name' => 'nume expeditor']);

        if (($data['password'] ?? '') === '' && $request->boolean('keep_password')) {
            $data['password'] = (string) $this->state->get('mail.password', '');
        }

        return $data;
    }

    protected function storeMail(Request $request): RedirectResponse
    {
        if ($request->input('action') === 'skip') {
            $this->state->put(['mail' => ['configured' => false], 'tasks.settings' => null, 'done.run' => false]);

            return $this->advance('mail');
        }

        $data = $this->validateMail($request);
        $this->state->put(['mail' => $data + ['configured' => true], 'tasks.settings' => null, 'done.run' => false]);

        return $this->advance('mail');
    }

    public function testMail(Request $request): RedirectResponse
    {
        $data = $this->validateMail($request);
        $to = $request->validate(['test_to' => ['required', 'email:rfc']], [], ['test_to' => 'adresa de test'])['test_to'];

        // Remember what was typed so the form is not lost.
        $this->state->put(['mail' => $data + ['configured' => true]]);

        try {
            $mailer = Mail::build([
                'transport' => 'smtp',
                'scheme' => $data['encryption'] === 'ssl' ? 'smtps' : 'smtp',
                'host' => $data['host'],
                'port' => (int) $data['port'],
                'username' => $data['username'] ?: null,
                'password' => $data['password'] ?: null,
                'timeout' => 12,
                'auto_tls' => $data['encryption'] !== 'none',
            ]);

            $mailer->raw("Acesta este un mesaj de test trimis de programul de instalare Plastic and Glass.\nDacă îl citiți, setările SMTP sunt corecte.", function ($message) use ($data, $to): void {
                $message->to($to)->from($data['from_address'], $data['from_name'] ?: config('platform.name'))->subject('Test SMTP – instalare Plastic and Glass');
            });
        } catch (Throwable $e) {
            return redirect()->route('install.step', 'mail')->withErrors(['mail' => 'Trimiterea a eșuat: '.preg_replace('/\s+/', ' ', mb_substr($e->getMessage(), 0, 400))]);
        }

        return redirect()->route('install.step', 'mail')->with('notice', "Mesajul de test a fost trimis către {$to}. Verificați căsuța de e-mail (și dosarul Spam).");
    }

    protected function storeRun(): RedirectResponse
    {
        try {
            $task = $this->installer->runNext();
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('install.step', 'run')->withErrors(['run' => preg_replace('/\s+/', ' ', mb_substr($e->getMessage(), 0, 800))]);
        }

        if ($task === null || $this->installer->nextTask() === null) {
            return $this->advance('run');
        }

        return redirect()->route('install.step', 'run');
    }

    /** @return array<string, mixed> */
    protected function cronData(): array
    {
        return [
            'cron' => app(CronInstructions::class)->build((string) $this->state->get('site.url'), $this->state->get('cron.secret')),
            'procOpen' => RequirementsChecker::functionAvailable('proc_open'),
        ];
    }

    protected function storeFinish(): RedirectResponse|Response
    {
        $failed = array_filter($this->installer->verification(), fn (array $check): bool => $check['status'] === 'fail');

        if ($failed !== []) {
            return back()->withErrors(['finish' => 'Instalarea nu poate fi încheiată până când verificările marcate cu roșu nu sunt rezolvate.']);
        }

        $url = (string) $this->state->get('site.url');
        $email = (string) $this->state->get('admin.email');

        $this->state->lock();
        session()->forget(InstallerAccess::SESSION_KEY);

        try {
            audit('platform.installed', null, ['version' => config('platform.version')]);
        } catch (Throwable) {
        }

        // Rendered directly: after the lock every /install URL is 404.
        return response()->view('install.done', ['url' => $url, 'email' => $email, 'steps' => InstallState::STEPS, 'step' => 'done']);
    }

    protected function displayPath(string $path): string
    {
        $base = base_path();

        return str_starts_with($path, $base) ? ltrim(substr($path, strlen($base)), '/') : $path;
    }
}
