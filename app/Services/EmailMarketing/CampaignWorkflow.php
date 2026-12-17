<?php

namespace App\Services\EmailMarketing;

use App\Enums\EmailCampaignStatus as Status;
use App\Enums\EmailSendStatus;
use App\Models\EmailCampaign;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Campaign status machine with the approval gates:
 *
 *   draft → pending_approval → approved → scheduled → sending → sent
 *                                   └──────────────→ sending ⇄ paused        (any unfinished state → cancelled)
 *
 * - approving is a separate step from authoring and needs `email_marketing.approve`
 *   (with setting `email_marketing.four_eyes` the approver must also be a different person than the author);
 * - scheduling / starting / resuming needs `email_marketing.send` and a passed pre-send checklist;
 * - editing the content is only possible in draft; going back to draft clears the approval.
 */
class CampaignWorkflow
{
    public function __construct(
        protected CampaignChecklist $checklist,
        protected RecipientEligibility $eligibility,
        protected EmailMarketingSettings $settings,
    ) {}

    public function submitForApproval(EmailCampaign $campaign, User $user): void
    {
        $this->authorize($user, 'email_marketing.update');
        $this->expect($campaign, [Status::Draft]);

        if (blank($campaign->subject) || blank($campaign->html) || $campaign->list_id === null) {
            throw new CampaignWorkflowException((string) __('growth.campaigns.errors.incomplete'));
        }

        $this->transition($campaign, Status::PendingApproval, 'email_campaign.submitted', $user);
    }

    public function approve(EmailCampaign $campaign, User $user): void
    {
        $this->authorize($user, 'email_marketing.approve');
        $this->expect($campaign, [Status::PendingApproval]);

        if ($this->settings->bool('four_eyes') && (int) $campaign->created_by === (int) $user->getKey()) {
            throw new CampaignWorkflowException((string) __('growth.campaigns.errors.four_eyes'));
        }

        $campaign->forceFill(['approved_by' => $user->getKey(), 'approved_at' => now()]);
        $this->transition($campaign, Status::Approved, 'email_campaign.approved', $user);
    }

    public function reject(EmailCampaign $campaign, User $user, ?string $reason = null): void
    {
        $this->authorize($user, 'email_marketing.approve');
        $this->expect($campaign, [Status::PendingApproval]);
        $this->transition($campaign, Status::Draft, 'email_campaign.rejected', $user, ['reason' => $reason]);
    }

    /**
     * Back to draft for editing: clears the approval, so the campaign must be approved again.
     */
    public function backToDraft(EmailCampaign $campaign, User $user): void
    {
        $this->authorize($user, 'email_marketing.update');
        $this->expect($campaign, [Status::PendingApproval, Status::Approved, Status::Scheduled]);

        $campaign->forceFill(['approved_by' => null, 'approved_at' => null, 'scheduled_at' => null]);
        $this->transition($campaign, Status::Draft, 'email_campaign.back_to_draft', $user);
    }

    public function schedule(EmailCampaign $campaign, User $user, CarbonInterface $at): void
    {
        $this->authorize($user, 'email_marketing.send');
        $this->expect($campaign, [Status::Approved, Status::Scheduled]);
        $this->requireApprovalAndChecklist($campaign);

        if ($at->isPast()) {
            throw new CampaignWorkflowException((string) __('growth.campaigns.errors.schedule_past'));
        }

        $campaign->forceFill(['scheduled_at' => $at]);
        $this->transition($campaign, Status::Scheduled, 'email_campaign.scheduled', $user, ['at' => $at->toIso8601String()]);
    }

    /**
     * Start sending now (manual). Materialises the recipients; the batches are sent by the queue.
     *
     * @return array{queued: int, skipped: int}
     */
    public function start(EmailCampaign $campaign, User $user): array
    {
        $this->authorize($user, 'email_marketing.send');
        $this->expect($campaign, [Status::Approved, Status::Scheduled]);

        return $this->begin($campaign, $user);
    }

