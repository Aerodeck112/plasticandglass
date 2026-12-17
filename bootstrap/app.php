<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Module route files (see CLAUDE.md, "Layout / module ownership").
            // install/platform first; site.php last because it holds the CMS catch-all.
            foreach (['install', 'platform', 'forms', 'portal', 'crm', 'growth', 'ai', 'site'] as $module) {
                $file = __DIR__."/../routes/{$module}.php";
                if (is_file($file)) {
                    Illuminate\Support\Facades\Route::middleware('web')->group($file);
                }
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
