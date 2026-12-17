<?php

namespace App\Providers\Modules;

use App\Services\Ai\AiManager;
use App\Services\Ai\AiSettings;
use App\Services\Ai\Usage\BudgetGuard;
use Illuminate\Support\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AiSettings::class);
        $this->app->singleton(BudgetGuard::class);
        $this->app->singleton(AiManager::class);
    }
}
