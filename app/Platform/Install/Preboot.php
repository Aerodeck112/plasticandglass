<?php

namespace App\Platform\Install;

/**
 * Pre-boot guard used by public/index.php BEFORE the framework (and Composer autoloader) is loaded.
 *
 * Plain PHP on purpose: it must work when .env does not exist yet, when vendor/ is missing and it
 * must never show a stack trace. It
 *  - checks the PHP version and that vendor/ was uploaded,
 *  - creates the runtime directories an unpacked ZIP may lack,
 *  - creates .env from .env.example on the very first request (fresh APP_KEY, production,
 *    APP_DEBUG=false, file sessions/cache – no database needed for the installer).
 */
final class Preboot
{
    public const MIN_PHP_ID = 80300;

    public const DIRECTORIES = [
        'storage/app', 'storage/app/public', 'storage/app/private', 'storage/framework',
        'storage/framework/cache', 'storage/framework/cache/data', 'storage/framework/sessions',
        'storage/framework/views', 'storage/logs', 'bootstrap/cache',
    ];

    /**
     * Returns null when the application can boot, otherwise ['title' => …, 'lines' => […]] (Romanian).
     *
     * @return null|array{title: string, lines: list<string>}
     */
    public static function check(string $base, ?int $phpVersionId = null): ?array
    {
        $base = rtrim($base, '/\\');
        $phpVersionId = $phpVersionId === null ? PHP_VERSION_ID : $phpVersionId;

        if ($phpVersionId < self::MIN_PHP_ID) {
            return [
                'title' => 'Versiune PHP prea veche',
                'lines' => [
                    'Aplicația necesită PHP 8.3 sau mai nou. Serverul rulează PHP '.PHP_VERSION.'.',
                    'În cPanel deschideți „Select PHP Version” (sau „MultiPHP Manager”), alegeți PHP 8.3 pentru acest domeniu și reîncărcați pagina.',
                ],
            ];
        }

        if (! is_file($base.'/vendor/autoload.php')) {
            return [
                'title' => 'Fișierele aplicației sunt incomplete',
                'lines' => [
                    'Directorul „vendor” lipsește. Încărcați și dezarhivați din nou arhiva completă de instalare (plasticandglass-v….zip), nu doar o parte din fișiere.',
                ],
            ];
        }

        $unwritable = [];

        foreach (self::DIRECTORIES as $dir) {
            $path = $base.'/'.$dir;

            if (! is_dir($path)) {
                @mkdir($path, 0755, true);
            }

            if (! is_dir($path) || ! is_writable($path)) {
                $unwritable[] = $dir;
            }
        }

        if ($unwritable !== []) {
            return [
                'title' => 'Directoare fără drept de scriere',
                'lines' => [
                    'Serverul nu poate scrie în: '.implode(', ', $unwritable).'.',
                    'În cPanel → File Manager selectați directoarele „storage” și „bootstrap/cache”, alegeți „Permissions” și setați 755 (sau 775) inclusiv pentru subdirectoare, apoi reîncărcați pagina.',
                ],
            ];
        }

        if (is_file($base.'/.env')) {
            return null;
        }

        if (is_file($base.'/storage/app/installed.lock')) {
            return [
                'title' => 'Fișierul de configurare lipsește',
                'lines' => [
                    'Aplicația este instalată, dar fișierul „.env” nu a fost găsit. Nu a fost generat unul nou, pentru că o cheie nouă ar face imposibilă citirea datelor criptate existente.',
                    'Restaurați fișierul „.env” dintr-o copie de siguranță (arhivele de backup criptate îl conțin în directorul „env”).',
                ],
            ];
        }

        return self::createEnv($base);
    }

    /**
     * @return null|array{title: string, lines: list<string>}
     */
    public static function createEnv(string $base): ?array
    {
        $example = $base.'/.env.example';

        if (! is_file($example) || ! is_readable($example)) {
            return [
                'title' => 'Fișierele aplicației sunt incomplete',
                'lines' => ['Fișierul „.env.example” lipsește din directorul aplicației. Încărcați din nou arhiva completă de instalare.'],
            ];
        }

        $overrides = [
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://localhost',
            'LOG_STACK' => 'daily',
            'LOG_LEVEL' => 'warning',
            'SESSION_DRIVER' => 'file',
            'SESSION_ENCRYPT' => 'true',
            'CACHE_STORE' => 'file',
        ];

        $lines = preg_split('/\r\n|\n|\r/', rtrim((string) file_get_contents($example), "\r\n"));
        $lines = is_array($lines) ? $lines : [];

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*([A-Z_][A-Z0-9_]*)\s*=/', $line, $m) && isset($overrides[$m[1]])) {
                $lines[$i] = $m[1].'='.$overrides[$m[1]];
                unset($overrides[$m[1]]);
            }
        }

        foreach ($overrides as $key => $value) {
            $lines[] = $key.'='.$value;
        }

        $contents = implode("\n", $lines)."\n";
        $tmp = $base.'/.env.'.bin2hex(random_bytes(6)).'.tmp';

        if (@file_put_contents($tmp, $contents, LOCK_EX) !== strlen($contents)) {
            @unlink($tmp);

            return [
                'title' => 'Fișierul de configurare nu poate fi creat',
                'lines' => [
                    'Serverul nu are drept de scriere în directorul aplicației, deci fișierul „.env” nu a putut fi creat automat.',
                    'Varianta 1: în cPanel → File Manager setați temporar permisiunea 755 pe directorul aplicației și reîncărcați pagina.',
                    'Varianta 2: copiați manual „.env.example” ca „.env” în același director, apoi reîncărcați pagina (cheia de criptare se generează în pasul de instalare).',
                ],
            ];
        }

        @chmod($tmp, 0600);

        // A concurrent first request may have created the file meanwhile – keep the winner.
        if (is_file($base.'/.env') || ! @rename($tmp, $base.'/.env')) {
            @unlink($tmp);
        }

        return is_file($base.'/.env') ? null : [
            'title' => 'Fișierul de configurare nu poate fi creat',
            'lines' => ['Fișierul „.env” nu a putut fi creat în directorul aplicației. Verificați permisiunile directorului și reîncărcați pagina.'],
        ];
    }

    /**
     * Self-contained error page (no framework, no assets, no technical details).
     *
     * @param  array{title: string, lines: list<string>}  $problem
     */
    public static function render(array $problem): string
    {
        $e = static function ($value) {
            return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };

        $items = '';

        foreach ($problem['lines'] as $line) {
            $items .= '<p>'.$e($line).'</p>';
        }

        return '<!DOCTYPE html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta name="robots" content="noindex, nofollow"><title>'.$e($problem['title']).'</title>'
            .'<style>body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f3f4f6;color:#111827;line-height:1.55}'
            .'main{max-width:640px;margin:10vh auto;padding:32px;background:#fff;border:1px solid #e5e7eb;border-radius:12px}'
            .'h1{font-size:1.35rem;margin:0 0 16px}p{margin:0 0 12px}small{color:#6b7280}</style></head><body><main>'
            .'<h1>'.$e($problem['title']).'</h1>'.$items
            .'<p><small>Plastic and Glass – verificare înainte de pornire. Detalii în docs/INSTALLATION_CPANEL.md.</small></p>'
            .'</main></body></html>';
    }
}
