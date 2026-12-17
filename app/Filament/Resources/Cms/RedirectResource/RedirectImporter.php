<?php

namespace App\Filament\Resources\Cms\RedirectResource;

use App\Models\Redirect;

/**
 * CSV import of redirects.
 *
 * Accepted headers (comma or semicolon separated, UTF-8, optional BOM):
 *  - generic: `from_path,to_url[,status_code]` (aliases: from/old_path, to/new_path/proposed_new_path, status/redirect_type)
 *  - audit map `migration/legacy-site/URL_REDIRECT_MAP.csv`: `old_path,proposed_new_path,redirect_type` (extra columns ignored).
 * Rows whose type is not 301/302 (e.g. "none (aceeași cale)") or whose source equals the target are skipped.
 * Valid rows are upserted by `from_path` (hit counters are kept); invalid rows are reported and never stored.
 */
class RedirectImporter
{
    public const FROM_COLUMNS = ['from_path', 'from', 'old_path', 'source'];

    public const TO_COLUMNS = ['to_url', 'to', 'new_path', 'proposed_new_path', 'target'];

    public const STATUS_COLUMNS = ['status_code', 'status', 'redirect_type', 'type'];

    public const MAX_ROWS = 5000;

    /**
     * The redirect map prepared at the legacy-site audit: the working copy under migration/ when it is there,
     * otherwise the copy shipped with the application content (resources/content/redirects.csv).
     */
    public static function auditMapPath(): string
    {
        $audit = base_path('migration/legacy-site/URL_REDIRECT_MAP.csv');

        return is_file($audit) ? $audit : resource_path('content/redirects.csv');
    }

    /**
     * @return array{created: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public function importFile(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [__('cms.redirects.errors.file_unreadable')]];
        }

        return $this->importString((string) file_get_contents($path));
    }

    /**
     * @return array{created: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public function importString(string $csv): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';

        if (! mb_check_encoding($csv, 'UTF-8')) {
            $result['errors'][] = __('cms.redirects.errors.encoding');

            return $result;
        }

        $rows = $this->parse($csv);
        $header = array_map(fn ($cell): string => strtolower(trim((string) $cell)), array_shift($rows) ?? []);

        $fromIndex = $this->column($header, self::FROM_COLUMNS);
        $toIndex = $this->column($header, self::TO_COLUMNS);
        $statusIndex = $this->column($header, self::STATUS_COLUMNS);

        if ($fromIndex === null || $toIndex === null) {
            $result['errors'][] = __('cms.redirects.errors.header');

            return $result;
        }

        if (count($rows) > self::MAX_ROWS) {
            $result['errors'][] = __('cms.redirects.errors.too_many', ['max' => self::MAX_ROWS]);

            return $result;
        }

        // First pass: syntactic validation and the in-file map used for loop detection.
        $candidates = [];
        $pending = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $from = trim((string) ($row[$fromIndex] ?? ''));
            $to = trim((string) ($row[$toIndex] ?? ''));
            $status = $statusIndex === null ? '301' : trim((string) ($row[$statusIndex] ?? ''));

            if ($from === '' && $to === '') {
                continue;
            }

            if ($statusIndex !== null && ! in_array($status, ['301', '302'], true)) {
                $result['skipped']++; // "none", "410", empty … – not a redirect

                continue;
            }

            $error = RedirectRules::validateFrom($from) ?? RedirectRules::validateTo($to);

            if ($error !== null) {
                // The home page mapped onto itself is the usual first line of an audit map – skip it silently.
                if (Redirect::normalizePath($from ?: '/') === '/' && RedirectRules::localPath($to ?: '/') === '/') {
                    $result['skipped']++;

                    continue;
                }

                $result['errors'][] = __('cms.redirects.errors.line', ['line' => $line, 'message' => $error]);

                continue;
            }

            $normalized = Redirect::normalizePath($from);

            if (RedirectRules::localPath($to) === $normalized) {
                $result['skipped']++; // same path (only a trailing slash / case difference handled elsewhere)

                continue;
            }

            if (isset($pending[$normalized])) {
                $result['errors'][] = __('cms.redirects.errors.line', ['line' => $line, 'message' => __('cms.redirects.errors.duplicate')]);

                continue;
            }

            $pending[$normalized] = $to;
            $candidates[] = ['line' => $line, 'from' => $normalized, 'to' => $to, 'status' => (int) $status];
        }

        // Second pass: loops (against the database and the other rows of the file), then upsert.
        foreach ($candidates as $candidate) {
            $existing = Redirect::query()->where('from_path', $candidate['from'])->first();

            if (RedirectRules::createsLoop($candidate['from'], $candidate['to'], $existing?->getKey(), $pending)) {
                $result['errors'][] = __('cms.redirects.errors.line', ['line' => $candidate['line'], 'message' => __('cms.redirects.errors.loop')]);
                unset($pending[$candidate['from']]);

                continue;
            }

            if ($existing) {
                $existing->update(['to_url' => $candidate['to'], 'status_code' => $candidate['status'], 'is_active' => true]);
                $result['updated']++;
            } else {
                Redirect::query()->create([
                    'from_path' => $candidate['from'],
                    'to_url' => $candidate['to'],
                    'status_code' => $candidate['status'],
                    'is_active' => true,
                ]);
                $result['created']++;
            }
        }

        return $result;
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    protected function parse(string $csv): array
    {
        $firstLine = strtok($csv, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            if ($row !== [null]) {
                $rows[] = $row;
            }
        }

        fclose($stream);

        return $rows;
    }

    /**
     * @param  array<int, string>  $header
     * @param  array<int, string>  $names
     */
    protected function column(array $header, array $names): ?int
    {
        foreach ($names as $name) {
            $index = array_search($name, $header, true);

            if ($index !== false) {
                return (int) $index;
            }
        }

        return null;
    }
}
