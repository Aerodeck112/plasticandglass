<?php

namespace App\Services\Prospecting\Support;

/**
 * Small, dependency-free CSV reader (UTF-8, BOM-aware, delimiter auto-detected among , ; tab).
 */
class CsvReader
{
    public const MAX_ROWS = 5000;

    /**
     * @return array{header: array<int, string>, rows: array<int, array<string, string>>, truncated: bool}
     */
    public static function parse(string $content, bool $hasHeader = true): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? '';

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1250');
        }

        $content = trim(str_replace(["\r\n", "\r"], "\n", $content));

        if ($content === '') {
            return ['header' => [], 'rows' => [], 'truncated' => false];
        }

        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = ',';
        $best = 0;

        foreach ([',', ';', "\t"] as $candidate) {
            if (($count = substr_count($firstLine, $candidate)) > $best) {
                $best = $count;
                $delimiter = $candidate;
            }
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $header = [];
        $rows = [];
        $truncated = false;

        while (($line = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($line === [null] || $line === []) {
                continue;
            }

            $line = array_map(fn ($v) => trim((string) $v), $line);

            if ($header === []) {
                $header = $hasHeader
                    ? array_map(fn ($h, $i) => $h !== '' ? $h : 'col_'.($i + 1), $line, array_keys($line))
                    : array_map(fn ($i) => 'col_'.($i + 1), array_keys($line));

                if ($hasHeader) {
                    continue;
                }
            }

            if (count($rows) >= self::MAX_ROWS) {
                $truncated = true;

                break;
            }

            $row = [];

            foreach ($header as $i => $name) {
                $row[$name] = $line[$i] ?? '';
            }

            $rows[] = $row;
        }

        fclose($handle);

        return ['header' => $header, 'rows' => $rows, 'truncated' => $truncated];
    }
}
