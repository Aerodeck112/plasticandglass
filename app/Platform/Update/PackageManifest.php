<?php

namespace App\Platform\Update;

use App\Platform\Security\SafeZip;
use App\Platform\Support\Semver;

/**
 * manifest.json of an update package (see docs/UPDATE_SYSTEM_GUIDE.md).
 *
 * {
 *   "format": 1, "name": "plasticandglass", "type": "update",
 *   "version": "1.0.1", "min_from_version": "1.0.0",
 *   "requires": {"php": "8.3.0", "extensions": ["sodium"]},
 *   "files": {"app/Foo.php": {"sha256": "…", "size": 123}},
 *   "removed": ["app/Old.php"],
 *   "migrations": true,
 *   "changelog": "markdown", "built_at": "ISO-8601"
 * }
 */
final class PackageManifest
{
    public const NAME = 'plasticandglass';

    /**
     * @param  array<string, array{sha256: string, size: int}>  $files
     * @param  list<string>  $removed
     * @param  list<string>  $extensions
     */
    private function __construct(
        public readonly string $version,
        public readonly string $minFromVersion,
        public readonly string $php,
        public readonly array $extensions,
        public readonly array $files,
        public readonly array $removed,
        public readonly bool $migrations,
        public readonly string $changelog,
        public readonly ?string $builtAt,
    ) {}

    public static function parse(string $json): self
    {
        if (strlen($json) > 32 * 1024 * 1024) {
            throw new UpdateException('Manifestul pachetului este prea mare.');
        }

        $data = json_decode($json, true, 16);

        if (! is_array($data)) {
            throw new UpdateException('manifest.json nu este un document JSON valid.');
        }

        if (($data['format'] ?? null) !== 1 || ($data['name'] ?? null) !== self::NAME) {
            throw new UpdateException('Pachetul nu este destinat acestei aplicații (nume/format necunoscut).');
        }

        if (($data['type'] ?? null) !== 'update') {
            throw new UpdateException('Acesta nu este un pachet de actualizare (pachetele de instalare completă nu pot fi aplicate ca actualizare).');
        }

        foreach (['version', 'min_from_version'] as $key) {
            if (! Semver::isValid($data[$key] ?? null)) {
                throw new UpdateException("Manifest invalid: câmpul „{$key}” nu este o versiune semantică.");
            }
        }

        $requires = $data['requires'] ?? [];
        $php = $requires['php'] ?? '8.3.0';
        $extensions = $requires['extensions'] ?? [];

        if (! is_string($php) || ! preg_match('/^\d+\.\d+(\.\d+)?$/D', $php) || ! is_array($extensions)) {
            throw new UpdateException('Manifest invalid: secțiunea „requires”.');
        }

        foreach ($extensions as $extension) {
            if (! is_string($extension) || ! preg_match('/^[A-Za-z0-9_]{1,40}$/D', $extension)) {
                throw new UpdateException('Manifest invalid: nume de extensie PHP.');
            }
        }

        $files = $data['files'] ?? null;
        $removed = $data['removed'] ?? [];

        if (! is_array($files) || ! is_array($removed) || ($files === [] && $removed === [])) {
            throw new UpdateException('Manifest invalid: lista de fișiere lipsește sau este goală.');
        }

        $clean = [];

        foreach ($files as $path => $info) {
            if (! is_string($path) || ! is_array($info) || ! is_string($info['sha256'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $info['sha256']) || ! is_int($info['size'] ?? null) || $info['size'] < 0) {
                throw new UpdateException('Manifest invalid: intrare de fișier incorectă.');
            }

            if (($problem = self::pathProblem($path)) !== null) {
                throw new UpdateException("Cale interzisă în pachet [{$path}]: {$problem}.");
            }

            $clean[$path] = ['sha256' => $info['sha256'], 'size' => $info['size']];
        }

        foreach ($removed as $path) {
            if (! is_string($path) || ($problem = self::pathProblem($path)) !== null) {
                throw new UpdateException('Cale interzisă în lista de fișiere eliminate'.(is_string($path) ? " [{$path}]: {$problem}" : '').'.');
            }

            if (isset($clean[$path])) {
                throw new UpdateException("Fișierul [{$path}] apare și ca adăugat, și ca eliminat.");
            }
        }

        return new self(
            version: $data['version'],
            minFromVersion: $data['min_from_version'],
            php: $php,
            extensions: array_values($extensions),
            files: $clean,
            removed: array_values($removed),
            migrations: (bool) ($data['migrations'] ?? false),
            changelog: is_string($data['changelog'] ?? null) ? mb_substr($data['changelog'], 0, 100000) : '',
            builtAt: is_string($data['built_at'] ?? null) ? $data['built_at'] : null,
        );
    }

    /**
     * Null when an update may write/remove this relative path, otherwise the (Romanian) reason.
     * NEVER allowed: .env, storage/**, bootstrap/cache, user media, backups, installed.lock, dotfiles.
     */
    public static function pathProblem(string $path): ?string
    {
        if (($problem = SafeZip::nameProblem($path)) !== null) {
            return $problem;
        }

        if (str_ends_with($path, '/')) {
            return 'director în loc de fișier';
        }

        $lower = strtolower($path);
        $segments = explode('/', $lower);
        $roots = array_map('strtolower', (array) config('platform.update.allowed_roots', []));
        $rootFiles = array_map('strtolower', (array) config('platform.update.allowed_files', []));

        if (count($segments) === 1) {
            if (! in_array($lower, $rootFiles, true)) {
                return 'fișier din rădăcină nepermis';
            }
        } elseif (! in_array($segments[0], $roots, true)) {
            return 'director în afara listei permise';
        }

        foreach ((array) config('platform.update.forbidden', []) as $forbidden) {
            $forbidden = strtolower(trim((string) $forbidden, '/'));

            if ($lower === $forbidden || str_starts_with($lower, $forbidden.'/')) {
                return 'cale protejată';
            }
        }

        foreach ($segments as $i => $segment) {
            // Dotfiles (.env, .htaccess, .git …) are never shipped; vendor packages may contain some harmless ones.
            if ($segment[0] === '.' && $segments[0] !== 'vendor') {
                return 'fișier/director ascuns';
            }

            if (str_starts_with($segment, '.env') || $segment === '.git' || $segment === '.htaccess' && $segments[0] === 'public') {
                return 'cale protejată';
            }

            if ($segment === 'installed.lock') {
                return 'cale protejată';
            }
        }

        return null;
    }

    /**
     * Compatibility with the running installation. Returns a list of (Romanian) problems.
     *
     * @return list<string>
     */
    public function compatibilityProblems(string $currentVersion): array
    {
        $problems = [];

        if (! Semver::gt($this->version, $currentVersion)) {
            $problems[] = "Versiunea pachetului ({$this->version}) nu este mai nouă decât versiunea instalată ({$currentVersion}).";
        }

        if (Semver::gt($this->minFromVersion, $currentVersion)) {
            $problems[] = "Pachetul poate fi aplicat doar peste versiunea {$this->minFromVersion} sau mai nouă (instalat: {$currentVersion}). Aplicați mai întâi actualizările intermediare.";
        }

        if (version_compare(PHP_VERSION, $this->php, '<')) {
            $problems[] = "Pachetul necesită PHP {$this->php} sau mai nou (server: ".PHP_VERSION.').';
        }

        foreach ($this->extensions as $extension) {
            if (! extension_loaded($extension)) {
                $problems[] = "Pachetul necesită extensia PHP „{$extension}”, care nu este activă.";
            }
        }

        return $problems;
    }
}
