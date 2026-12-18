<?php

namespace App\Console\Commands\Growth;

use App\Enums\EmailCampaignStatus;
use App\Jobs\Growth\SendCampaignBatch;
use App\Models\EmailCampaign;
use App\Services\EmailMarketing\CampaignWorkflow;
use App\Services\EmailMarketing\CampaignWorkflowException;
use App\Services\Crm\Console\RecordsCronRun;
use Illuminate\Console\Command;

class DispatchCampaignsCommand extends Command
{
    use RecordsCronRun;

    protected $signature = 'email:campaigns-dispatch';

    protected $description = 'Pornește campaniile programate ajunse la termen și pune în coadă următorul lot pentru campaniile în curs de trimitere.';

    public function handle(CampaignWorkflow $workflow): int
    {
        // Recorded in `cron_runs` like the CRM / System commands (Sistem → Stare sistem shows whether cron is alive).
        return $this->recorded(function () use ($workflow): string {
            $lines = [];

            EmailCampaign::query()
                ->where('status', EmailCampaignStatus::Scheduled->value)
                ->whereNotNull('scheduled_at')
                ->where('scheduled_at', '<=', now())
                ->orderBy('scheduled_at')
                ->get()
                ->each(function (EmailCampaign $campaign) use ($workflow, &$lines): void {
                    try {
                        $result = $workflow->startScheduled($campaign);
                        $lines[] = "#{$campaign->id}: pornită ({$result['queued']} destinatari, {$result['skipped']} excluși).";
                    } catch (CampaignWorkflowException $e) {
                        // Stays scheduled; the reason is visible in the audit log and in the campaign checklist.
                        audit('email_campaign.start_blocked', $campaign, ['reason' => $e->getMessage()]);
                        $lines[] = "#{$campaign->id}: ".$e->getMessage();
                    }
                });

            $sending = EmailCampaign::query()->where('status', EmailCampaignStatus::Sending->value)->orderBy('id')->pluck('id')
                ->each(fn (int $id) => SendCampaignBatch::dispatch($id));

            $lines[] = 'Campanii în curs de trimitere: '.$sending->count().'.';

            return implode("\n", $lines);
        });
    }
}
