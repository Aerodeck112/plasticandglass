<?php

namespace App\Services\Prospecting;

use App\Enums\ContactEligibility;
use App\Models\EmailSuppression;
use App\Models\Prospect;
use App\Services\Prospecting\Extraction\EmailClassifier;
use App\Services\Prospecting\Support\TextNormalizer;

/**
 * Turns a candidate into a stored prospect (after de-duplication). Applies the data rules:
 * company-level data only, non-generic e-mail addresses are dropped, every record carries source + verification time.
 */
class ProspectRecorder
{
    public function __construct(
        protected ProspectDeduplicator $deduplicator,
        protected EmailClassifier $emails,
    ) {}

    /**
     * @return array{prospect: ?Prospect, duplicate: ?array{type: string, id: int, reason: string}, dropped_email: bool}
     */
    public function record(ProspectCandidate $candidate): array
    {
        $droppedEmail = false;
        $email = $candidate->get('general_email');

        if ($email !== null && ! $this->emails->isGeneric($email)) {
            // Personal / unclassifiable address: never stored by automated channels.
            $candidate->data['general_email'] = null;
            $droppedEmail = true;
        }

        if (blank($candidate->get('company_name'))) {
            return ['prospect' => null, 'duplicate' => null, 'dropped_email' => $droppedEmail];
        }

        if ($duplicate = $this->deduplicator->findDuplicate($candidate)) {
            return ['prospect' => null, 'duplicate' => $duplicate, 'dropped_email' => $droppedEmail];
        }

        $cui = TextNormalizer::cuiDigits($candidate->get('cui'));
        $email = $candidate->get('general_email') ? mb_strtolower($candidate->get('general_email')) : null;
        $industryText = (string) $candidate->get('industry');

        $eligibility = match (true) {
            $email !== null && EmailSuppression::isSuppressed($email) => ContactEligibility::Blocked,
            $email !== null => ContactEligibility::EligibleB2bGeneric,
            $droppedEmail => ContactEligibility::NeedsConsent,
            default => ContactEligibility::Unknown,
        };

        $now = now();
        $evidence = [[
            'type' => 'source',
            'label' => (string) __('growth.evidence.source'),
            'value' => $candidate->sourceKey,
            'source_url' => $candidate->sourceUrl,
            'verified_at' => $now->toIso8601String(),
        ]];

        $prospect = Prospect::query()->create([
            'company_name' => $candidate->get('company_name'),
            'legal_name' => $candidate->get('legal_name'),
            'cui' => $cui !== '' ? $cui : null,
            'website' => $this->normalizeWebsite($candidate->get('website')),
            'industry' => $candidate->get('industry'),
            'industry_category' => $industryText !== '' ? (in_array($industryText, IndustryCatalog::keys(), true) ? $industryText : IndustryCatalog::classify($industryText)['category']) : null,
            'locality' => $candidate->get('locality'),
            'county' => $candidate->get('county'),
            'address' => $candidate->get('address'),
            'general_email' => $email,
            'phone' => $candidate->get('phone') ? mb_substr($candidate->get('phone'), 0, 32) : null,
            'source_key' => mb_substr($candidate->sourceKey, 0, 64),
            'source_url' => $candidate->sourceUrl ? mb_substr($candidate->sourceUrl, 0, 500) : null,
            'data_verified_at' => $now,
            'contact_eligibility' => $eligibility,
            'evidence' => $evidence,
        ]);

        return ['prospect' => $prospect, 'duplicate' => null, 'dropped_email' => $droppedEmail];
    }

    protected function normalizeWebsite(?string $website): ?string
    {
        if (blank($website)) {
            return null;
        }

        $website = preg_match('#^https?://#i', $website) ? $website : 'https://'.$website;

        return filter_var($website, FILTER_VALIDATE_URL) ? mb_substr($website, 0, 500) : null;
    }
}
