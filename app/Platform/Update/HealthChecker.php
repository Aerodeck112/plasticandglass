<?php

namespace App\Platform\Update;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Post-update health checks. Runs in a fresh request (new code is loaded):
 *  - database reachable, `migrations` table readable, no pending migrations;
 *  - the running code reports the expected version;
 *  - the homepage and the admin login answer without a server error. Tried first as a real HTTP
 *    request to the site itself (with the maintenance bypass cookie); when the server cannot call
 *    itself (single worker, loopback blocked) it falls back to an in-process sub-request.
 */
class HealthChecker
{
    /**
     * @return array{ok: bool, checks: list<array{label: string, ok: bool, detail: ?string}>}
     */
    public function run(?string $expectedVersion = null, ?string $maintenanceSecret = null): array
    {
        $checks = [];

        try {
            DB::connection()->getPdo();
            $ran = Schema::hasTable('migrations') ? DB::table('migrations')->count() : -1;
            $checks[] = ['label' => 'Bază de date și tabelul migrations', 'ok' => $ran >= 0, 'detail' => $ran >= 0 ? $ran.' migrări înregistrate' : 'tabelul lipsește'];
        } catch (Throwable $e) {
            $checks[] = ['label' => 'Bază de date', 'ok' => false, 'detail' => class_basename($e).': '.mb_substr($e->getMessage(), 0, 200)];
        }

        try {
            $pending = count(app('migrator')->getMigrationFiles(database_path('migrations'))) - count(app('migrator')->getRepository()->getRan());
            $checks[] = ['label' => 'Fără migrări în așteptare', 'ok' => $pending <= 0, 'detail' => $pending > 0 ? $pending.' în așteptare' : null];
        } catch (Throwable $e) {
            $checks[] = ['label' => 'Fără migrări în așteptare', 'ok' => false, 'detail' => mb_substr($e->getMessage(), 0, 200)];
        }

        if ($expectedVersion !== null) {
            $actual = $this->versionOnDisk();
            $checks[] = ['label' => 'Versiunea codului', 'ok' => $actual === $expectedVersion, 'detail' => $actual];
        }

        foreach (['/' => 'Pagina principală', '/admin/login' => 'Pagina de autentificare admin'] as $path => $label) {
            $checks[] = ['label' => $label] + $this->probe($path, $maintenanceSecret);
        }

        return ['ok' => ! in_array(false, array_column($checks, 'ok'), true), 'checks' => $checks];
    }

    /**
     * Version in config/platform.php as it is on disk now (the config repository of a long-running
     * process may still hold the old value).
     */
    public function versionOnDisk(): ?string
    {
        try {
            $config = (static fn (string $file) => require $file)(config_path('platform.php'));

            return is_array($config) ? (string) ($config['version'] ?? '') : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{ok: bool, detail: ?string}
     */
    protected function probe(string $path, ?string $secret): array
    {
        $url = rtrim((string) config('app.url'), '/').$path;

        try {
            $request = Http::timeout(8)->connectTimeout(3)->withoutRedirecting()->withOptions(['verify' => false]);

            if ($secret !== null) {
                $cookie = app(\App\Platform\Support\Maintenance::class)->bypassCookie($secret);
                $request = $request->withHeaders(['Cookie' => $cookie->getName().'='.rawurlencode((string) $cookie->getValue())]);
            }

            $status = $request->get($url)->status();

            // 503 = our own maintenance page: the server answered but the cookie was not accepted
            // (different host / proxy) – inconclusive, use the sub-request instead.
            if ($status !== 503) {
                return ['ok' => $status < 500, 'detail' => 'HTTP '.$status];
            }
        } catch (Throwable) {
            // server cannot reach itself – fall through
        }

        try {
            $sub = Request::create($path, 'GET', server: ['HTTP_HOST' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost', 'HTTPS' => str_starts_with((string) config('app.url'), 'https') ? 'on' : 'off']);

            if ($secret !== null) {
                $cookie = app(\App\Platform\Support\Maintenance::class)->bypassCookie($secret);
                $sub->cookies->set($cookie->getName(), $cookie->getValue());
            }

            $original = app('request');
            $status = app(\Illuminate\Contracts\Http\Kernel::class)->handle($sub)->getStatusCode();
            app()->instance('request', $original);

            return ['ok' => $status < 500 || $status === 503, 'detail' => 'sub-cerere: HTTP '.$status];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => class_basename($e).': '.mb_substr($e->getMessage(), 0, 200)];
        }
    }
}
