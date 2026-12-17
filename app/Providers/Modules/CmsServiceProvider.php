<?php

namespace App\Providers\Modules;

use App\Enums\PostStatus;
use App\Filament\Resources\Cms\Support\ContentGuards;
use App\Filament\Resources\Cms\Support\Slugger;
use App\Http\Controllers\MediaAttachmentDownloadController;
use App\Models\Faq;
use App\Models\GalleryAlbum;
use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Service;
use App\Models\Testimonial;
use App\Services\Media\Console\ImportMediaCommand;
use App\Services\Media\HtmlSanitizer;
use App\Services\Media\MediaManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Admin CMS wiring: media services, the `media:import` command, the authorised attachment download route and the
 * content guards that must hold on EVERY write path (admin forms, AI drafts, imports, seeders):
 *  - rich text is sanitised before it is stored;
 *  - slugs are generated / normalised / made unique;
 *  - AI generated posts cannot be published without a recorded human reviewer;
 *  - a testimonial cannot be marked as verified without its source and source URL.
 */
class CmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MediaManager::class);

        // YouTube / Google Maps iframes in rich text are OFF unless settings('site.allow_html_embeds') is enabled.
        $this->app->bind(HtmlSanitizer::class, fn (): HtmlSanitizer => new HtmlSanitizer((bool) settings('site.allow_html_embeds', false)));
    }

    public function boot(): void
    {
        $this->commands([ImportMediaCommand::class]);

        Route::middleware('web')
            ->get('admin/cms/attachments/{attachment}/download', MediaAttachmentDownloadController::class)
            ->whereNumber('attachment')
            ->name('cms.attachments.download');

        $this->registerSlugs();
        $this->registerSanitizers();

        Post::saving(fn (Post $post) => ContentGuards::post($post));
        Testimonial::saving(fn (Testimonial $testimonial) => ContentGuards::testimonial($testimonial));
    }

    protected function registerSlugs(): void
    {
        foreach ([Page::class, Service::class, GalleryAlbum::class, PortfolioItem::class, Post::class] as $model) {
            $model::saving(fn ($record) => Slugger::apply($record, 'title'));
        }

        PostCategory::saving(fn (PostCategory $category) => Slugger::apply($category, 'name'));
    }

    protected function registerSanitizers(): void
    {
        $sanitize = function (array $attributes): \Closure {
            return function ($record) use ($attributes): void {
                foreach ($attributes as $attribute) {
                    if ($record->isDirty($attribute) && is_string($record->getAttribute($attribute))) {
                        $record->setAttribute($attribute, app(HtmlSanitizer::class)->sanitize($record->getAttribute($attribute)));
                    }
                }
            };
        };

        Service::saving($sanitize(['body']));
        Post::saving($sanitize(['body']));
        PortfolioItem::saving($sanitize(['body']));
        Faq::saving($sanitize(['answer']));
        Page::saving($sanitize(['body']));

        // Structured page blocks: every "html" value inside a block is sanitised as well.
        Page::saving(function (Page $page): void {
            if ($page->isDirty('blocks') && is_array($page->blocks)) {
                $page->blocks = ContentGuards::sanitizeBlocks($page->blocks);
            }
        });
    }
}
