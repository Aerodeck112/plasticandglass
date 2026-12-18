<?php

namespace App\Platform\Install;

/**
 * Server requirement checks for the installer (step 1), `platform:doctor` and the "Stare sistem" page.
 *
 * Each check: ['key', 'label', 'status' => ok|warn|fail, 'value', 'hint'].
 */
class RequirementsChecker
{
    /**
     * @return list<array{key: string, label: string, status: string, value: string, hint: ?string}>
     */
    public function all(): array
    {
        return [...$this->php(), ...$this->extensions(), ...$this->functions(), ...$this->limits(), ...$this->writable(), ...$this->documentRoot()];
    }

    /**
     * @param  list<array{status: string}>  $checks
     */
    public function passes(array $checks): bool
    {
        foreach ($checks as $check) {
            if ($check['status'] === 'fail') {
                return false;
            }
        }

        return true;
    }

    /** @return list<array<string, mixed>> */
    public function php(): array
    {
        $min = (string) config('platform.requirements.php', '8.3.0');

        return [$this->check(
            'php', 'Versiune PHP (minimum '.$min.')',
            version_compare(PHP_VERSION, $min, '>=') ? 'ok' : 'fail',
            PHP_VERSION.' ('.PHP_SAPI.')',
            'Din cPanel → „Select PHP Version” / „MultiPHP Manager” alegeți PHP 8.3 sau mai nou pentru acest domeniu.',
        )];
    }

