<?php

namespace App\Services\Crm;

use App\Events\LeadCreated;
use App\Mail\Forms\NewLeadNotificationMail;
use App\Models\User;
use App\Notifications\Crm\NewLeadNotification;
use App\Services\System\NotificationRouter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * The one place that tells staff about a new lead (listener of App\Events\LeadCreated), whatever its source:
 *
 *  - in-app: exactly one database notification per recipient (NewLeadNotification, Filament notification centre);
 *  - e-mail: exactly one staff e-mail per address. Public forms send their own, richer e-mail from
 *    LeadIntakeService (form name, duplicate warning) and dispatch the event with `emailStaff: false`; leads typed in
 *    by staff in the panel need no e-mail either. Every other source (AI chat, REST API …) is e-mailed from here.
 *
 * Recipients come from Sistem → Setări → Notificări (NotificationRouter, event `lead.created`); e-mails also go to the
 * extra addresses configured there and to `mail.notifications_to`.
 */
class NewLeadStaffNotifier
{
    public const EVENT = 'lead.created';

    public function __construct(protected NotificationRouter $router) {}

    public function handle(LeadCreated $event): void
    {
        $lead = $event->lead;

        // The user who created the lead (panel / API token) is not told about their own action.
        $users = $this->router->recipientsFor(self::EVENT)
            ->reject(fn (User $user): bool => auth()->id() !== null && (int) $user->getKey() === (int) auth()->id())
            ->filter(fn (User $user): bool => $user->can('leads.view'))
            ->values();

        Notification::send($users, new NewLeadNotification($lead));

        if (! $event->emailStaff) {
            return;
        }

        try {
            $source = (string) ($lead->source ?: 'manual');
            $label = __('crm.lead_sources.'.$source);
            $label = $label === 'crm.lead_sources.'.$source ? $source : $label;

            foreach ($this->emailRecipients() as $email) {
                Mail::mailer('transactional')->to($email)->queue(new NewLeadNotificationMail(
                    $lead,
                    (string) $lead->reference,
                    $label,
                    [],
                    __('crm.notifications.new_lead_email_intro', ['source' => $label]),
                ));
            }
        } catch (Throwable $e) {
            report($e); // a mail problem must never lose the lead
        }
    }

    /**
     * Same address list the public forms use: routed users + extra addresses + `mail.notifications_to`.
     *
     * @return array<int, string>
     */
    public function emailRecipients(): array
    {
        /** @var Collection<int, string> $emails */
        $emails = $this->router->recipientsFor(self::EVENT)->pluck('email')->merge($this->router->extraEmailsFor(self::EVENT));

        foreach (preg_split('/[\s,;]+/', (string) settings('mail.notifications_to', '')) ?: [] as $extra) {
            $emails->push($extra);
        }

        return $emails
            ->map(fn ($email) => mb_strtolower(trim((string) $email)))
            ->filter(fn (string $email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()->values()->all();
    }
}
