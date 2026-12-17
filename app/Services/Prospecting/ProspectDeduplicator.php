<?php

namespace App\Services\Prospecting;

use App\Models\Customer;
use App\Models\Prospect;
use App\Services\Prospecting\Support\TextNormalizer;

/**
 * Finds an existing prospect or an existing customer that is the same company as a candidate:
 * CUI → website domain → dedupe hash → generic e-mail → fuzzy company name within the same locality.
 */
class ProspectDeduplicator
{
    public const FUZZY_THRESHOLD = 90.0;

    /**
     * @return array{type: 'prospect'|'customer', id: int, reason: string}|null
     */
    public function findDuplicate(ProspectCandidate $candidate, ?int $ignoreProspectId = null): ?array
    {
        $cui = TextNormalizer::cuiDigits($candidate->get('cui'));
        $domain = Prospect::domainFromUrl($candidate->get('website'));
        $email = $candidate->get('general_email') ? mb_strtolower($candidate->get('general_email')) : null;
        $nameKey = TextNormalizer::companyKey($candidate->get('company_name'));
        $localityKey = TextNormalizer::localityKey($candidate->get('locality'));

        $prospects = fn () => Prospect::query()->when($ignoreProspectId, fn ($q) => $q->whereKeyNot($ignoreProspectId));

        if ($cui !== '') {
            if ($id = $prospects()->whereIn('cui', $this->cuiVariants($cui))->value('id')) {
                return ['type' => 'prospect', 'id' => (int) $id, 'reason' => 'cui'];
            }

            if ($id = Customer::query()->whereIn('cui', $this->cuiVariants($cui))->value('id')) {
                return ['type' => 'customer', 'id' => (int) $id, 'reason' => 'cui'];
            }
        }

        if ($domain !== null) {
            if ($id = $prospects()->where('domain', $domain)->value('id')) {
                return ['type' => 'prospect', 'id' => (int) $id, 'reason' => 'domain'];
            }

            if (! $this->isFreeMailDomain($domain)
                && ($id = Customer::query()->whereNull('anonymized_at')->where('email', 'like', '%@'.$this->escapeLike($domain))->value('id'))) {
                return ['type' => 'customer', 'id' => (int) $id, 'reason' => 'domain'];
            }
        }

        $hash = Prospect::makeDedupeHash($cui ?: null, $domain, $candidate->get('company_name'), $candidate->get('locality'));

        if ($id = $prospects()->where('dedupe_hash', $hash)->value('id')) {
            return ['type' => 'prospect', 'id' => (int) $id, 'reason' => 'hash'];
        }

        if ($email !== null) {
            if ($id = $prospects()->where('general_email', $email)->value('id')) {
                return ['type' => 'prospect', 'id' => (int) $id, 'reason' => 'email'];
            }

            if ($id = Customer::query()->whereNull('anonymized_at')->where('email', $email)->value('id')) {
                return ['type' => 'customer', 'id' => (int) $id, 'reason' => 'email'];
            }
        }

        if ($nameKey === '') {
            return null;
        }

        foreach ($prospects()->select(['id', 'company_name', 'legal_name', 'locality'])->orderBy('id')->limit(5000)->cursor() as $existing) {
            if ($this->sameCompany($nameKey, $localityKey, [$existing->company_name, $existing->legal_name], $existing->locality)) {
                return ['type' => 'prospect', 'id' => (int) $existing->id, 'reason' => 'name'];
            }
        }

        foreach (Customer::query()->whereNull('anonymized_at')->whereNotNull('company_name')->select(['id', 'company_name', 'city'])->orderBy('id')->limit(5000)->cursor() as $customer) {
            if ($this->sameCompany($nameKey, $localityKey, [$customer->company_name], $customer->city)) {
                return ['type' => 'customer', 'id' => (int) $customer->id, 'reason' => 'name'];
            }
        }

        return null;
    }

    /**
     * Same company when the names match exactly (legal form ignored) and localities do not contradict, or when the
     * names are ≥ 90 % similar AND both localities are known and equal.
     *
     * @param  array<int, ?string>  $otherNames
     */
    public function sameCompany(string $nameKey, string $localityKey, array $otherNames, ?string $otherLocality): bool
    {
        $otherLocalityKey = TextNormalizer::localityKey($otherLocality);
        $bothKnown = $localityKey !== '' && $otherLocalityKey !== '';

        if ($bothKnown && $localityKey !== $otherLocalityKey) {
            return false;
        }

        foreach ($otherNames as $otherName) {
            $otherKey = TextNormalizer::companyKey($otherName);

            if ($otherKey === '') {
                continue;
            }

            if ($otherKey === $nameKey) {
                return true;
            }

            if ($bothKnown && min(strlen($otherKey), strlen($nameKey)) >= 5) {
                similar_text($nameKey, $otherKey, $percent);

                if ($percent >= self::FUZZY_THRESHOLD) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    protected function cuiVariants(string $digits): array
    {
        return [$digits, 'RO'.$digits, 'RO '.$digits, 'ro'.$digits, 'Ro'.$digits];
    }

    protected function isFreeMailDomain(string $domain): bool
    {
        return in_array($domain, ['gmail.com', 'yahoo.com', 'yahoo.ro', 'hotmail.com', 'outlook.com', 'icloud.com', 'live.com', 'ymail.com', 'mail.com', 'protonmail.com'], true);
    }

    protected function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
