<?php

namespace App\Services\Prospecting;

/**
 * A company found by a source connector, before de-duplication. Only company-level data.
 */
class ProspectCandidate
{
    public const FIELDS = ['company_name', 'legal_name', 'cui', 'website', 'industry', 'locality', 'county', 'address', 'general_email', 'phone'];

    /**
     * @param  array<string, ?string>  $data  keys from FIELDS
     */
    public function __construct(
        public array $data,
        public string $sourceKey,
        public ?string $sourceUrl = null,
    ) {
        $clean = [];

        foreach (self::FIELDS as $field) {
            $value = $data[$field] ?? null;
            $value = is_scalar($value) ? trim(strip_tags((string) $value)) : '';
            $clean[$field] = $value === '' ? null : mb_substr($value, 0, in_array($field, ['website', 'address'], true) ? 500 : 255);
        }

        $this->data = $clean;
    }

    public function get(string $field): ?string
    {
        return $this->data[$field] ?? null;
    }
}
