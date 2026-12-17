<?php

namespace App\Services\Prospecting;

use App\Services\Prospecting\Support\CsvReader;

/**
 * CSV import of prospects: column mapping → validation → preview → import. Only company-level columns can be mapped.
 */
class CsvProspectImporter
{
    public function __construct(protected ProspectRecorder $recorder) {}

    /**
     * Guess a mapping from the header names (Romanian / English).
     *
     * @param  array<int, string>  $header
     * @return array<string, ?string> field => column
     */
    public function guessMapping(array $header): array
    {
        $aliases = [
            'company_name' => ['company_name', 'company', 'companie', 'firma', 'denumire', 'nume', 'name', 'nume firma'],
            'legal_name' => ['legal_name', 'denumire legala', 'denumire juridica'],
            'cui' => ['cui', 'cif', 'cod fiscal'],
            'website' => ['website', 'site', 'web', 'url'],
            'industry' => ['industry', 'industrie', 'domeniu', 'activitate', 'domeniu de activitate'],
            'locality' => ['locality', 'localitate', 'oras', 'city'],
            'county' => ['county', 'judet'],
            'address' => ['address', 'adresa'],
            'general_email' => ['general_email', 'email', 'e-mail', 'mail'],
            'phone' => ['phone', 'telefon', 'tel'],
        ];

        $mapping = [];

        foreach ($aliases as $field => $names) {
            $mapping[$field] = null;

            foreach ($header as $column) {
                if (in_array(Support\TextNormalizer::plain(str_replace('_', ' ', $column)), array_map(fn ($n) => str_replace('_', ' ', $n), $names), true)) {
                    $mapping[$field] = $column;

                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * @param  array<string, ?string>  $mapping  field => column name
     * @return array{rows: array<int, array{line: int, data: array<string, ?string>, errors: array<int, string>}>, valid: int, invalid: int, truncated: bool}
     */
    public function preview(string $content, array $mapping): array
    {
        $parsed = CsvReader::parse($content);
        $rows = [];
        $valid = 0;

        foreach ($parsed['rows'] as $index => $row) {
            $data = [];

            foreach (ProspectCandidate::FIELDS as $field) {
                $column = $mapping[$field] ?? null;
                $data[$field] = filled($column) && filled($row[$column] ?? null) ? $row[$column] : null;
            }

            $errors = [];

            if (blank($data['company_name'])) {
                $errors[] = (string) __('growth.import.errors.name_required');
            }

            if (filled($data['general_email']) && ! filter_var($data['general_email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = (string) __('growth.import.errors.bad_email');
            }

            if (filled($data['website']) && ! preg_match('#^(https?://)?[a-z0-9\-]+(\.[a-z0-9\-]+)+#i', $data['website'])) {
                $errors[] = (string) __('growth.import.errors.bad_website');
            }

            $rows[] = ['line' => $index + 2, 'data' => $data, 'errors' => $errors];
            $valid += $errors === [] ? 1 : 0;
        }

        return ['rows' => $rows, 'valid' => $valid, 'invalid' => count($rows) - $valid, 'truncated' => $parsed['truncated']];
    }

    /**
     * @param  array<string, ?string>  $mapping
     * @return array{created: int, duplicates: int, invalid: int, dropped_emails: int}
     */
    public function import(string $content, array $mapping, string $sourceKey = 'csv', ?string $sourceNote = null): array
    {
        $stats = ['created' => 0, 'duplicates' => 0, 'invalid' => 0, 'dropped_emails' => 0];

        foreach ($this->preview($content, $mapping)['rows'] as $row) {
            if ($row['errors'] !== []) {
                $stats['invalid']++;

                continue;
            }

            $result = $this->recorder->record(new ProspectCandidate($row['data'], $sourceKey, $sourceNote));

            $stats['dropped_emails'] += $result['dropped_email'] ? 1 : 0;

            if ($result['prospect']) {
                $stats['created']++;
            } elseif ($result['duplicate']) {
                $stats['duplicates']++;
            } else {
                $stats['invalid']++;
            }
        }

        return $stats;
    }
}
