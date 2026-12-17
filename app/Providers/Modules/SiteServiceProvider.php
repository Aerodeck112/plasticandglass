<?php

namespace App\Providers\Modules;

use App\View\Site\SiteData;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class SiteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SiteData::class);
    }

    public function boot(): void
    {
        // Every public template and layout component gets $site (company data, navigation, cross-module URLs).
        View::composer(['site.*', 'components.site.*', 'errors.404'], function ($view): void {
            $view->with('site', $this->app->make(SiteData::class));
        });
    }
}
