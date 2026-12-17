<?php

namespace App\Services\System;

use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * Who gets notified about what (Sistem → Setări → Notificări).
 *
 * Settings (group `notifications`), per event:
 *   notifications.<event>_roles   = ['admin', 'reception', …]   (role slugs)
 *   notifications.<event>_emails  = ['office@…', …]              (extra addresses, not necessarily users)
 *
 * Other modules:
 *   app(NotificationRouter::class)->recipientsFor('lead.created')   → Collection<User> (active users only)
 *   app(NotificationRouter::class)->extraEmailsFor('lead.created') → array<int, string>
 *
 * Until an event is configured, DEFAULT_ROLES applies (super-admin + admin always sensible; nothing is e-mailed
 * to addresses nobody entered).
 */
class NotificationRouter
{
    /** Known events => Romanian label key suffix (lang/ro/system.php → notifications.events.*). */
    public const EVENTS = [
        'lead.created',
        'form.submitted',
        'claim.created',
        'quote.accepted',
        'quote.rejected',
        'appointment.requested',
        'portal.document_uploaded',
        'b2b.report',
        'ai.handoff_requested',
        'gdpr.request',
        'backup.failed',
        'update.available',
        'security.lockout',
    ];

    /** Role slugs notified while the administrator has not configured the event. */
    public const DEFAULT_ROLES = [
        'lead.created' => ['admin', 'service-manager', 'reception'],
        'form.submitted' => ['admin', 'reception'],
        'claim.created' => ['admin', 'service-manager', 'claims-consultant'],
        'quote.accepted' => ['admin', 'service-manager', 'reception'],
        'quote.rejected' => ['admin', 'service-manager'],
        'appointment.requested' => ['admin', 'reception'],
        'portal.document_uploaded' => ['admin', 'claims-consultant'],
        'b2b.report' => ['admin', 'b2b-agent'],
        'ai.handoff_requested' => ['admin', 'reception'],
        'gdpr.request' => ['admin'],
        'backup.failed' => ['super-admin', 'admin'],
        'update.available' => ['super-admin'],
        'security.lockout' => ['super-admin', 'admin'],
    ];

    public function __construct(protected Settings $settings) {}

    public static function settingKey(string $event, string $suffix): string
    {
        return 'notifications.'.str_replace('.', '__', $event).'_'.$suffix;
    }

    public static function label(string $event): string
    {
        $key = 'system.notifications.events.'.str_replace('.', '__', $event);
        $label = __($key);

        return $label === $key ? $event : (string) $label;
    }

    /**
     * Role slugs configured (or defaulted) for the event.
     *
     * @return array<int, string>
     */
    public function rolesFor(string $event): array
    {
        $key = self::settingKey($event, 'roles');

        if ($this->settings->exists($key)) {
            return array_values(array_filter((array) $this->settings->get($key, []), 'is_string'));
        }

        return self::DEFAULT_ROLES[$event] ?? [Role::SUPER_ADMIN, 'admin'];
    }

    /**
     * Active back-office users that must be notified about the event.
     *
     * @return Collection<int, User>
     */
    public function recipientsFor(string $event): Collection
    {
        $roles = $this->rolesFor($event);

        if ($roles === []) {
            return new Collection;
        }

        return User::query()
            ->active()
            ->whereHas('roles', fn ($query) => $query->whereIn('name', $roles))
            ->orderBy('id')
            ->get()
            ->values()
            ->toBase();
    }

    /**
     * Additional plain e-mail addresses for the event (validated, lower-cased, unique).
     *
     * @return array<int, string>
     */
    public function extraEmailsFor(string $event): array
    {
        $emails = (array) $this->settings->get(self::settingKey($event, 'emails'), []);

        $clean = [];

        foreach ($emails as $email) {
            $email = mb_strtolower(trim((string) $email));

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $clean[$email] = $email;
            }
        }

        return array_values($clean);
    }
}
