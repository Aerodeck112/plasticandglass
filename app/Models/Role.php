<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * spatie/laravel-permission role with a Romanian display `label` (the `name` is a stable slug, e.g. "service-manager").
 *
 * Table: `roles`
 */
class Role extends SpatieRole
{
    public const SUPER_ADMIN = 'super-admin';

    public function getDisplayNameAttribute(): string
    {
        return $this->label ?: $this->name;
    }
}
