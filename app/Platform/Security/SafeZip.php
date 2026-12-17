<?php

namespace App\Platform\Security;

use ZipArchive;

/**
 * Defensive ZIP reader used by the updater and by backup restore.
 *
 * Every entry is validated BEFORE anything is written:
 *  - no absolute paths, drive letters, backslashes, NUL bytes, "." / ".." segments (Zip Slip);
 *  - no symlinks / devices / other special files (Unix mode in the external attributes);
 *  - no encrypted entries, no duplicate (case-insensitive) names;
 *  - entry count, per-file size, total size and compression-ratio caps (zip bombs);
 *  - optional allow-list of top-level paths and a custom validator.
 * During extraction the declared sizes are enforced again on the real byte stream and each target
 * is checked to resolve inside the destination directory.
 */
final class SafeZip
{
    public const DEFAULTS = [
        'max_entries' => 60000,
        'max_file_bytes' => 512 * 1024 * 1024,
        'max_total_bytes' => 4 * 1024 * 1024 * 1024,
        'max_ratio' => 250,            // uncompressed/compressed, checked for entries above ratio_min_bytes
        'ratio_min_bytes' => 1024 * 1024,
        'allowed_roots' => null,       // list<string>|null – allowed first path segments / exact file names
        'validator' => null,           // callable(string $name): ?string – return an error message to reject
    ];

    /**
     * Validate the archive and return its entries.
     *
     * @param  array<string, mixed>  $options
     * @return list<array{name: string, size: int, compressed: int, dir: bool, index: int}>
     */
    public static function inspect(string $zipPath, array $options = []): array
    {
        $zip = self::open($zipPath);

        try {
            return self::validate($zip, $options + self::DEFAULTS);
        } finally {
            $zip->close();
        }
    }

    /**
     * Validate, then extract everything (or the entries accepted by $filter) into $destination.
     *
     * @param  array<string, mixed>  $options
     * @param  null|callable(string): bool  $filter
     * @return list<string> relative paths of the extracted files
     */
    public static function extract(string $zipPath, string $destination, array $options = [], ?callable $filter = null): array
    {
        $options += self::DEFAULTS;
        $zip = self::open($zipPath);

        try {
            $entries = self::validate($zip, $options);

            if (! is_dir($destination) && ! @mkdir($destination, 0755, true) && ! is_dir($destination)) {
                throw new SafeZipException("Directorul de destinație nu poate fi creat: {$destination}");
            }

            $root = realpath($destination);

            if ($root === false) {
                throw new SafeZipException('Directorul de destinație nu este accesibil.');
            }

            $written = [];
            $total = 0;

            foreach ($entries as $entry) {
                if ($filter !== null && ! $filter($entry['name'])) {
                    continue;
                }

                $target = $root.'/'.$entry['name'];

                if ($entry['dir']) {
                    self::ensureDirectoryInside($root, rtrim($target, '/'));

                    continue;
                }

                self::ensureDirectoryInside($root, dirname($target));

                if (is_link($target)) {
                    throw new SafeZipException("Ținta este o legătură simbolică: {$entry['name']}");
                }

                $in = $zip->getStream($zip->getNameIndex($entry['index']));

                if ($in === false) {
                    throw new SafeZipException("Intrarea nu poate fi citită: {$entry['name']}");
                }

                $tmp = $target.'.'.bin2hex(random_bytes(4)).'.part';
                $out = @fopen($tmp, 'wb');

                if ($out === false) {
                    fclose($in);

                    throw new SafeZipException("Fișierul nu poate fi scris: {$entry['name']}");
                }

                $bytes = 0;

                try {
                    while (! feof($in)) {
                        $chunk = fread($in, 1 << 16);

                        if ($chunk === false) {
                            throw new SafeZipException("Eroare la citirea intrării: {$entry['name']}");
                        }

                        $bytes += strlen($chunk);
                        $total += strlen($chunk);

                        if ($bytes > $entry['size'] || $bytes > $options['max_file_bytes'] || $total > $options['max_total_bytes']) {
                            throw new SafeZipException("Intrarea depășește dimensiunea declarată/permisă: {$entry['name']}");
                        }

                        if (fwrite($out, $chunk) !== strlen($chunk)) {
                            throw new SafeZipException("Scriere incompletă (spațiu pe disc?): {$entry['name']}");
                        }
                    }
                } catch (\Throwable $e) {
                    fclose($in);
                    fclose($out);
                    @unlink($tmp);

                    throw $e;
                }

                fclose($in);
                fclose($out);

                if ($bytes !== $entry['size']) {
                    @unlink($tmp);

                    throw new SafeZipException("Dimensiunea reală diferă de cea declarată: {$entry['name']}");
                }

                if (! @rename($tmp, $target)) {
                    @unlink($tmp);

                    throw new SafeZipException("Fișierul nu poate fi finalizat: {$entry['name']}");
                }

                @chmod($target, 0644);
                $written[] = $entry['name'];
            }

            return $written;
        } finally {
            $zip->close();
        }
    }

    /**
     * Read one (small) entry as a string after validating the whole archive name-wise.
     */
    public static function read(string $zipPath, string $entryName, int $maxBytes = 8 * 1024 * 1024): ?string
    {
        $zip = self::open($zipPath);

        try {
            $stat = $zip->statName($entryName);

            if ($stat === false) {
                return null;
            }

            if ($stat['size'] > $maxBytes) {
                throw new SafeZipException("Intrarea {$entryName} este prea mare.");
            }

            $stream = $zip->getStream($entryName);

            if ($stream === false) {
                return null;
            }

            $data = stream_get_contents($stream, $maxBytes + 1);
            fclose($stream);

            if ($data === false || strlen($data) > $maxBytes) {
                throw new SafeZipException("Intrarea {$entryName} este prea mare.");
            }

            return $data;
        } finally {
            $zip->close();
        }
    }