    /**
     * Start a scheduled campaign whose time has come (called by the scheduler; the human decisions – approval and
     * scheduling by a user with `email_marketing.send` – were already taken and are re-validated here).
     *
     * @return array{queued: int, skipped: int}
     */
    public function startScheduled(EmailCampaign $campaign): array
    {
        $this->expect($campaign, [Status::Scheduled]);

        if ($campaign->scheduled_at === null || $campaign->scheduled_at->isFuture()) {
            throw new CampaignWorkflowException((string) __('growth.campaigns.errors.not_due'));
        }

        return $this->begin($campaign, null);
    }

    public function pause(EmailCampaign $campaign, User $user): void
    {
        $this->authorize($user, 'email_marketing.send');
        $this->expect($campaign, [Status::Sending, Status::Scheduled]);
        $this->transition($campaign, Status::Paused, 'email_campaign.paused', $user);
    }

    public function resume(EmailCampaign $campaign, User $user): void
    {
        $this->authorize($user, 'email_marketing.send');
        $this->expect($campaign, [Status::Paused]);

        if (! $campaign->isApproved()) {
            throw new CampaignWorkflowException((string) __('growth.campaigns.errors.not_approved'));
        }

        $this->transition($campaign, Status::Sending, 'email_campaign.resumed', $user);
    }

    public function cancel(EmailCampaign $campaign, User $user): void
    {
        $this->authorize($user, 'email_marketing.update');
        $this->expect($campaign, [Status::Draft, Status::PendingApproval, Status::Approved, Status::Scheduled, Status::Sending, Status::Paused]);

        $campaign->sends()->where('status', EmailSendStatus::Queued->value)
            ->update(['status' => EmailSendStatus::Skipped->value, 'skip_reason' => 'cancelled']);

        $campaign->forceFill(['finished_at' => now()]);
        $this->transition($campaign, Status::Cancelled, 'email_campaign.cancelled', $user);
    }

    /**
     * Mark as sent when nothing is left in the queue (called by the sender).
     */
    public function completeIfDone(EmailCampaign $campaign): bool
    {
        if ($campaign->status !== Status::Sending || $campaign->sends()->where('status', EmailSendStatus::Queued->value)->exists()) {
            return false;
        }

        $campaign->forceFill(['finished_at' => now()]);
        $this->transition($campaign, Status::Sent, 'email_campaign.sent', null);

        return true;
    }

    /**
     * @return array{queued: int, skipped: int}
     */
    protected function begin(EmailCampaign $campaign, ?User $user): array
    {
        $this->requireApprovalAndChecklist($campaign);

        $result = $this->eligibility->prepare($campaign);

        $campaign->forceFill(['started_at' => $campaign->started_at ?? now()]);
        $this->transition($campaign, Status::Sending, 'email_campaign.started', $user, $result);

        return $result;
    }

    protected function requireApprovalAndChecklist(EmailCampaign $campaign): void
    {
        if (! $campaign->isApproved()) {
            throw new CampaignWorkflowException((string) __('growth.campaigns.errors.not_approved'));
        }

        $blockers = $this->checklist->blockers($campaign);

        if ($blockers !== []) {
            throw new CampaignWorkflowException(__('growth.campaigns.errors.checklist').' '.implode(' ', array_column($blockers, 'message')));
        }
    }

    protected function authorize(User $user, string $permission): void
    {
        if (! $user->can($permission)) {
            throw new CampaignWorkflowException((string) __('growth.campaigns.errors.forbidden'));
        }
    }

    /**
     * @param  array<int, Status>  $allowed
     */
    protected function expect(EmailCampaign $campaign, array $allowed): void
    {
        if (! in_array($campaign->status, $allowed, true)) {
            throw new CampaignWorkflowException((string) __('growth.campaigns.errors.bad_status', ['status' => $campaign->status->label()]));
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function transition(EmailCampaign $campaign, Status $to, string $auditAction, ?User $user, array $meta = []): void
    {
        $from = $campaign->status;
        $campaign->forceFill(['status' => $to])->save();

        audit($auditAction, $campaign, ['from' => $from->value, 'to' => $to->value, 'by' => $user?->getKey()] + $meta);
    }
}
