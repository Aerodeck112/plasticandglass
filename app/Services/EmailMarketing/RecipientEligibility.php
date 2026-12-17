<?php

namespace App\Services\EmailMarketing;

use App\Enums\ConsentBasis;
use App\Enums\ContactEligibility;
use App\Enums\EmailContactStatus;
use App\Enums\EmailSendStatus;
use App\Enums\ProspectStatus;
use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailSend;
use App\Models\EmailSuppression;
use App\Services\Prospecting\Extraction\EmailClassifier;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Decides, per contact, whether a commercial e-mail may be sent – and records every exclusion.
 *
 * A contact is skipped when it is: malformed, suppressed, unsubscribed, bounced, complained, pending (unconfirmed),
 * without a legal basis (consent_basis = none), a B2B contact that is not an eligible generic company mailbox,
 * or a duplicate of an address already queued for the same campaign.
 */
class RecipientEligibility
{
    public const MALFORMED = 'malformed';

    public const SUPPRESSED = 'suppressed';

    public const UNSUBSCRIBED = 'unsubscribed';

    public const BOUNCED = 'bounced';

    public const COMPLAINED = 'complained';

    public const PENDING = 'pending';

    public const NO_CONSENT = 'no_consent';

    public const B2B_NOT_ELIGIBLE = 'b2b_not_eligible';

    public const DUPLICATE = 'duplicate';

    public const REASONS = [
        self::MALFORMED, self::SUPPRESSED, self::UNSUBSCRIBED, self::BOUNCED, self::COMPLAINED, self::PENDING,
        self::NO_CONSENT, self::B2B_NOT_ELIGIBLE, self::DUPLICATE,
    ];

    public function __construct(
        protected SegmentBuilder $segments,
        protected EmailClassifier $classifier,
    ) {}

    /**
     * Skip reason for a contact, or null when it may receive the campaign.
     */
    public function skipReason(EmailContact $contact): ?string
    {
        $email = (string) $contact->email;

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n,;<>]/', $email)) {
            return self::MALFORMED;
        }

        if (EmailSuppression::isSuppressed($email)) {
            return self::SUPPRESSED;
        }

        $statusReason = match ($contact->status) {
            EmailContactStatus::Unsubscribed => self::UNSUBSCRIBED,
            EmailContactStatus::Bounced => self::BOUNCED,
            EmailContactStatus::Complained => self::COMPLAINED,
            EmailContactStatus::Pending => self::PENDING,
            default => null,
        };

        if ($statusReason !== null) {
            return $statusReason;
        }

        if ($contact->consent_basis === ConsentBasis::None) {
            return self::NO_CONSENT;
        }

        if ($this->isB2b($contact) && ! $this->b2bEligible($contact)) {
            return self::B2B_NOT_ELIGIBLE;
        }

        return null;
    }

    /**
     * Dry run for the pre-send checklist: nothing is written.
     *
     * @return array{total: int, eligible: int, skipped: array<string, int>}
     */
    public function report(EmailCampaign $campaign): array
    {
        $report = ['total' => 0, 'eligible' => 0, 'skipped' => array_fill_keys(self::REASONS, 0)];
        $seen = [];

        $this->segments->forCampaign($campaign)->with('prospect')->orderBy('id')->chunkById(500, function ($contacts) use (&$report, &$seen): void {
            foreach ($contacts as $contact) {
                $report['total']++;
                $reason = $this->skipReason($contact) ?? $this->duplicateReason($contact, $seen);
                $reason === null ? $report['eligible']++ : $report['skipped'][$reason]++;
            }
        });

        return $report;
    }

    /**
     * Materialise the recipients of a campaign as email_sends rows: eligible → queued, excluded → skipped + reason.
     * Idempotent: a contact that already has a row for this campaign is left untouched.
     *
     * @return array{queued: int, skipped: int}
     */
    public function prepare(EmailCampaign $campaign): array
    {
        $result = ['queued' => 0, 'skipped' => 0];
        $seen = [];

        foreach ($campaign->sends()->where('status', '!=', EmailSendStatus::Skipped->value)->pluck('email') as $email) {
            $seen[self::normalizeEmail($email)] = true;
        }

        $existing = array_flip($campaign->sends()->pluck('contact_id')->all());

        $this->segments->forCampaign($campaign)->with('prospect')->orderBy('id')->chunkById(500, function ($contacts) use ($campaign, &$result, &$seen, $existing): void {
            foreach ($contacts as $contact) {
                if (isset($existing[$contact->id])) {
                    continue;
                }

                $reason = $this->skipReason($contact) ?? $this->duplicateReason($contact, $seen);

                try {
                    EmailSend::query()->create([
                        'campaign_id' => $campaign->id,
                        'contact_id' => $contact->id,
                        'email' => $contact->email,
                        'status' => $reason === null ? EmailSendStatus::Queued : EmailSendStatus::Skipped,
                        'skip_reason' => $reason,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    continue; // another worker created it – never two rows per campaign + contact
                }

                $result[$reason === null ? 'queued' : 'skipped']++;
            }
        });

        return $result;
    }

    /**
     * Address normalised for duplicate detection: lower-case, "+tag" removed, Gmail dots ignored.
     */
    public static function normalizeEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));

        if (! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        $local = explode('+', $local, 2)[0];
        $domain = $domain === 'googlemail.com' ? 'gmail.com' : $domain;

        if ($domain === 'gmail.com') {
            $local = str_replace('.', '', $local);
        }

        return $local.'@'.$domain;
    }

    public static function reasonLabel(?string $reason): string
    {
        return blank($reason) ? '' : (string) __('growth.eligibility.reasons.'.$reason);
    }

    /**
     * @param  array<string, bool>  $seen
     */
    protected function duplicateReason(EmailContact $contact, array &$seen): ?string
    {
        $key = self::normalizeEmail((string) $contact->email);

        if (isset($seen[$key])) {
            return self::DUPLICATE;
        }

        $seen[$key] = true;

        return null;
    }

    protected function isB2b(EmailContact $contact): bool
    {
        return $contact->prospect_id !== null || $contact->consent_basis === ConsentBasis::B2bLegitimateInterest;
    }

    protected function b2bEligible(EmailContact $contact): bool
    {
        // Explicit consent or an existing customer relationship stands on its own.
        if (in_array($contact->consent_basis, [ConsentBasis::Consent, ConsentBasis::ExistingCustomer], true)) {
            return $contact->prospect?->status !== ProspectStatus::DoNotContact
                && $contact->prospect?->contact_eligibility !== ContactEligibility::Blocked;
        }

        if (! $this->classifier->isGeneric($contact->email)) {
            return false;
        }

        if ($contact->prospect_id === null) {
            return true;
        }

        $prospect = $contact->prospect;

        return $prospect !== null
            && $prospect->contact_eligibility === ContactEligibility::EligibleB2bGeneric
            && ! in_array($prospect->status, [ProspectStatus::DoNotContact, ProspectStatus::Rejected], true);
    }
}
