<?php

namespace App\Platform\Install;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Asks the web server (over HTTP, like a visitor would) for files that must never be public.
 */
class ExposureProbe
{
    /** path => marker that proves the real file was served */
    public const TARGETS = [
        '.env' => 'APP_KEY=',
        '.env.example' => 'APP_KEY=',
        'composer.json' => '"laravel/framework"',
        'storage/logs/laravel.log' => null,
        'storage/app/installed.lock' => 'installed_at',
        'vendor/autoload.php' => null,
        'artisan' => 'Illuminate',
    ];

    /**
     * @return array{status: string, message: string, exposed: list<string>}
     */
    public function run(string $baseUrl): array
    {
        $baseUrl = rtrim($baseUrl, '/');

        if ($baseUrl === '') {
            return ['status' => 'warn', 'message' => 'adresa site-ului nu este cunoscută', 'exposed' => []];
        }

        $prefixes = [''];
        $layout = RequirementsChecker::layout();

        if ($layout['type'] === 'nested' && $layout['relative']) {
            $prefixes[] = '/'.$layout['relative'];
        }

        $exposed = [];
        $reached = false;

        foreach ($prefixes as $prefix) {
            foreach (self::TARGETS as $path => $marker) {
                try {
                    $response = Http::timeout(4)->connectTimeout(3)->withoutRedirecting()->withOptions(['verify' => false])
                        ->get($baseUrl.$prefix.'/'.$path);
                } catch (Throwable) {
                    continue;
                }

                $reached = true;

                if ($response->status() !== 200) {
                    continue;
                }

                $body = substr($response->body(), 0, 65536);

                // A 200 answer is only an exposure when it is the real file, not the app's own HTML page.
                if ($marker !== null ? str_contains($body, $marker) : ! str_contains(strtolower($body), '<html')) {
                    $exposed[] = $prefix.'/'.$path;
                }
            }

            if (! $reached) {
                break; // server cannot call itself – do not wait for every target to time out
            }
        }

        if ($exposed !== []) {
            return ['status' => 'fail', 'message' => 'ACCESIBILE PUBLIC: '.implode(', ', $exposed).' – corectați rădăcina web înainte de a continua', 'exposed' => $exposed];
        }

        if (! $reached) {
            return ['status' => 'warn', 'message' => 'serverul nu s-a putut interoga singur; verificați manual în browser că '.$baseUrl.'/.env răspunde cu 403/404', 'exposed' => []];
        }

        return ['status' => 'ok', 'message' => 'verificat prin HTTP (403/404)', 'exposed' => []];
    }
}
