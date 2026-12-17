<?php

namespace App\Providers\Modules;

use App\Events\LeadCreated;
use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Shared\AttachmentsPanel;
use App\Models\Claim;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use App\Notifications\Crm\CrmAlertNotification;
use App\Notifications\Crm\NewLeadNotification;
use App\Services\Ai\AiManager;
use App\Services\Crm\Api\AuthenticateApiToken;
use App\Services\Crm\Console\ClaimsDeadlineAlertsCommand;
use App\Services\Crm\Console\ExpireQuotesCommand;
use App\Services\Crm\Console\SendAppointmentRemindersCommand;
use App\Services\Crm\DocumentExtraction\AiVisionExtractor;
use App\Services\Crm\DocumentExtraction\ExtractorInterface;
use App\Services\Crm\DocumentExtraction\NullExtractor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * CRM module wiring: document extraction binding, console commands, notifications, API middleware and rate limits.
 */
class CrmServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // OCR / AI extraction: the AI vision extractor when the AI module is configured, otherwise a no-op extractor.
        $this->app->bind(ExtractorInterface::class, function ($app): ExtractorInterface {
            if (class_exists(AiManager::class)) {
                $ai = rescue(fn () => $app->make(AiManager::class), null, false);

                if ($ai && rescue(fn () => $ai->isConfigured(), false, false)) {
                    return new AiVisionExtractor($ai);
                }
            }

            return new NullExtractor;
        });
    }

    public function boot(): void
    {
        $this->commands([
            ExpireQuotesCommand::class,
            SendAppointmentRemindersCommand::class,
            ClaimsDeadlineAlertsCommand::class,
        ]);

        $this->app->make(Router::class)->aliasMiddleware('crm.api', AuthenticateApiToken::class);

        RateLimiter::for('crm-api', fn (Request $request) => Limit::perMinute(120)->by('crm-api:'.($request->user()?->getKey() ?: $request->ip())));
        RateLimiter::for('crm-public-quote', fn (Request $request) => Limit::perMinute(30)->by('crm-quote:'.$request->ip()));

        Livewire::component('crm.attachments-panel', AttachmentsPanel::class);

        $this->registerNotifications();
    }

    protected function registerNotifications(): void
    {
        // New lead → everybody who may see leads (the assignee gets the assignment notification as well).
        Event::listen(LeadCreated::class, function (LeadCreated $event): void {
            $users = User::query()->active()->permission('leads.view')
                ->when(auth()->id(), fn ($q, $id) => $q->whereKeyNot($id))
                ->get();

            Notification::send($users, new NewLeadNotification($event->lead));
        });

        // Assignment notifications (lead / task / claim), never to the user who made the change.
        $notifyAssignee = function (Model $model, string $title, ?string $body, ?string $url, string $kind): void {
            if (! $model->assigned_to || ! ($model->wasRecentlyCreated || $model->wasChanged('assigned_to')) || (int) $model->assigned_to === (int) auth()->id()) {
                return;
            }

            User::query()->find($model->assigned_to)?->notify(new CrmAlertNotification(
                title: $title, body: $body, url: $url, icon: 'heroicon-o-user-plus', color: 'info', kind: $kind,
            ));
        };

        Lead::saved(fn (Lead $lead) => $notifyAssignee(
            $lead,
            __('crm.notifications.lead_assigned_title', ['reference' => $lead->reference]),
            $lead->title,
            LeadResource::getUrl('view', ['record' => $lead], panel: 'admin'),
            'lead_assigned',
        ));

        Claim::saved(fn (Claim $claim) => $notifyAssignee(
            $claim,
            __('crm.notifications.claim_assigned_title', ['number' => $claim->number]),
            $claim->insurer_display_name,
            ClaimResource::getUrl('view', ['record' => $claim], panel: 'admin'),
            'claim_assigned',
        ));

        Task::saved(fn (Task $task) => $notifyAssignee(
            $task,
            __('crm.notifications.task_assigned_title'),
            $task->title.($task->due_at ? ' – '.$task->due_at->format('d.m.Y H:i') : ''),
            \App\Filament\Pages\Crm\MyTasks::getUrl(panel: 'admin'),
            'task_assigned',
        ));
    }
}