    /**
     * Returns null when the entry name is safe, otherwise a (Romanian) reason.
     */
    public static function nameProblem(string $name): ?string
    {
        if ($name === '' || strlen($name) > 1024) {
            return 'nume gol sau prea lung';
        }

        if (str_contains($name, "\0") || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return 'caractere de control în nume';
        }

        if (str_contains($name, '\\')) {
            return 'separator backslash';
        }

        if ($name[0] === '/' || preg_match('/^[A-Za-z]:/', $name) || str_starts_with($name, '~')) {
            return 'cale absolută';
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $name)) {
            return 'schemă de flux (wrapper)';
        }

        foreach (explode('/', rtrim($name, '/')) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return 'segment de cale interzis (., .. sau gol)';
            }
        }

        return null;
    }

    private static function open(string $zipPath): ZipArchive
    {
        if (! is_file($zipPath)) {
            throw new SafeZipException('Arhiva nu există.');
        }

        $zip = new ZipArchive;
        $code = $zip->open($zipPath, ZipArchive::RDONLY);

        if ($code !== true) {
            throw new SafeZipException('Fișierul nu este o arhivă ZIP validă (cod '.(is_int($code) ? $code : '?').').');
        }

        return $zip;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<array{name: string, size: int, compressed: int, dir: bool, index: int}>
     */
    private static function validate(ZipArchive $zip, array $options): array
    {
        $count = $zip->numFiles;

        if ($count > $options['max_entries']) {
            throw new SafeZipException("Arhiva are prea multe intrări ({$count}).");
        }

        $entries = [];
        $seen = [];
        $total = 0;

        for ($i = 0; $i < $count; $i++) {
            $stat = $zip->statIndex($i);

            if ($stat === false) {
                throw new SafeZipException("Intrarea #{$i} nu poate fi citită.");
            }

            $name = (string) $stat['name'];

            if (($problem = self::nameProblem($name)) !== null) {
                throw new SafeZipException("Intrare respinsă [{$name}]: {$problem}.");
            }

            $isDir = str_ends_with($name, '/');

            if (($stat['encryption_method'] ?? 0) !== 0) {
                throw new SafeZipException("Intrare criptată respinsă: {$name}");
            }

            $opsys = 0;
            $attr = 0;

            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                $type = ($attr >> 16) & 0170000;

                if ($type !== 0 && $type !== 0100000 && $type !== 0040000) {
                    throw new SafeZipException("Intrare specială respinsă (legătură simbolică / dispozitiv): {$name}");
                }

                if ($type === 0040000 && ! $isDir) {
                    $isDir = true;
                    $name .= '/';
                }
            }

            $key = strtolower(rtrim($name, '/'));

            if (isset($seen[$key])) {
                throw new SafeZipException("Intrare duplicată: {$name}");
            }

            $seen[$key] = true;

            $size = (int) $stat['size'];
            $compressed = (int) $stat['comp_size'];

            if (! $isDir) {
                if ($size > $options['max_file_bytes']) {
                    throw new SafeZipException("Fișier prea mare în arhivă: {$name}");
                }

                if ($size >= $options['ratio_min_bytes'] && $size > max(1, $compressed) * $options['max_ratio']) {
                    throw new SafeZipException("Rată de compresie suspectă (posibilă bombă ZIP): {$name}");
                }

                $total += $size;

                if ($total > $options['max_total_bytes']) {
                    throw new SafeZipException('Dimensiunea totală dezarhivată depășește limita permisă.');
                }
            }

            if (is_array($options['allowed_roots'])) {
                $first = explode('/', $name, 2)[0];

                if (! in_array($first, $options['allowed_roots'], true)) {
                    throw new SafeZipException("Cale în afara listei permise: {$name}");
                }
            }

            if (is_callable($options['validator']) && ($message = ($options['validator'])(rtrim($name, '/'))) !== null) {
                throw new SafeZipException("Intrare respinsă [{$name}]: {$message}");
            }

            $entries[] = ['name' => $name, 'size' => $size, 'compressed' => $compressed, 'dir' => $isDir, 'index' => $i];
        }

        // A file must not also be used as a directory by another entry ("a" and "a/b").
        $files = [];

        foreach ($entries as $entry) {
            if (! $entry['dir']) {
                $files[strtolower($entry['name'])] = true;
            }
        }

        foreach ($entries as $entry) {
            $prefix = dirname(strtolower(rtrim($entry['name'], '/')));

            while ($prefix !== '.' && $prefix !== '') {
                if (isset($files[$prefix])) {
                    throw new SafeZipException("Conflict fișier/director în arhivă: {$entry['name']}");
                }

                $prefix = dirname($prefix);
            }
        }

        return $entries;
    }

    private static function ensureDirectoryInside(string $root, string $dir): void
    {
        if (! is_dir($dir)) {
            // Walk up to the first existing ancestor and make sure it is not a symlink escaping the root.
            $existing = $dir;

            while (! file_exists($existing) && ! is_link($existing)) {
                $existing = dirname($existing);
            }

            $realExisting = realpath($existing);

            if ($realExisting === false || ($realExisting !== $root && ! str_starts_with($realExisting.'/', $root.'/'))) {
                throw new SafeZipException('Calea de extragere iese din directorul de destinație.');
            }

            if (! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                throw new SafeZipException("Directorul nu poate fi creat: {$dir}");
            }
        }

        $real = realpath($dir);

        if ($real === false || ($real !== $root && ! str_starts_with($real.'/', $root.'/'))) {
            throw new SafeZipException('Calea de extragere iese din directorul de destinație.');
        }
    }
}
