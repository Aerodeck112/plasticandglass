<?php

namespace App\Services\Crm\Console;

use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Models\Claim;
use App\Models\User;
use App\Notifications\Crm\CrmAlertNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ClaimsDeadlineAlertsCommand extends Command
{
    use RecordsCronRun;

    protected $signature = 'crm:claims-deadline-alerts';

    protected $description = 'Notifies assignees about open claim files whose deadline is near or exceeded (once per claim and day).';

    public function handle(): int
    {
        return $this->recorded(function (): string {
            $days = max(0, (int) settings('crm.claim_deadline_alert_days', 2));
            $sent = 0;

            Claim::query()->open()
                ->whereNotNull('deadline_at')
                ->where('deadline_at', '<=', now()->addDays($days))
                ->with('assignee')
                ->chunkById(100, function ($claims) use (&$sent): void {
                    foreach ($claims as $claim) {
                        // once per claim per day (cache add = atomic)
                        if (! Cache::add('crm:claim-deadline-alert:'.$claim->getKey().':'.now()->toDateString(), true, now()->addDay())) {
                            continue;
                        }

                        $overdue = $claim->deadline_at->isPast();
                        $recipients = $claim->assignee
                            ? collect([$claim->assignee])
                            : User::query()->active()->permission('claims.update')->get();

                        foreach ($recipients as $user) {
                            $user->notify(new CrmAlertNotification(
                                title: __($overdue ? 'crm.notifications.claim_overdue_title' : 'crm.notifications.claim_due_title', ['number' => $claim->number]),
                                body: __('crm.notifications.claim_deadline_body', ['date' => $claim->deadline_at->format('d.m.Y H:i')]),
                                url: ClaimResource::getUrl('view', ['record' => $claim], panel: 'admin'),
                                icon: 'heroicon-o-exclamation-triangle',
                                color: $overdue ? 'danger' : 'warning',
                                kind: 'claim_deadline',
                            ));
                            $sent++;
                        }
                    }
                });

            return 'Claim deadline alerts: '.$sent;
        });
    }
}
