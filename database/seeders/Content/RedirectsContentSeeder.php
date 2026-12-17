<?php

namespace Database\Seeders\Content;

use App\Models\Redirect;
use Illuminate\Database\Seeder;

/**
 * Imports the concrete rows of migration/legacy-site/URL_REDIRECT_MAP.csv into `redirects` (301) and marks the
 * retired URLs as gone (410). Pattern rows ({N}, *, query strings) are handled in code by LegacyRedirector.
 * A copy of the map ships in resources/content so the installed package does not depend on the migration folder.
 */
class RedirectsContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::rows() as $row) {
            Redirect::query()->firstOrCreate(['from_path' => $row['from']], [
                'to_url' => $row['to'],
                'status_code' => $row['status'],
                'is_active' => true,
            ]);
        }
    }

    /**
     * @return list<array{from: string, to: string, status: int}>
     */
    public static function rows(): array
    {
        $file = collect([ContentSource::path('redirects.csv'), base_path('migration/legacy-site/URL_REDIRECT_MAP.csv')])
            ->first(static fn (string $path): bool => is_file($path));

        if ($file === null) {
            return [];
        }

        $handle = fopen($file, 'rb');
        $header = fgetcsv($handle, null, ',', '"', '');
        $rows = [];

        while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if (count($line) !== count($header)) {
                continue;
            }

            $data = array_combine($header, $line);
            $from = trim((string) $data['old_path']);

            // Concrete paths only: no placeholders, wildcards, query strings or free text.
            if (! preg_match('#^/[A-Za-z0-9/_.\-]+$#', $from)) {
                continue;
            }

            $from = Redirect::normalizePath($from);
            $type = trim((string) $data['redirect_type']);
            $target = trim((string) $data['proposed_new_path']);

            if (str_starts_with($type, '301') && preg_match('#^/[a-z0-9/_.\-]*$#', $target)) {
                $target = Redirect::normalizePath($target);

                if ($target !== $from) {
                    $rows[$from] = ['from' => $from, 'to' => $target, 'status' => 301];
                }
            } elseif ($type === '410') {
                $rows[$from] = ['from' => $from, 'to' => '', 'status' => 410];
            }
        }

        fclose($handle);

        return array_values($rows);
    }
}