    /** @return list<array<string, mixed>> */
    public function extensions(): array
    {
        $out = [];

        foreach ((array) config('platform.requirements.extensions', []) as $ext) {
            $loaded = extension_loaded($ext);
            $out[] = $this->check('ext.'.$ext, 'Extensie PHP: '.$ext, $loaded ? 'ok' : 'fail', $loaded ? 'activă' : 'lipsă',
                'Activați extensia din cPanel → „Select PHP Version” → „Extensions”.');
        }

        foreach ((array) config('platform.requirements.optional_extensions', []) as $ext) {
            // The OPcache extension registers itself as "Zend OPcache".
            $loaded = extension_loaded($ext) || ($ext === 'opcache' && extension_loaded('Zend OPcache'));
            $out[] = $this->check('ext.'.$ext, 'Extensie PHP opțională: '.$ext, $loaded ? 'ok' : 'warn', $loaded ? 'activă' : 'lipsă',
                match ($ext) {
                    'ftp' => 'Necesară doar pentru copiile de siguranță trimise pe un server FTP extern.',
                    'opcache' => 'Recomandată pentru performanță.',
                    default => 'Recomandată, dar aplicația funcționează și fără ea.',
                });
        }

        if (extension_loaded('gd')) {
            $gd = gd_info();
            $out[] = $this->check('gd.webp', 'GD: suport WebP', ! empty($gd['WebP Support']) ? 'ok' : 'warn', ! empty($gd['WebP Support']) ? 'da' : 'nu',
                'Fără WebP imaginile sunt servite doar în formatul original.');
            $out[] = $this->check('gd.avif', 'GD: suport AVIF (opțional)', ! empty($gd['AVIF Support']) ? 'ok' : 'warn', ! empty($gd['AVIF Support']) ? 'da' : 'nu',
                'Opțional. Aplicația folosește WebP când AVIF nu este disponibil.');
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function functions(): array
    {
        $out = [];

        foreach ((array) config('platform.requirements.functions', []) as $function => $required) {
            $available = self::functionAvailable($function);
            $out[] = $this->check('fn.'.$function, 'Funcție PHP: '.$function.'()', $available ? 'ok' : ($required ? 'fail' : 'warn'),
                $available ? 'disponibilă' : 'dezactivată',
                match ($function) {
                    'symlink' => 'Fără symlink() fișierele media sunt servite printr-o rută PHP (mai lent, dar funcțional).',
                    'proc_open' => 'Fără proc_open() folosiți comanda cron „platform:cron” sau cron-ul web (vedeți pasul 7).',
                    'set_time_limit' => 'Operațiile lungi (backup, actualizare) rulează oricum în pași scurți.',
                    default => 'Cereți furnizorului de găzduire activarea funcției.',
                });
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function limits(): array
    {
        $memory = self::bytes((string) ini_get('memory_limit'));
        $upload = min(self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size')) ?: PHP_INT_MAX);
        $time = (int) ini_get('max_execution_time');

        $minMemory = (int) config('platform.requirements.memory_limit_mb', 128);
        $minUpload = (int) config('platform.requirements.upload_max_filesize_mb', 8);
        $minTime = (int) config('platform.requirements.max_execution_time', 30);

        return [
            $this->check('memory_limit', "memory_limit (minimum {$minMemory}M)", $memory === -1 || $memory >= $minMemory * 1048576 ? 'ok' : 'fail',
                (string) ini_get('memory_limit'), 'cPanel → „Select PHP Version” → „Options” → memory_limit.'),
            $this->check('upload_max_filesize', "upload_max_filesize / post_max_size (recomandat ≥ {$minUpload}M)", $upload >= $minUpload * 1048576 ? 'ok' : 'warn',
                ini_get('upload_max_filesize').' / '.ini_get('post_max_size'), 'Limitează dimensiunea fotografiilor și a pachetelor de actualizare încărcate.'),
            $this->check('max_execution_time', "max_execution_time (recomandat ≥ {$minTime}s)", $time === 0 || $time >= $minTime ? 'ok' : 'warn',
                $time === 0 ? 'nelimitat' : $time.'s', 'Operațiile lungi sunt împărțite în pași, dar o valoare ≥ 30s este recomandată.'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function writable(): array
    {
        $out = [];
        $paths = ['storage', 'storage/app', 'storage/framework', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'];

        foreach ($paths as $relative) {
            $path = base_path($relative);

            if (! is_dir($path)) {
                @mkdir($path, 0755, true);
            }

            $ok = is_dir($path) && is_writable($path);
            $out[] = $this->check('writable.'.$relative, 'Director cu drept de scriere: '.$relative, $ok ? 'ok' : 'fail', $ok ? 'da' : 'nu',
                'În cPanel → File Manager, click dreapta pe director → „Change Permissions” → 755 (sau 775).');
        }

        $envDir = dirname(app(InstallState::class)->envPath());
        $envOk = is_writable($envDir) && (! is_file($envDir.'/.env') || is_writable($envDir.'/.env'));
        $out[] = $this->check('writable.env', 'Fișierul .env poate fi scris', $envOk ? 'ok' : 'fail', $envOk ? 'da' : 'nu',
            'Directorul aplicației trebuie să permită scrierea fișierului .env (permisiuni 755 pe director, 644/600 pe fișier).');

        return $out;
    }

    /**
     * Static analysis of the document root layout (no HTTP request).
     *
     * @return list<array<string, mixed>>
     */
    public function documentRoot(): array
    {
        $layout = self::layout();

        return [match ($layout['type']) {
            'A' => $this->check('docroot', 'Rădăcina web (document root)', 'ok', 'Varianta A: document root = directorul public/', null),
            'B' => $this->check('docroot', 'Rădăcina web (document root)', 'ok', 'Varianta B: aplicația este în afara rădăcinii web ('.$layout['base'].')', null),
            'C' => $this->check('docroot', 'Rădăcina web (document root)', 'warn', 'Varianta C: întregul proiect se află în rădăcina web',
                'Fișierele .env, storage/ și vendor/ sunt protejate DOAR de fișierul .htaccess din rădăcină (Apache/LiteSpeed). Recomandat: setați document root pe directorul public/ (varianta A) sau mutați aplicația în afara public_html (varianta B).'),
            'nested' => $this->check('docroot', 'Rădăcina web (document root)', 'fail', 'Proiectul este într-un subdirector al rădăcinii web: /'.$layout['relative'],
                'Adresa /'.$layout['relative'].'/.env ar putea fi accesibilă public. Mutați aplicația în afara public_html sau setați document root pe public/.'),
            default => $this->check('docroot', 'Rădăcina web (document root)', 'warn', 'Nu a putut fi determinată',
                'Verificați manual că adresele /.env și /storage/logs/laravel.log NU sunt accesibile din browser.'),
        }];
    }

    /**
     * @return array{type: string, base: string, public: string, docroot: ?string, relative: ?string}
     */
    public static function layout(): array
    {
        $base = realpath(base_path()) ?: base_path();
        $public = realpath(public_path()) ?: public_path();
        $docroot = isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' ? (realpath((string) $_SERVER['DOCUMENT_ROOT']) ?: null) : null;

        $result = ['type' => 'unknown', 'base' => $base, 'public' => $public, 'docroot' => $docroot, 'relative' => null];

        if ($docroot === null) {
            return $result;
        }

        if ($docroot === $base) {
            $result['type'] = 'C';
        } elseif (str_starts_with($base.'/', $docroot.'/')) {
            $result['type'] = 'nested';
            $result['relative'] = ltrim(substr($base, strlen($docroot)), '/');
        } elseif ($docroot === $public || str_starts_with($public.'/', $docroot.'/')) {
            $result['type'] = $public === $base.DIRECTORY_SEPARATOR.'public' ? 'A' : 'B';
        }

        return $result;
    }

    public static function functionAvailable(string $function): bool
    {
        if (! function_exists($function)) {
            return false;
        }

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array($function, $disabled, true);
    }

    public static function bytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return $value === '-1' ? -1 : 0;
        }

        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $number * 1073741824,
            'm' => $number * 1048576,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * @return array{key: string, label: string, status: string, value: string, hint: ?string}
     */
    protected function check(string $key, string $label, string $status, string $value, ?string $hint): array
    {
        return ['key' => $key, 'label' => $label, 'status' => $status, 'value' => $value, 'hint' => $status === 'ok' ? null : $hint];
    }
}
