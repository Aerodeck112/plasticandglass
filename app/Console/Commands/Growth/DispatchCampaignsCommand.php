<?php

namespace App\Console\Commands\Growth;

use App\Enums\EmailCampaignStatus;
use App\Jobs\Growth\SendCampaignBatch;
use App\Models\EmailCampaign;
use App\Services\EmailMarketing\CampaignWorkflow;
use App\Services\EmailMarketing\CampaignWorkflowException;
use Illuminate\Console\Command;

class DispatchCampaignsCommand extends Command
{
    protected $signature = 'email:campaigns-dispatch';

    protected $description = 'Pornește campaniile programate ajunse la termen și pune în coadă următorul lot pentru campaniile în curs de trimitere.';

    public function handle(CampaignWorkflow $workflow): int
    {
        EmailCampaign::query()
            ->where('status', EmailCampaignStatus::Scheduled->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->get()
            ->each(function (EmailCampaign $campaign) use ($workflow): void {
                try {
                    $result = $workflow->startScheduled($campaign);
                    $this->info("#{$campaign->id}: pornită ({$result['queued']} destinatari, {$result['skipped']} excluși).");
                } catch (CampaignWorkflowException $e) {
                    // Stays scheduled; the reason is visible in the audit log and in the campaign checklist.
                    audit('email_campaign.start_blocked', $campaign, ['reason' => $e->getMessage()]);
                    $this->warn("#{$campaign->id}: ".$e->getMessage());
                }
            });

        EmailCampaign::query()->where('status', EmailCampaignStatus::Sending->value)->orderBy('id')->pluck('id')
            ->each(fn (int $id) => SendCampaignBatch::dispatch($id));

        return self::SUCCESS;
    }
}
