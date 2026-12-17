<?php

namespace App\Services\Prospecting;

use App\Filament\Resources\Growth\ProspectingRuns\ProspectingRunResource;
use App\Mail\Growth\ProspectingRunSummaryMail;
use App\Models\ProspectingRun;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the responsible staff that a prospecting run finished: database notification + e-mail summary.
 * Recipients come from the System team's NotificationRouter (event `b2b.report`) when it exists, otherwise
 * from the users holding `prospects.approve`. Internal operational mail → the transactional mailer.
 */
class RunNotifier
{
    public const ROUTER = 'App\\Services\\System\\NotificationRouter';

    public const EVENT = 'b2b.report';

    public function notify(ProspectingRun $run): void
    {
        $users = $this->users();
        $stats = $run->stats ?? [];

        if ($users->isNotEmpty()) {
            $notification = Notification::make()
                ->title((string) __('growth.runs.notification.title'))
                ->body((string) __('growth.runs.notification.body', [
                    'created' => $stats['created'] ?? 0,
                    'scored' => $stats['scored'] ?? 0,
                    'proposals' => ($stats['proposals_ai'] ?? 0) + ($stats['proposals_template'] ?? 0),
                ]))
                ->icon('heroicon-o-magnifying-glass-circle')
                ->success();

            try {
                $notification->actions([
                    Action::make('view')->label((string) __('growth.runs.notification.view'))
                        ->url(ProspectingRunResource::getUrl('view', ['record' => $run])),
                ]);
            } catch (Throwable) {
                // URL generation is not available in every context (e.g. panel not booted in a queue worker).
            }

            $notification->sendToDatabase($users);
        }

        $emails = $users->pluck('email')->filter()->merge($this->extraEmails())
            ->map(fn ($e) => mb_strtolower(trim((string) $e)))->unique()->values();

        $mailer = config('mail.mailers.transactional') ? 'transactional' : null;

        foreach ($emails as $email) {
            try {
                Mail::mailer($mailer)->to($email)->send(new ProspectingRunSummaryMail($run));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @return Collection<int, User>
     */
    public function users(): Collection
    {
        if (class_exists(self::ROUTER)) {
            try {
                $users = app(self::ROUTER)->recipientsFor(self::EVENT);

                return $users instanceof Collection ? $users->filter(fn ($u) => $u instanceof User)->values() : collect();
            } catch (Throwable $e) {
                report($e);
            }
        }

        try {
            return User::query()->where('is_active', true)->permission('prospects.approve')->orderBy('id')->get()->toBase();
        } catch (Throwable) {
            return collect(); // permission not seeded yet
        }
    }

    /**
     * @return array<int, string>
     */
    protected function extraEmails(): array
    {
        if (! class_exists(self::ROUTER) || ! method_exists(self::ROUTER, 'extraEmailsFor')) {
            return [];
        }

        try {
            return (array) app(self::ROUTER)->extraEmailsFor(self::EVENT);
        } catch (Throwable) {
            return [];
        }
    }
}
