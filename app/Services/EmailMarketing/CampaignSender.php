<?php

namespace App\Services\EmailMarketing;

use App\Enums\EmailCampaignStatus;
use App\Enums\EmailSendStatus;
use App\Mail\Growth\CampaignMail;
use App\Models\EmailCampaign;
use App\Models\EmailSend;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends a campaign in small, throttled batches (shared-hosting SMTP limits). Resumable and idempotent:
 *
 *  - one email_sends row per campaign + contact (unique index);
 *  - a row is CLAIMED (queued → sent, inside a transaction with a row lock and a status re-check) BEFORE the
 *    message is handed to the mailer, so a crash, a retry or two overlapping workers can never deliver twice
 *    (at-most-once: a crash between the claim and the SMTP call loses that one message rather than duplicating it);
 *  - eligibility is re-checked at send time, so an unsubscribe that arrives mid-campaign is honoured;
 *  - per-minute and per-hour limits are global (all campaigns) and computed from email_sends.sent_at.
 */
class CampaignSender
{
    public function __construct(
        protected CampaignContentBuilder $content,
        protected RecipientEligibility $eligibility,
        protected CampaignWorkflow $workflow,
        protected MarketingMailer $mailer,
        protected SubscriptionManager $subscriptions,
        protected EmailMarketingSettings $settings,
        protected CampaignStats $stats,
    ) {}

    /**
     * @return array{sent: int, failed: int, skipped: int, remaining: int, throttled: bool}
     */
    public function sendBatch(EmailCampaign $campaign): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'remaining' => 0, 'throttled' => false];
        $lock = Cache::lock('growth:campaign-send:'.$campaign->id, 120);

        if (! $lock->get()) {
            $result['remaining'] = $this->remaining($campaign);

            return $result;
        }

        try {
            $campaign->refresh();

            if ($campaign->status !== EmailCampaignStatus::Sending || ! $campaign->canBeSent()) {
                return $result;
            }

            $allowance = $this->allowance();
            $result['throttled'] = $allowance < $this->settings->int('batch_size', 1, 500);

            $ids = $campaign->sends()->where('status', EmailSendStatus::Queued->value)->orderBy('id')->limit($allowance)->pluck('id');

            foreach ($ids as $id) {
                $outcome = $this->sendOne((int) $id);

                if ($outcome !== null) {
                    $result[$outcome]++;
                }
            }

            $result['remaining'] = $this->remaining($campaign);
            $this->stats->refresh($campaign);
            $this->workflow->completeIfDone($campaign);

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * How many messages may be sent right now without breaking the per-minute / per-hour limits.
     */
    public function allowance(): int
    {
        $sentQuery = fn () => EmailSend::query()->whereNotNull('sent_at');
        $perMinute = $this->settings->int('per_minute', 1) - $sentQuery()->where('sent_at', '>', now()->subMinute())->count();
        $perHour = $this->settings->int('per_hour', 1) - $sentQuery()->where('sent_at', '>', now()->subHour())->count();

        return max(0, min($this->settings->int('batch_size', 1, 500), $perMinute, $perHour));
    }

    /**
     * @return 'sent'|'failed'|'skipped'|null  null = somebody else already handled the row
     */
    public function sendOne(int $sendId): ?string
    {
        // 1. Claim the row (or skip it) atomically.
        $claimed = DB::transaction(function () use ($sendId): ?array {
            $send = EmailSend::query()->whereKey($sendId)->lockForUpdate()->first();

            if ($send === null || $send->status !== EmailSendStatus::Queued) {
                return null;
            }

            $campaign = $send->campaign;
            $contact = $send->contact;

            if ($campaign === null || ! $campaign->canBeSent() || $campaign->status !== EmailCampaignStatus::Sending) {
                return null;
            }

            $reason = $contact === null ? RecipientEligibility::MALFORMED : $this->eligibility->skipReason($contact);

            if ($reason !== null) {
                $send->forceFill(['status' => EmailSendStatus::Skipped, 'skip_reason' => $reason])->save();

                return ['skipped', $send, null, null];
            }

            $send->forceFill(['status' => EmailSendStatus::Sent, 'sent_at' => now()])->save();

            return ['claimed', $send, $campaign, $contact];
        });

        if ($claimed === null) {
            return null;
        }

        [$state, $send, $campaign, $contact] = $claimed;

        if ($state === 'skipped') {
            return 'skipped';
        }

        // 2. Deliver. A failure is recorded and never retried automatically.
        try {
            $from = $this->settings->fromAddress($campaign->from_email);

            if ($from === null) {
                throw new CampaignWorkflowException((string) __('growth.checklist.from.fail'));
            }

            $message = $this->content->build($campaign, $contact, $send);

            $sent = $this->mailer->mailer()->to($contact->email)->send(new CampaignMail(
                $message['subject'],
                $message['html'],
                $message['text'],
                $from,
                $this->settings->fromName($campaign->from_name),
                $message['headers'],
                settings('mail.reply_to') ?: null,
            ));

            $messageId = is_object($sent) && method_exists($sent, 'getMessageId') ? $sent->getMessageId() : null;

            if ($messageId) {
                $send->forceFill(['message_id' => mb_substr((string) $messageId, 0, 255)])->save();
            }

            return 'sent';
        } catch (Throwable $e) {
            report($e);

            $error = mb_substr($e->getMessage(), 0, 1000);
            $send->forceFill(['status' => EmailSendStatus::Failed, 'error' => $error])->save();

            // Permanent recipient rejection reported synchronously by the SMTP server = hard bounce.
            if (preg_match('/\b(550|551|553|554)\b|\b5\.1\.[0-9]\b|user unknown|mailbox (not found|unavailable)|no such user/i', $error)) {
                $this->subscriptions->recordBounce($contact->email, true, $error, null, 'smtp');
            }

            return 'failed';
        }
    }

    /**
     * Put failed sends back in the queue (explicit admin action; bounced / suppressed addresses stay excluded
     * because eligibility is re-checked at send time).
     */
    public function requeueFailed(EmailCampaign $campaign): int
    {
        return $campaign->sends()->where('status', EmailSendStatus::Failed->value)
            ->update(['status' => EmailSendStatus::Queued->value, 'sent_at' => null, 'error' => null]);
    }

    protected function remaining(EmailCampaign $campaign): int
    {
        return $campaign->sends()->where('status', EmailSendStatus::Queued->value)->count();
    }
}
