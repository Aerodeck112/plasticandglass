<?php

namespace App\Platform\Update;

use App\Platform\Support\Semver;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Builds distributable ZIPs (developer machine only – uses Composer via a child process):
 *
 *  - full():   dist/plasticandglass-v<version>.zip – complete installable package (production vendor
 *              installed into a staging copy, prebuilt public/build, no tests / node_modules / .git /
 *              raw migration data / internal docs) + dist/plasticandglass-v<version>.files.json
 *              (path → sha256 index used later to compute update packages);
 *  - update(): dist/plasticandglass-update-<from>-to-<version>.zip – manifest.json (+ manifest.sig)
 *              + payload/ with only the files that changed since <from>.
 */
class PackageBuilder
{
    /** Top-level entries copied into a package. */
    public const INCLUDE = ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'scripts', 'storage', 'docs',
        'artisan', 'composer.json', 'composer.lock', '.env.example', '.htaccess', 'CHANGELOG.md', 'README.md'];

    /** Relative paths (prefix match) never shipped. */
    public const EXCLUDE = [
        'bootstrap/cache/', 'docs/internal', 'public/storage', 'public/hot', 'database/database.sqlite', 'database/raw', 'public/app-path.php',
        'public/emergency-rollback.token', 'resources/js/node_modules', 'storage/',
    ];

    /** Empty directory skeleton recreated inside the package (storage must exist and be writable). */
    public const SKELETON = [
        'storage/app/public', 'storage/app/private', 'storage/app/backups', 'storage/framework/cache/data', 'storage/framework/sessions',
        'storage/framework/views', 'storage/framework/testing', 'storage/logs', 'bootstrap/cache',
    ];

    /** @var null|callable(string): void */
    protected $logger = null;

    public function __construct(protected string $basePath, protected string $distPath) {}

    public function onLog(callable $logger): static
    {
        $this->logger = $logger;

        return $this;
    }

    protected function log(string $message): void
    {
        if ($this->logger) {
            ($this->logger)($message);
        }
    }

    public function version(): string
    {
        $config = (static fn (string $file) => require $file)($this->basePath.'/config/platform.php');

        return (string) $config['version'];
    }

    /**
     * Stage a clean production copy of the application. Returns the staging directory.
     *
     * @param  array{allow_missing_build?: bool, skip_composer?: bool}  $options
     */
    public function stage(string $stagingDir, array $options = []): string
    {
        if (! is_file($this->basePath.'/public/build/manifest.json') && empty($options['allow_missing_build'])) {
            throw new RuntimeException('public/build/manifest.json lipsește: rulați „npm ci && npm run build” înainte de împachetare (sau folosiți --allow-missing-build doar pentru teste).');
        }

        $this->removeDirectory($stagingDir);
        mkdir($stagingDir, 0755, true);

        foreach (self::INCLUDE as $entry) {
            $source = $this->basePath.'/'.$entry;

            if (is_dir($source)) {
                $this->copyTree($source, $stagingDir.'/'.$entry, $entry);
            } elseif (is_file($source)) {
                copy($source, $stagingDir.'/'.$entry);
            }
        }

        foreach (self::SKELETON as $dir) {
            @mkdir($stagingDir.'/'.$dir, 0755, true);
            file_put_contents($stagingDir.'/'.$dir.'/.gitkeep', '');
        }

        // Protective files that must exist even before the installer runs.
        $deny = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
        file_put_contents($stagingDir.'/storage/.htaccess', $deny);
        file_put_contents($stagingDir.'/bootstrap/cache/.htaccess', $deny);

        if (empty($options['skip_composer'])) {
            $this->log('composer install --no-dev (în copia de lucru, nu în proiect)…');
            $process = new Process(['composer', 'install', '--no-dev', '--no-interaction', '--no-progress', '--prefer-dist', '--optimize-autoloader', '--no-scripts'], $stagingDir, null, null, 900);
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException('composer install --no-dev a eșuat: '.trim($process->getErrorOutput() ?: $process->getOutput()));
            }

            // Source installs (git clones) and CI metadata must never ship: they multiply the package size.
            $pruned = $this->pruneVendor($stagingDir.'/vendor');

            if ($pruned > 0) {
                $this->log("Curățare vendor: {$pruned} directoare VCS/CI eliminate.");
            }

            // Package discovery normally runs as a Composer script; do it explicitly, without dev packages.
            $discover = new Process([PHP_BINARY, 'artisan', 'package:discover', '--ansi'], $stagingDir, ['APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_ENV' => 'production', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array'], null, 300);
            $discover->run();

            // The cache is machine specific (absolute paths are not stored, but keep the package clean).
            foreach (glob($stagingDir.'/bootstrap/cache/*.php') ?: [] as $file) {
                @unlink($file);
            }

            // Filament's published assets (public/js|css|fonts/filament) are ignored by git; make sure they ship.
            foreach (['js/filament', 'css/filament', 'fonts/filament'] as $assets) {
                if (is_dir($this->basePath.'/public/'.$assets) && ! is_dir($stagingDir.'/public/'.$assets)) {
                    $this->copyTree($this->basePath.'/public/'.$assets, $stagingDir.'/public/'.$assets, 'public/'.$assets);
                }
            }
        }

        file_put_contents($stagingDir.'/README-INSTALARE.txt', $this->readme());

        return $stagingDir;
    }

    /**
     * @param  array{allow_missing_build?: bool, skip_composer?: bool}  $options
     * @return array{zip: string, index: string, files: int, bytes: int}
     */
    public function full(array $options = []): array
    {
        $version = $this->version();
        $staging = sys_get_temp_dir().'/pg-package-'.bin2hex(random_bytes(6));

        try {
            $this->stage($staging, $options);

            if (! is_dir($this->distPath)) {
                mkdir($this->distPath, 0755, true);
            }

            $zipPath = $this->distPath.'/plasticandglass-v'.$version.'.zip';
            @unlink($zipPath);

            $index = $this->index($staging);
            $this->log('Arhivare '.count($index).' fișiere…');
            $this->zipDirectory($staging, $zipPath, 'plasticandglass');

            $indexPath = $this->distPath.'/plasticandglass-v'.$version.'.files.json';
            file_put_contents($indexPath, json_encode(['version' => $version, 'files' => $index], JSON_UNESCAPED_SLASHES));

            return ['zip' => $zipPath, 'index' => $indexPath, 'files' => count($index), 'bytes' => (int) filesize($zipPath)];
        } finally {
            $this->removeDirectory($staging);
        }
    }

    /**
     * @param  array{allow_missing_build?: bool, skip_composer?: bool, sign_key?: ?string, min_from?: ?string, from_index?: ?string}  $options
     * @return array{zip: string, signed: bool, files: int, removed: int, complete: bool}
     */
    public function update(string $from, array $options = []): array
    {
        if (! Semver::isValid($from)) {
            throw new RuntimeException("Versiunea --from nu este validă: {$from}");
        }

        $version = $this->version();

        if (! Semver::gt($version, $from)) {
            throw new RuntimeException("Versiunea curentă ({$version}) trebuie să fie mai nouă decât --from ({$from}). Măriți „version” în config/platform.php.");
        }

        $staging = sys_get_temp_dir().'/pg-package-'.bin2hex(random_bytes(6));

        try {
            $this->stage($staging, $options);
            $current = $this->index($staging);

            $indexFile = $options['from_index'] ?? $this->distPath.'/plasticandglass-v'.$from.'.files.json';
            $previous = is_file($indexFile) ? (json_decode((string) file_get_contents($indexFile), true)['files'] ?? null) : null;
            $complete = ! is_array($previous);

            if ($complete) {
                $this->log("Indexul versiunii {$from} ({$indexFile}) nu există: pachetul va conține TOATE fișierele și nicio ștergere.");
                $previous = [];
            }

            $files = [];
            $removed = [];

            foreach ($current as $path => $hash) {
                if (PackageManifest::pathProblem($path) !== null || $path === 'README-INSTALARE.txt') {
                    continue; // storage skeleton, .env.example, root .htaccess … are never part of an update
                }

                if (($previous[$path] ?? null) !== $hash) {
                    $files[$path] = ['sha256' => $hash, 'size' => (int) filesize($staging.'/'.$path)];
                }
            }

            // Without a staged production vendor (--skip-composer) nothing can be said about vendor/:
            // never list its files as removed, or the update would delete the installed dependencies.
            $vendorStaged = is_file($staging.'/vendor/autoload.php');

            foreach ($previous as $path => $hash) {
                if (! $vendorStaged && str_starts_with($path, 'vendor/')) {
                    continue;
                }

                if (! isset($current[$path]) && PackageManifest::pathProblem($path) === null) {
                    $removed[] = $path;
                }
            }

            if ($files === [] && $removed === []) {
                throw new RuntimeException('Nu există nicio diferență față de versiunea '.$from.'.');
            }

            ksort($files);
            sort($removed);

            $manifest = json_encode([
                'format' => 1,
                'name' => PackageManifest::NAME,
                'type' => 'update',
                'version' => $version,
                'min_from_version' => $options['min_from'] ?? $from,
                'requires' => ['php' => '8.3.0', 'extensions' => ['sodium', 'zip', 'pdo']],
                'files' => $files,
                'removed' => $removed,
                'migrations' => (bool) array_filter(array_keys($files), fn (string $p): bool => str_starts_with($p, 'database/migrations/')),
                'changelog' => $this->changelogFor($version),
                'built_at' => gmdate('c'),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            if (! is_dir($this->distPath)) {
                mkdir($this->distPath, 0755, true);
            }

            $zipPath = $this->distPath.'/plasticandglass-update-'.$from.'-to-'.$version.'.zip';
            @unlink($zipPath);

            $zip = new ZipArchive;
            $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('manifest.json', $manifest);

            $signed = false;

            if (! empty($options['sign_key'])) {
                $zip->addFromString('manifest.sig', self::sign($manifest, (string) $options['sign_key']));
                $signed = true;
            }

            foreach (array_keys($files) as $path) {
                $zip->addFile($staging.'/'.$path, 'payload/'.$path);
            }

            if (! $zip->close()) {
                throw new RuntimeException('Arhiva de actualizare nu a putut fi scrisă.');
            }

            return ['zip' => $zipPath, 'signed' => $signed, 'files' => count($files), 'removed' => count($removed), 'complete' => $complete];
        } finally {
            $this->removeDirectory($staging);
        }
    }

    /**
     * Detached Ed25519 signature (base64) of the manifest bytes. $key = base64 secret key or a path to a file containing it.
     */
    public static function sign(string $manifestJson, string $key): string
    {
        if (is_file($key)) {
            $key = trim((string) file_get_contents($key));
        }

        $secret = base64_decode(trim($key), true);

        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('Cheia privată de semnare este invalidă (se așteaptă cheia secretă Ed25519 în base64, 64 de octeți).');
        }

        return base64_encode(sodium_crypto_sign_detached($manifestJson, $secret))."\n";
    }

    /**
     * @return array<string, string> relative path => sha256 (sorted)
     */
    public function index(string $dir): array
    {
        $index = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isFile() && ! $file->isLink()) {
                $index[ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/')] = (string) hash_file('sha256', $file->getPathname());
            }
        }

        ksort($index);

        return $index;
    }

    public function changelogFor(string $version): string
    {
        $file = $this->basePath.'/CHANGELOG.md';

        if (! is_file($file)) {
            return '';
        }

        $content = (string) file_get_contents($file);

        if (preg_match('/^##\s*\[?v?'.preg_quote($version, '/').'\]?.*?$(.*?)(?=^##\s|\z)/ms', $content, $m)) {
            return trim('## '.$version."\n".trim($m[1]));
        }

        return '';
    }

    /**
     * Remove version-control and CI directories from an installed vendor tree. Returns the number removed.
     */
    public function pruneVendor(string $vendorDir): int
    {
        if (! is_dir($vendorDir)) {
            return 0;
        }

        $targets = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($vendorDir, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $item) use (&$targets): bool {
                    if (! $item->isDir() || $item->isLink()) {
                        return false;
                    }

                    if (in_array($item->getFilename(), ['.git', '.github', '.svn', '.hg'], true)) {
                        $targets[] = $item->getPathname();

                        return false; // do not descend
                    }

                    return true;
                },
            ),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $unused) {
            // walking only; matches are collected by the filter
        }

        foreach ($targets as $dir) {
            $this->removeTree($dir);
        }

        return count($targets);
    }

    protected function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir.'/'.$entry;
            is_dir($path) && ! is_link($path) ? $this->removeTree($path) : @unlink($path);
        }

        @rmdir($dir);
    }

    protected function copyTree(string $source, string $destination, string $relative): void
    {
        foreach (self::EXCLUDE as $exclude) {
            if ($relative === rtrim($exclude, '/') || str_starts_with($relative.'/', rtrim($exclude, '/').'/')) {
                return;
            }
        }

        if (is_link($source)) {
            return;
        }

        @mkdir($destination, 0755, true);

        foreach (scandir($source) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || in_array($entry, ['.git', 'node_modules', '.DS_Store', '.phpunit.result.cache'], true)) {
                continue;
            }

            $from = $source.'/'.$entry;
            $rel = $relative.'/'.$entry;

            if (is_link($from)) {
                continue;
            }

            if (is_dir($from)) {
                $this->copyTree($from, $destination.'/'.$entry, $rel);

                continue;
            }

            foreach (self::EXCLUDE as $exclude) {
                if ($rel === $exclude || str_starts_with($rel, rtrim($exclude, '/').'/')) {
                    continue 2;
                }
            }

            if (str_ends_with($entry, '.log') || str_ends_with($entry, '.sqlite')) {
                continue;
            }

            copy($from, $destination.'/'.$entry);
        }
    }

    protected function zipDirectory(string $dir, string $zipPath, string $prefix): void
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Arhiva nu poate fi creată: '.$zipPath);
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            $relative = $prefix.'/'.ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/');

            if ($file->isLink()) {
                continue;
            }

            $file->isDir() ? $zip->addEmptyDir($relative) : $zip->addFile($file->getPathname(), $relative);
        }

        if (! $zip->close()) {
            throw new RuntimeException('Arhiva nu a putut fi scrisă.');
        }
    }

    public function removeDirectory(string $dir): void
    {
        if (! is_dir($dir) || is_link($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }

    protected function readme(): string
    {
        $version = $this->version();

        return <<<TXT
        PLASTIC AND GLASS – pachet de instalare, versiunea {$version}
        ================================================================

        Cerințe: găzduire cPanel (Apache sau LiteSpeed), PHP 8.3 sau mai nou, MySQL 5.7+ / MariaDB 10.4+.
        Nu sunt necesare SSH, Node.js sau Composer pe server.

        INSTALARE PE SCURT (ghidul complet, pas cu pas: docs/INSTALLATION_CPANEL.md)

        1. În cPanel → File Manager încărcați acest fișier ZIP în directorul de bază al contului
           (de ex. /home/CONT/) și extrageți-l. Rezultă directorul „plasticandglass”.

        2. Alegeți UNA dintre variante:

           A (recomandat) – cPanel → Domains → schimbați „Document Root” al domeniului la
              plasticandglass/public

           B – dacă rădăcina web nu poate fi schimbată (public_html fix):
              redenumiți directorul în „plasticandglass-app” (în afara public_html), apoi copiați
              CONȚINUTUL directorului plasticandglass-app/public/ în public_html/.
              (index.php găsește singur aplicația în ../plasticandglass-app; pentru alt nume
              editați public_html/app-path.php – vedeți scripts/README.md.)

           C (ultima soluție) – întregul proiect în public_html: funcționează datorită fișierului
              .htaccess din rădăcină, dar este varianta cea mai puțin sigură.

        3. În cPanel → MySQL Databases creați o bază de date și un utilizator cu ALL PRIVILEGES.

        4. Deschideți https://domeniul-dvs.ro/install și urmați pașii. Codul de instalare cerut la
           început se află în fișierul storage/app/install-token.txt (File Manager → View).

        5. Adăugați sarcina cron afișată la pasul 7 al instalării (cPanel → Cron Jobs).

        După instalare, /install se blochează automat.
        TXT;
    }
}
