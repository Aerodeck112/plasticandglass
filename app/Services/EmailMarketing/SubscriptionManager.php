<?php

namespace App\Services\EmailMarketing;

use App\Enums\ContactEligibility;
use App\Enums\EmailContactStatus;
use App\Enums\EmailSendStatus;
use App\Models\EmailContact;
use App\Models\EmailSend;
use App\Models\EmailSuppression;
use App\Models\Prospect;
use App\Services\Prospecting\Support\CsvReader;

/**
 * Unsubscribes, bounces and complaints. Every one of them ends in the global suppression list, which is checked
 * (case-insensitively) before every marketing send – so the decision survives contact deletion and re-imports.
 */
class SubscriptionManager
{
    public function __construct(protected EmailMarketingSettings $settings) {}

    public function unsubscribe(EmailContact $contact, string $source = 'link', ?EmailSend $send = null): void
    {
        if ($contact->status !== EmailContactStatus::Unsubscribed) {
            $contact->unsubscribe();
        }

        $this->suppress($contact->email, 'unsubscribe', $source);

        if ($send !== null && (int) $send->contact_id === (int) $contact->id) {
            $send->forceFill(['status' => EmailSendStatus::Unsubscribed])->save();
        }

        // Stop anything still queued for this address.
        EmailSend::query()->where('contact_id', $contact->id)->where('status', EmailSendStatus::Queued->value)
            ->update(['status' => EmailSendStatus::Skipped->value, 'skip_reason' => RecipientEligibility::UNSUBSCRIBED]);

        audit('email_contact.unsubscribed', $contact, ['source' => $source, 'campaign_id' => $send?->campaign_id]);
    }

    /**
     * @return bool whether the address is now suppressed (hard bounce or too many soft bounces)
     */
    public function recordBounce(string $email, bool $hard = true, ?string $reason = null, ?string $messageId = null, string $source = 'smtp'): bool
    {
        $email = mb_strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $contact = EmailContact::query()->where('email', $email)->first();
        $permanent = $hard;

        if ($contact !== null) {
            $contact->bounce_count = (int) $contact->bounce_count + 1;
            $permanent = $hard || $contact->bounce_count >= $this->settings->int('soft_bounce_threshold', 1, 50);

            if ($permanent && ! in_array($contact->status, [EmailContactStatus::Unsubscribed, EmailContactStatus::Complained], true)) {
                $contact->status = EmailContactStatus::Bounced;
            }

            $contact->save();

            $sendQuery = EmailSend::query()->where('contact_id', $contact->id)
                ->whereIn('status', [EmailSendStatus::Sent->value, EmailSendStatus::Failed->value]);

            $send = filled($messageId)
                ? (clone $sendQuery)->where('message_id', $messageId)->first()
                : null;
            $send ??= $sendQuery->orderByDesc('sent_at')->first();

            $send?->forceFill(['status' => EmailSendStatus::Bounced, 'error' => mb_substr((string) $reason, 0, 1000) ?: $send->error])->save();
        }

        if ($permanent) {
            $this->suppress($email, 'bounce', $source);
        }

        return $permanent;
    }

    public function recordComplaint(string $email, string $source = 'manual'): bool
    {
        $email = mb_strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        EmailContact::query()->where('email', $email)->first()
            ?->forceFill(['status' => EmailContactStatus::Complained, 'unsubscribed_at' => now()])->save();

        $this->suppress($email, 'complaint', $source);

        return true;
    }

    /**
     * Add to the suppression list and block the matching prospect (so B2B outreach stops too).
     */
    public function suppress(string $email, string $reason, ?string $source = null): EmailSuppression
    {
        $email = mb_strtolower(trim($email));
        $suppression = EmailSuppression::suppress($email, mb_substr($reason, 0, 32), $source ? mb_substr($source, 0, 64) : null);

        Prospect::query()->where('general_email', $email)
            ->where('contact_eligibility', '!=', ContactEligibility::Blocked->value)
            ->get()
            ->each(fn (Prospect $prospect) => $prospect->forceFill(['contact_eligibility' => ContactEligibility::Blocked])->save());

        return $suppression;
    }

    /**
     * Import addresses (one per line or first CSV column / column "email").
     *
     * @param  'suppression'|'bounce'|'complaint'  $type
     * @return array{processed: int, invalid: int}
     */
    public function import(string $content, string $type = 'suppression', string $source = 'import'): array
    {
        $result = ['processed' => 0, 'invalid' => 0];

        foreach ($this->extractEmails($content) as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result['invalid']++;

                continue;
            }

            match ($type) {
                'bounce' => $this->recordBounce($email, true, 'import', null, $source),
                'complaint' => $this->recordComplaint($email, $source),
                default => $this->suppress($email, 'manual', $source),
            };

            $result['processed']++;
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    protected function extractEmails(string $content): array
    {
        $parsed = CsvReader::parse($content, hasHeader: false);
        $emails = [];
        $column = null;

        foreach ($parsed['rows'] as $index => $row) {
            $values = array_values($row);

            if ($index === 0) {
                foreach ($values as $i => $value) {
                    if (in_array(mb_strtolower($value), ['email', 'e-mail', 'adresa', 'mail'], true)) {
                        $column = $i;
                    }
                }

                if ($column !== null) {
                    continue; // header row
                }
            }

            $value = mb_strtolower(trim((string) ($values[$column ?? 0] ?? '')));

            if ($value !== '') {
                $emails[] = $value;
            }
        }

        return array_values(array_unique($emails));
    }
}
