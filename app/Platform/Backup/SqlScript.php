<?php

namespace App\Platform\Backup;

use Generator;
use RuntimeException;

/**
 * Reader/writer conventions for the dump files produced by DatabaseDumper.
 *
 * The file is plain SQL (importable with phpMyAdmin / the mysql client for MySQL dumps). Every
 * statement is followed by a marker comment line so it can be replayed statement by statement
 * without a SQL parser. Dependency-free on purpose: public/emergency-rollback.php loads this
 * class directly, without Composer or Laravel.
 */
final class SqlScript
{
    public const END = '-- ----PG-STATEMENT-END----';

    /**
     * @param  resource  $handle
     */
    public static function writeStatement($handle, string $sql): void
    {
        $data = rtrim($sql, "; \n").";\n".self::END."\n";

        if (fwrite($handle, $data) !== strlen($data)) {
            throw new RuntimeException('Scriere incompletă în fișierul de export (spațiu pe disc?).');
        }
    }

    /**
     * @return array<string, string> header metadata ("-- key: value" lines at the top of the file)
     */
    public static function header(string $path): array
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Fișierul de export nu poate fi deschis.');
        }

        $meta = [];

        while (($line = fgets($handle)) !== false) {
            if (! preg_match('/^-- ([a-z_]+): (.*)$/', rtrim($line, "\r\n"), $m)) {
                break;
            }

            $meta[$m[1]] = $m[2];
        }

        fclose($handle);

        return $meta;
    }

    /**
     * @return Generator<int, string>
     */
    public static function statements(string $path): Generator
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Fișierul de export nu poate fi deschis.');
        }

        try {
            $buffer = '';

            while (($line = fgets($handle)) !== false) {
                if (rtrim($line, "\r\n") === self::END) {
                    $statement = trim($buffer);
                    $buffer = '';

                    if ($statement !== '') {
                        yield rtrim($statement, ';');
                    }

                    continue;
                }

                if ($buffer === '' && (str_starts_with($line, '-- ') || trim($line) === '')) {
                    continue; // comments between statements
                }

                $buffer .= $line;
            }

            if (trim($buffer) !== '') {
                throw new RuntimeException('Fișierul de export este trunchiat (ultima instrucțiune este incompletă).');
            }
        } finally {
            fclose($handle);
        }
    }
}
