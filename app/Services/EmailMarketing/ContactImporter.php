<?php

namespace App\Services\EmailMarketing;

use App\Enums\ConsentBasis;
use App\Enums\EmailContactStatus;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailSuppression;
use App\Services\Prospecting\Extraction\EmailClassifier;
use App\Services\Prospecting\Support\CsvReader;
use App\Services\Prospecting\Support\TextNormalizer;
use InvalidArgumentException;

/**
 * CSV import of e-mail contacts. The legal basis and its source are mandatory for the whole file – an import
 * without a documented basis is refused. Existing contacts are never re-subscribed and suppressed addresses are
 * never imported.
 */
class ContactImporter
{
    public function __construct(protected EmailClassifier $classifier) {}

    /**
     * @return array{created: int, attached: int, suppressed: int, invalid: int, not_generic: int, kept_status: int}
     */
    public function import(string $content, ConsentBasis $basis, string $consentSource, ?EmailList $list = null, array $tags = []): array
    {
        if ($basis === ConsentBasis::None) {
            throw new InvalidArgumentException((string) __('growth.contacts.import.basis_required'));
        }

        if (trim($consentSource) === '') {
            throw new InvalidArgumentException((string) __('growth.contacts.import.source_required'));
        }

        $stats = ['created' => 0, 'attached' => 0, 'suppressed' => 0, 'invalid' => 0, 'not_generic' => 0, 'kept_status' => 0];
        $parsed = CsvReader::parse($content);
        $columns = $this->columns($parsed['header']);

        if ($columns['email'] === null) {
            // No recognisable header: treat the file as a plain list of addresses.
            $parsed = CsvReader::parse($content, hasHeader: false);
            $columns = ['email' => 'col_1', 'name' => null, 'company' => null, 'locality' => null];
        }

        foreach ($parsed['rows'] as $row) {
            $email = mb_strtolower(trim((string) ($row[$columns['email']] ?? '')));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $stats['invalid']++;

                continue;
            }

            if (EmailSuppression::isSuppressed($email)) {
                $stats['suppressed']++;

                continue;
            }

            if ($basis === ConsentBasis::B2bLegitimateInterest && ! $this->classifier->isGeneric($email)) {
                $stats['not_generic']++;

                continue;
            }

            $contact = EmailContact::query()->where('email', $email)->first();

            if ($contact === null) {
                $contact = EmailContact::query()->create([
                    'email' => $email,
                    'name' => $this->value($row, $columns['name']),
                    'company' => $this->value($row, $columns['company']),
                    'locality' => $this->value($row, $columns['locality']),
                    'status' => EmailContactStatus::Subscribed,
                    'consent_basis' => $basis,
                    'consent_at' => now(),
                    'consent_source' => mb_substr(trim($consentSource), 0, 255),
                    'tags' => array_values(array_filter($tags)) ?: null,
                ]);
                $stats['created']++;
            } else {
                $stats['kept_status']++;
            }

            if ($list !== null) {
                $stats['attached'] += count($contact->lists()->syncWithoutDetaching([$list->id])['attached']);
            }
        }

        audit('email_contacts.imported', $list, $stats + ['basis' => $basis->value, 'source' => $consentSource]);

        return $stats;
    }

    /**
     * @param  array<int, string>  $header
     * @return array{email: ?string, name: ?string, company: ?string, locality: ?string}
     */
    protected function columns(array $header): array
    {
        $aliases = [
            'email' => ['email', 'e-mail', 'mail', 'adresa email', 'adresa de email'],
            'name' => ['name', 'nume', 'nume complet', 'contact'],
            'company' => ['company', 'companie', 'firma'],
            'locality' => ['locality', 'localitate', 'oras', 'city'],
        ];

        $columns = ['email' => null, 'name' => null, 'company' => null, 'locality' => null];

        foreach ($aliases as $field => $names) {
            foreach ($header as $column) {
                if (in_array(str_replace('_', ' ', TextNormalizer::plain($column)), $names, true)) {
                    $columns[$field] = $column;

                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * @param  array<string, string>  $row
     */
    protected function value(array $row, ?string $column): ?string
    {
        $value = $column !== null ? trim(strip_tags((string) ($row[$column] ?? ''))) : '';

        return $value === '' ? null : mb_substr($value, 0, 255);
    }
}
