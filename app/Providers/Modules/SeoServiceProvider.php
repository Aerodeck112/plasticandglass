<?php

namespace App\Providers\Modules;

use App\Http\Controllers\Seo\ConsentController;
use App\Http\Controllers\Seo\EventController;
use App\Http\Controllers\Seo\LlmsController;
use App\Http\Controllers\Seo\RobotsController;
use App\Http\Controllers\Seo\SitemapController;
use App\Models\Faq;
use App\Models\GalleryAlbum;
use App\Models\Media;
use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\Redirect;
use App\Models\Service;
use App\Services\Seo\Http\CaptureAttribution;
use App\Services\Seo\Http\HandleRedirects;
use App\Services\Seo\LegacyRedirector;
use App\Services\Seo\Schema\JsonLdBuilder;
use App\Services\Seo\SeoService;
use App\Services\Seo\Sitemap\SitemapBuilder;
use App\Services\Seo\Tracking\TrackingConfig;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * SEO, consent & tracking module wiring.
 *
 * Routes are declared in register() on purpose: the module route files (routes/site.php ends with the "/{slug}"
 * CMS catch-all) are loaded while the framework boots, i.e. after every provider's register() – so these routes are
 * always matched first.
 */
class SeoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(JsonLdBuilder::class);
        $this->app->singleton(SeoService::class);
        $this->app->singleton(TrackingConfig::class);
        $this->app->singleton(LegacyRedirector::class);

        $this->registerRoutes();
    }

    public function boot(): void
    {
        /** @var \Illuminate\Foundation\Http\Kernel $kernel */
        $kernel = $this->app->make(Kernel::class);

        // Legacy redirects / 410s run before routing; attribution capture runs inside `web` (after the session starts).
        $kernel->prependMiddleware(HandleRedirects::class);
        $kernel->appendMiddlewareToGroup('web', CaptureAttribution::class);

        // The consent cookie is written by consent.js in the browser (plain JSON, no personal data), so it must not go
        // through cookie encryption – the server reads it to decide whether the banner markup is rendered.
        EncryptCookies::except([TrackingConfig::CONSENT_COOKIE]);

        // Sitemap / llms.txt cache is versioned: any content change bumps the version.
        foreach ([Page::class, Service::class, Post::class, PortfolioItem::class, GalleryAlbum::class, Media::class, Faq::class] as $model) {
            $model::saved(fn () => SitemapBuilder::flush());
            $model::deleted(fn () => SitemapBuilder::flush());
        }

        Redirect::saved(fn () => LegacyRedirector::flush());
        Redirect::deleted(fn () => LegacyRedirector::flush());
    }

    protected function registerRoutes(): void
    {
        Route::middleware('web')->group(function (): void {
            Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('seo.sitemap');
            Route::get('/sitemap-{section}.xml', [SitemapController::class, 'section'])
                ->where('section', '[a-z]+')->name('seo.sitemap.section');
            Route::get('/robots.txt', RobotsController::class)->name('seo.robots');
            Route::get('/llms.txt', LlmsController::class)->name('seo.llms');

            Route::post('/pg/consent', [ConsentController::class, 'store'])->middleware('throttle:12,1')->name('seo.consent.store');
            Route::post('/pg/event', [EventController::class, 'store'])->middleware('throttle:90,1')->name('seo.event.store');
        });
    }
}
