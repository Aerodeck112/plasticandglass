<?php

namespace App\Platform\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * Reads and atomically rewrites a .env file.
 *
 * Values are always serialised defensively: anything that is not a plain token is written inside
 * double quotes with `\`, `"` and `$` escaped; control characters (newlines, NUL …) are rejected,
 * so a value can never start a new line / inject another variable.
 */
final class EnvWriter
{
    public function __construct(private readonly string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return array<string, string>
     */
    public function read(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        return self::parse((string) file_get_contents($this->path));
    }

    /**
     * Minimal parser for the subset this writer produces (KEY=value, KEY="value with \" escapes").
     *
     * @return array<string, string>
     */
    public static function parse(string $contents): array
    {
        $out = [];

        foreach (preg_split('/\r\n|\n|\r/', $contents) ?: [] as $line) {
            if (! preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m)) {
                continue;
            }

            $raw = trim($m[2]);

            if ($raw !== '' && $raw[0] === '"') {
                $value = '';
                $len = strlen($raw);

                for ($i = 1; $i < $len; $i++) {
                    $ch = $raw[$i];

                    if ($ch === '\\' && $i + 1 < $len) {
                        $next = $raw[++$i];
                        $value .= match ($next) {
                            'n' => "\n", 'r' => "\r", 't' => "\t",
                            default => $next,
                        };

                        continue;
                    }

                    if ($ch === '"') {
                        break;
                    }

                    $value .= $ch;
                }
            } elseif ($raw !== '' && $raw[0] === "'") {
                $end = strpos($raw, "'", 1);
                $value = $end === false ? substr($raw, 1) : substr($raw, 1, $end - 1);
            } else {
                $value = trim((string) preg_replace('/\s+#.*$/', '', $raw));
            }

            $out[$m[1]] = $value;
        }

        return $out;
    }

    /**
     * Serialise one value for a .env line.
     */
    public static function escape(string|int|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $value = (string) $value;

        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException('Valoarea conține caractere de control (linie nouă, NUL etc.) și nu poate fi scrisă în .env.');
        }

        if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/@+-]+$/D', $value)) {
            return $value;
        }

        return '"'.strtr($value, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']).'"';
    }

    /**
     * Set/replace keys, keeping every other line (comments, order) intact. Written atomically.
     *
     * @param  array<string, string|int|bool|null>  $values
     */
    public function write(array $values): void
    {
        $lines = is_file($this->path)
            ? (preg_split('/\r\n|\n|\r/', rtrim((string) file_get_contents($this->path), "\r\n")) ?: [])
            : [];

        $pending = [];

        foreach ($values as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[A-Z_][A-Z0-9_]*$/D', $key)) {
                throw new InvalidArgumentException("Nume de variabilă invalid: [{$key}]");
            }

            $pending[$key] = $key.'='.self::escape($value);
        }

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*#?\s*([A-Z_][A-Z0-9_]*)\s*=/', $line, $m) && isset($pending[$m[1]])) {
                $lines[$i] = $pending[$m[1]];
                unset($pending[$m[1]]);
            }
        }

        if ($pending !== []) {
            if ($lines !== [] && trim((string) end($lines)) !== '') {
                $lines[] = '';
            }

            foreach ($pending as $line) {
                $lines[] = $line;
            }
        }

        self::atomicWrite($this->path, implode("\n", $lines)."\n", 0600);
    }

    /**
     * Write to a temporary sibling and rename over the target (atomic on the same filesystem).
     */
    public static function atomicWrite(string $path, string $contents, ?int $mode = null): void
    {
        $dir = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Directorul [{$dir}] nu poate fi creat.");
        }

        $tmp = $dir.'/.'.basename($path).'.'.bin2hex(random_bytes(6)).'.tmp';

        if (@file_put_contents($tmp, $contents, LOCK_EX) !== strlen($contents)) {
            @unlink($tmp);

            throw new RuntimeException("Fișierul [{$path}] nu poate fi scris (verificați permisiunile directorului).");
        }

        if ($mode !== null) {
            @chmod($tmp, $mode);
        }

        if (! @rename($tmp, $path)) {
            @unlink($tmp);

            throw new RuntimeException("Fișierul [{$path}] nu poate fi înlocuit (verificați permisiunile).");
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }
}
