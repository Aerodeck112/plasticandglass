<?php

namespace App\Support;

/**
 * Single source of truth for the RBAC catalogue (permission names + default role matrix).
 * Used by Database\Seeders\RolesAndPermissionsSeeder and by the roles/permissions admin UI.
 *
 * Naming: "<module>.<action>", guard "web". Every module except `admin` has view/create/update/delete;
 * extra ("special") actions are listed in SPECIAL.
 */
class Permissions
{
    public const GUARD = 'web';

    public const ACCESS = 'admin.access';

    public const CRUD = ['view', 'create', 'update', 'delete'];

    public const MODULES = [
        'dashboard', 'leads', 'customers', 'vehicles', 'quotes', 'appointments', 'work_orders', 'claims',
        'pages', 'services', 'menus', 'slides', 'banners', 'forms', 'gallery', 'portfolio', 'before_after', 'blog', 'faqs', 'media', 'testimonials',
        'prospects', 'email_marketing', 'ai_assistant', 'ai_knowledge', 'seo', 'redirects', 'analytics',
        'users', 'roles', 'notifications', 'backups', 'updates', 'audit_log', 'settings', 'gdpr',
    ];

    public const SPECIAL = [
        'leads.assign',
        'quotes.send',
        'quotes.approve_discount',
        'claims.export',
        'prospects.approve',
        'email_marketing.approve',
        'email_marketing.send',
        'backups.restore',
        'updates.install',
        'settings.manage',
        'gdpr.process',
    ];

    /** Role slug => Romanian label. */
    public const ROLES = [
        'super-admin' => 'Super Administrator',
        'admin' => 'Administrator',
        'service-manager' => 'Manager service',
        'reception' => 'Recepție',
        'claims-consultant' => 'Consultant daune',
        'workshop-lead' => 'Responsabil atelier',
        'marketing' => 'Marketing',
        'b2b-agent' => 'Agent comercial B2B',
        'limited' => 'Utilizator cu acces limitat',
    ];

    /** Content (CMS) modules, handy for role definitions. */
    public const CMS_MODULES = ['pages', 'services', 'menus', 'slides', 'banners', 'forms', 'gallery', 'portfolio', 'before_after', 'blog', 'faqs', 'media', 'testimonials'];

    /**
     * Every permission name.
     *
     * @return array<int, string>
     */
    public static function all(): array
    {
        $names = [self::ACCESS];

        foreach (self::MODULES as $module) {
            foreach (self::CRUD as $action) {
                $names[] = $module.'.'.$action;
            }
        }

        return array_values(array_unique(array_merge($names, self::SPECIAL)));
    }

    /**
     * Default (least-privilege) permission set per role.
     *
     * @return array<string, array<int, string>>
     */
    public static function roleMatrix(): array
    {
        $base = [self::ACCESS, 'dashboard.view', 'notifications.view'];

        return [
            'super-admin' => self::all(),

            // Everything except the platform-critical operations reserved for the super administrator.
            'admin' => array_values(array_diff(self::all(), ['updates.install', 'backups.restore'])),

            'service-manager' => array_merge(
                $base,
                self::crud(['leads', 'customers', 'vehicles', 'quotes', 'appointments', 'work_orders', 'claims']),
                ['leads.assign', 'quotes.send', 'quotes.approve_discount', 'claims.export'],
                self::only(['services', 'faqs', 'testimonials', 'portfolio', 'before_after', 'analytics', 'users', 'gdpr', 'ai_assistant'], ['view']),
                self::only(['media'], ['view', 'create']),
            ),

            'reception' => array_merge(
                $base,
                self::only(['leads', 'customers', 'vehicles', 'quotes'], ['view', 'create', 'update']),
                self::crud(['appointments']),
                ['quotes.send'],
                self::only(['claims'], ['view', 'create']),
                self::only(['work_orders', 'services', 'ai_assistant'], ['view']),
            ),

            'claims-consultant' => array_merge(
                $base,
                self::only(['claims', 'customers', 'vehicles', 'quotes', 'appointments'], ['view', 'create', 'update']),
                ['claims.export', 'quotes.send'],
                self::only(['leads'], ['view', 'update']),
                self::only(['work_orders', 'services', 'ai_assistant'], ['view']),
            ),

            'workshop-lead' => array_merge(
                $base,
                self::only(['work_orders', 'appointments'], ['view', 'create', 'update']),
                self::only(['vehicles'], ['view', 'update']),
                self::only(['customers', 'leads', 'quotes', 'claims', 'services'], ['view']),
            ),

            'marketing' => array_merge(
                $base,
                self::crud(self::CMS_MODULES),
                self::crud(['seo', 'redirects']),
                self::only(['email_marketing', 'ai_knowledge'], ['view', 'create', 'update']),
                self::only(['analytics', 'ai_assistant'], ['view']),
            ),

            'b2b-agent' => array_merge(
                $base,
                self::only(['prospects', 'leads', 'customers', 'quotes', 'email_marketing'], ['view', 'create', 'update']),
                self::only(['vehicles', 'services', 'ai_assistant'], ['view']),
            ),

            'limited' => $base,
        ];
    }

    /**
     * Romanian label for a permission name, e.g. "Solicitări: vizualizare".
     */
    public static function label(string $permission): string
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, '');

        $moduleLabel = __('permissions.modules.'.$module);
        $actionLabel = __('permissions.actions.'.$action);

        return $moduleLabel.': '.$actionLabel;
    }

    /**
     * Permissions grouped by module: ['leads' => ['leads.view', …], …].
     *
     * @return array<string, array<int, string>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::all() as $name) {
            $groups[explode('.', $name, 2)[0]][] = $name;
        }

        return $groups;
    }

    /**
     * @param  array<int, string>  $modules
     * @return array<int, string>
     */
    protected static function crud(array $modules): array
    {
        return self::only($modules, self::CRUD);
    }

    /**
     * @param  array<int, string>  $modules
     * @param  array<int, string>  $actions
     * @return array<int, string>
     */
    protected static function only(array $modules, array $actions): array
    {
        $names = [];

        foreach ($modules as $module) {
            foreach ($actions as $action) {
                $names[] = $module.'.'.$action;
            }
        }

        return $names;
    }
}
