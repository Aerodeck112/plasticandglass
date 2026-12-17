<?php

namespace App\Services\EmailMarketing;

use App\Enums\EmailSendStatus;
use App\Models\EmailCampaign;
use App\Models\EmailSend;

class CampaignStats
{
    /**
     * @return array{recipients: int, queued: int, sent: int, failed: int, skipped: int, opened: int, clicked: int, unsubscribed: int, bounced: int, open_rate: float, click_rate: float, skipped_by_reason: array<string, int>}
     */
    public function summary(EmailCampaign $campaign): array
    {
        $byStatus = $campaign->sends()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (EmailSendStatus $status): int => (int) ($byStatus[$status->value] ?? 0);

        $delivered = (int) $campaign->sends()->whereNotNull('sent_at')->whereNotIn('status', [EmailSendStatus::Failed->value, EmailSendStatus::Queued->value])->count();
        $opened = (int) $campaign->sends()->whereNotNull('opened_at')->count();
        $clicked = (int) $campaign->sends()->whereNotNull('clicked_at')->count();

        return [
            'recipients' => (int) $byStatus->sum(),
            'queued' => $count(EmailSendStatus::Queued),
            'sent' => $delivered,
            'failed' => $count(EmailSendStatus::Failed),
            'skipped' => $count(EmailSendStatus::Skipped),
            'opened' => $opened,
            'clicked' => $clicked,
            'unsubscribed' => $count(EmailSendStatus::Unsubscribed),
            'bounced' => $count(EmailSendStatus::Bounced),
            'open_rate' => $delivered > 0 ? round($opened * 100 / $delivered, 1) : 0.0,
            'click_rate' => $delivered > 0 ? round($clicked * 100 / $delivered, 1) : 0.0,
            'skipped_by_reason' => $campaign->sends()->where('status', EmailSendStatus::Skipped->value)
                ->selectRaw('skip_reason, COUNT(*) as total')->groupBy('skip_reason')->pluck('total', 'skip_reason')
                ->map(fn ($v) => (int) $v)->all(),
        ];
    }

    /**
     * Per-day timeline of sends / opens / clicks.
     *
     * @return array<string, array{sent: int, opened: int, clicked: int}>
     */
    public function timeline(EmailCampaign $campaign): array
    {
        $timeline = [];

        foreach (['sent_at' => 'sent', 'opened_at' => 'opened', 'clicked_at' => 'clicked'] as $column => $key) {
            EmailSend::query()->where('campaign_id', $campaign->id)->whereNotNull($column)->orderBy('id')
                ->select(['id', $column])->chunkById(1000, function ($sends) use (&$timeline, $column, $key): void {
                    foreach ($sends as $send) {
                        $day = $send->{$column}->format('Y-m-d');
                        $timeline[$day] ??= ['sent' => 0, 'opened' => 0, 'clicked' => 0];
                        $timeline[$day][$key]++;
                    }
                });
        }

        ksort($timeline);

        return $timeline;
    }

    public function refresh(EmailCampaign $campaign): void
    {
        $campaign->forceFill(['stats' => $this->summary($campaign) + ['updated_at' => now()->toIso8601String()]])->saveQuietly();
    }
}
