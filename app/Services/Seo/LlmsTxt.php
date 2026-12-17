<?php

namespace App\Services\Seo;

use App\Models\Page;
use App\Models\Post;
use App\Models\Service;
use App\Services\Seo\Schema\JsonLd;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * /llms.txt – EXPERIMENTAL. A concise markdown description of the company for AI assistants / answer engines, built
 * strictly from settings and published content. It follows the community "llms.txt" proposal, which is not a standard
 * and is not guaranteed to be read by any crawler; it can be switched off with `seo.llms_txt_enabled`.
 */
class LlmsTxt
{
    public function __construct(protected SeoService $seo) {}

    public function enabled(): bool
    {
        return (bool) settings('seo.llms_txt_enabled', true) && ! $this->seo->indexingDiscouraged();
    }

    public function render(): string
    {
        try {
            $version = (string) Cache::get(Sitemap\SitemapBuilder::CACHE_VERSION_KEY, '0');

            return (string) Cache::remember('seo.llms.'.$version.'.'.md5(SeoUrls::base().json_encode(settings()->group('company'))), 21600, fn (): string => $this->build());
        } catch (Throwable) {
            return $this->build();
        }
    }

    protected function build(): string
    {
        $name = (string) settings('company.name', config('app.name'));
        $lines = ['# '.$name, ''];

        $summary = JsonLd::text((string) (settings('seo.default_meta_description') ?: settings('site.tagline')), 300);

        if ($summary !== null) {
            $lines[] = '> '.$summary;
            $lines[] = '';
        }

        $facts = array_filter([
            'Denumire juridică' => settings('company.legal_name'),
            'Adresă' => implode(', ', array_filter([settings('company.address'), settings('company.city'), settings('company.county')])),
            'Telefon' => settings('company.phone'),
            'E-mail' => settings('company.email'),
            'Site' => SeoUrls::base().'/',
        ]);

        foreach ($facts as $label => $value) {
            $lines[] = '- '.$label.': '.$this->line((string) $value);
        }

        $lines[] = '';

        $services = Service::query()->published()->ordered()->get(['slug', 'title', 'excerpt', 'meta_description', 'robots']);

        if ($services->isNotEmpty()) {
            $lines[] = '## Servicii';
            $lines[] = '';

            foreach ($services as $service) {
                $lines[] = $this->link($service->title, SeoUrls::for($service), $service->excerpt ?: $service->meta_description);
            }

            $lines[] = '';
        }

        $pages = Page::query()->published()->where('is_legal', false)->orderBy('title')->get(['slug', 'title', 'excerpt', 'meta_description', 'robots']);

        if ($pages->isNotEmpty()) {
            $lines[] = '## Informații';
            $lines[] = '';

            foreach ($pages as $page) {
                $lines[] = $this->link($page->title, SeoUrls::for($page), $page->excerpt ?: $page->meta_description);
            }

            $lines[] = '';
        }

        $posts = Post::query()->published()->orderByDesc('published_at')->limit(20)->get(['slug', 'title', 'excerpt', 'meta_description', 'robots']);

        if ($posts->isNotEmpty()) {
            $lines[] = '## Articole';
            $lines[] = '';

            foreach ($posts as $post) {
                $lines[] = $this->link($post->title, SeoUrls::for($post), $post->excerpt ?: $post->meta_description);
            }

            $lines[] = '';
        }

        $legal = Page::query()->published()->where('is_legal', true)->orderBy('title')->get(['slug', 'title']);

        if ($legal->isNotEmpty()) {
            $lines[] = '## Optional';
            $lines[] = '';

            foreach ($legal as $page) {
                $lines[] = $this->link($page->title, SeoUrls::for($page), null);
            }

            $lines[] = '';
        }

        return rtrim(implode("\n", $lines))."\n";
    }

    protected function link(?string $title, ?string $url, ?string $description): string
    {
        $description = JsonLd::text((string) $description, 200);

        return '- ['.$this->line((string) $title).']('.$url.')'.($description !== null ? ': '.$this->line($description) : '');
    }

    protected function line(string $value): string
    {
        return trim(str_replace(['[', ']', "\n", "\r"], ['(', ')', ' ', ' '], $value));
    }
}
