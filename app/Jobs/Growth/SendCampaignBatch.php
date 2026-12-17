<?php

namespace App\Jobs\Growth;

use App\Enums\EmailCampaignStatus;
use App\Models\EmailCampaign;
use App\Services\EmailMarketing\CampaignSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends one throttled batch of a campaign. It does NOT re-dispatch itself: the every-minute scheduler command
 * `email:campaigns-dispatch` queues the next batch, which is what enforces the per-minute pacing.
 */
class SendCampaignBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 110;

    public function __construct(public int $campaignId) {}

    public function handle(CampaignSender $sender): void
    {
        $campaign = EmailCampaign::query()->find($this->campaignId);

        if ($campaign === null || $campaign->status !== EmailCampaignStatus::Sending) {
            return;
        }

        $sender->sendBatch($campaign);
    }
}
