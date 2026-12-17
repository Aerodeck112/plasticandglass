<?php

$providers = [
    App\Providers\AppServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
];

// Module providers are auto-registered: app/Providers/Modules/*ServiceProvider.php
foreach (glob(__DIR__.'/../app/Providers/Modules/*ServiceProvider.php') ?: [] as $file) {
    $providers[] = 'App\\Providers\\Modules\\'.basename($file, '.php');
}

return $providers;
