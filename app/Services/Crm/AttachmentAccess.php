<?php

namespace App\Services\Crm;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Central authorisation for private files: every download / thumbnail / upload re-checks the permission of the
 * module that owns the record the file is attached to, and that the owning record still exists.
 */
class AttachmentAccess
{
    /** morph alias => permission module */
    public const MODULES = [
        'lead' => 'leads',
        'customer' => 'customers',
        'vehicle' => 'vehicles',
        'quote' => 'quotes',
        'claim' => 'claims',
        'work_order' => 'work_orders',
    ];

    public static function moduleFor(Model|string|null $owner): ?string
    {
        $alias = $owner instanceof Model ? $owner->getMorphClass() : $owner;

        return self::MODULES[(string) $alias] ?? null;
    }

    public static function canView(?User $user, Attachment $attachment): bool
    {
        $module = self::moduleFor($attachment->attachable_type);

        if (! $user || ! $module || ! $user->can($module.'.view')) {
            return false;
        }

        // The owning record must still exist (soft-deleted owners hide their files).
        return $attachment->attachable()->exists();
    }

    public static function canViewOwner(?User $user, Model $owner): bool
    {
        $module = self::moduleFor($owner);

        return $user !== null && $module !== null && $user->can($module.'.view');
    }

    public static function canManage(?User $user, Model $owner): bool
    {
        $module = self::moduleFor($owner);

        return $user !== null && $module !== null && $user->can($module.'.update');
    }
}
