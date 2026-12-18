<?php

namespace App\Providers\Filament;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Fixed navigation groups (Romanian), in display order. Resources/pages must use exactly these
     * strings in `$navigationGroup`.
     */
    public const NAVIGATION_GROUPS = ['CRM', 'Daune', 'Conținut', 'Creștere', 'Asistent AI', 'SEO', 'Sistem'];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Plastic and Glass')
            ->login()
            ->passwordReset()
            // Profile page (name, e-mail, password + multi-factor management), rendered inside the panel layout.
            ->profile(isSimple: false)
            // Filament built-in MFA: authenticator app (TOTP) with recovery codes.
            // Can be made mandatory at runtime with settings('security.mfa_required').
            ->multiFactorAuthentication(
                [
                    AppAuthentication::make()
                        ->recoverable()
                        ->brandName('Plastic and Glass'),
                ],
                isRequired: fn (): bool => (bool) settings('security.mfa_required', false),
            )
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->globalSearch()
            // Initials avatars are rendered locally – no request (and no staff name) goes to ui-avatars.com.
            ->defaultAvatarProvider(\App\Support\Filament\InitialsAvatarProvider::class)
            ->colors([
                'primary' => Color::Amber,
            ])
            ->navigationGroups(array_map(
                fn (string $label): NavigationGroup => NavigationGroup::make($label),
                self::NAVIGATION_GROUPS,
            ))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                \App\Filament\Pages\Crm\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                \App\Filament\Widgets\CrmKpiWidget::class,
                \App\Filament\Widgets\LeadSourcesChart::class,
                \App\Filament\Widgets\CommercialPerformanceChart::class,
                \App\Filament\Widgets\EmployeeActivityWidget::class,
                \App\Filament\Widgets\MyTasksWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
