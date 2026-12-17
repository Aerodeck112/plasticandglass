<?php

namespace App\Providers\Modules;

use App\Models\Role;
use App\Models\User;
use App\Support\Schema\SeoColumns;
use App\Support\Settings;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Core module wiring: settings service, RBAC super-admin bypass, morph map, schema macros.
 */
class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
    }

    public function boot(): void
    {
        // `super-admin` bypasses every permission check (policies and Gate abilities alike).
        Gate::before(function ($user, string $ability) {
            return method_exists($user, 'hasRole') && rescue(fn () => $user->hasRole(Role::SUPER_ADMIN), false, false) ? true : null;
        });

        // Stable, class-name independent morph types ("lead", "customer", …) for every polymorphic column.
        Relation::morphMap(self::morphMap());

        // $table->seoColumns() – same as App\Support\Schema\SeoColumns::add($table).
        Blueprint::macro('seoColumns', function (): void {
            /** @var Blueprint $this */
            SeoColumns::add($this);
        });

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
                audit('auth.login', $event->user);
            }
        });
    }

    /**
     * alias => model class for every model in app/Models ("work_order" => App\Models\WorkOrder).
     *
     * @return array<string, class-string>
     */
    public static function morphMap(): array
    {
        $map = [];

        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = basename($file, '.php');
            $map[Str::snake($class)] = 'App\\Models\\'.$class;
        }

        return $map;
    }
}
