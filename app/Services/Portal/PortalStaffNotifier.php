<?php

namespace App\Services\Portal;

use App\Mail\Portal\PortalStaffAlertMail;
use App\Models\User;
use App\Notifications\Crm\CrmAlertNotification;
use App\Services\System\NotificationRouter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the back office that a customer did something in the portal (message, upload, reschedule request).
 * Target: the assignee when there is one, otherwise the users configured for the event in Sistem → Notificări.
 * Notifications carry a title and a CRM link only – no customer data travels by e-mail.
 */
class PortalStaffNotifier
{
    public function notify(string $event, ?User $assignee, string $title, ?string $url = null): void
    {
        $users = $assignee && $assignee->is_active ? collect([$assignee]) : $this->routed($event);
        $extra = ! $assignee && class_exists(NotificationRouter::class) ? app(NotificationRouter::class)->extraEmailsFor($event) : [];
        $url ??= url('/admin');

        foreach ($users as $user) {
            try {
                if (class_exists(CrmAlertNotification::class)) {
                    $user->notify(new CrmAlertNotification(title: $title, body: null, url: $url, icon: 'heroicon-o-user-circle', color: 'info', kind: 'portal'));
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        foreach ($users->pluck('email')->merge($extra)->filter()->unique() as $email) {
            try {
                Mail::mailer('transactional')->to($email)->queue(new PortalStaffAlertMail($title, $url));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @return Collection<int, User>
     */
    protected function routed(string $event): Collection
    {
        if (class_exists(NotificationRouter::class)) {
            return app(NotificationRouter::class)->recipientsFor($event);
        }

        return User::query()->active()->permission('leads.view')->get()->toBase();
    }

    public static function adminUrlFor(?object $record): ?string
    {
        $map = [
            \App\Models\Lead::class => 'App\\Filament\\Resources\\Crm\\Leads\\LeadResource',
            \App\Models\Quote::class => 'App\\Filament\\Resources\\Crm\\Quotes\\QuoteResource',
            \App\Models\Appointment::class => 'App\\Filament\\Resources\\Crm\\Appointments\\AppointmentResource',
            \App\Models\Customer::class => 'App\\Filament\\Resources\\Crm\\Customers\\CustomerResource',
        ];

        foreach ($map as $model => $resource) {
            if ($record instanceof $model && class_exists($resource)) {
                try {
                    return $resource::getUrl('view', ['record' => $record], panel: 'admin');
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }
}
