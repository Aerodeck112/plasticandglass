<?php

namespace App\Http\Controllers\Site;

use App\Models\BeforeAfter;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\Media;
use App\Models\PortfolioItem;
use App\Models\Service;
use App\Models\Slide;
use App\Models\Testimonial;
use App\View\Site\Html;
use App\View\Site\SiteData;
use Illuminate\Contracts\View\View;

class HomeController extends SiteController
{
    /** Section keys with a template in resources/views/site/home/sections (see HOME_SECTIONS_CONTRACT.md). */
    public const KEYS = [
        'services', 'insurance', 'interactive', 'before_after', 'workshop', 'process', 'advantages',
        'portfolio', 'fleets', 'reviews', 'faq', 'quick_quote', 'contact_map',
    ];

    public const ANIMATIONS = ['windshield', 'bumper', 'bodywork', 'diagnostic'];

    public function __invoke(SiteData $site): View
    {
        $slides = Slide::query()->active()->ordered()->with(['media', 'mobileMedia', 'service'])->get();

        $sections = HomeSection::query()->visible()->ordered()->whereIn('key', self::KEYS)->get()
            ->unique('key')
            ->map(fn (HomeSection $section) => $this->prepare($section, $site))
            ->filter()
            ->values();

        return view('site.home', ['slides' => $slides, 'sections' => $sections]);
    }

    /**
     * Resolve the data a section needs; null hides the section (nothing to show).
     *
     * @return array{key: string, title: ?string, subtitle: ?string, content: array<string, mixed>, data: array<string, mixed>}|null
     */
    private function prepare(HomeSection $section, SiteData $site): ?array
    {
        $content = (array) ($section->content ?? []);
        $items = Html::items($content['items'] ?? []);
        $limit = fn (int $default, int $max = 12) => max(1, min($max, (int) ($content['limit'] ?? $default)));
        $data = [];

        switch ($section->key) {
            case 'services':
                $services = $site->services();
                $onHome = $services->where('show_on_home', true)->values();
                $data['services'] = $onHome->isNotEmpty() ? $onHome : $services;
                if ($data['services']->isEmpty()) {
                    return null;
                }
                break;

            case 'interactive':
                $wanted = array_values(array_intersect(
                    array_filter((array) ($content['items'] ?? []), 'is_string') ?: self::ANIMATIONS,
                    self::ANIMATIONS,
                )) ?: self::ANIMATIONS;
                $data['animations'] = collect($wanted)->mapWithKeys(fn (string $key) => [
                    $key => $site->services()->first(fn (Service $s) => $s->animation?->value === $key),
                ]);
                break;

            case 'before_after':
                $data['pairs'] = BeforeAfter::query()->published()->ordered()
                    ->whereNotNull('before_media_id')->whereNotNull('after_media_id')
                    ->with(['beforeMedia', 'afterMedia', 'service'])->limit($limit(3, 6))->get();
                break;

            case 'workshop':
                $ids = array_slice(array_values(array_filter(array_map('intval', (array) ($content['media_ids'] ?? [])))), 0, 5);
                $media = $ids === [] ? collect() : Media::query()->whereIn('id', $ids)->get()
                    ->sortBy(fn (Media $m) => array_search($m->id, $ids))->values();
                $data['media'] = $media;
                if ($media->isEmpty() && $items === [] && blank($content['text'] ?? null) && blank($section->subtitle)) {
                    return null;
                }
                break;

            case 'process':
            case 'advantages':
                if ($items === []) {
                    return null;
                }
                break;

            case 'portfolio':
                $data['items'] = PortfolioItem::query()->published()->with(['coverMedia', 'service'])
                    ->orderByDesc('completed_on')->orderByDesc('id')->limit($limit(5, 8))->get();
                if ($data['items']->isEmpty()) {
                    return null;
                }
                break;

            case 'reviews':
                $data['testimonials'] = Testimonial::query()->published()->where('is_verified', true)
                    ->latest('id')->limit($limit(6))->get();
                if ($data['testimonials']->isEmpty()) {
                    return null; // never an empty or invented reviews block
                }
                break;

            case 'quick_quote':
                $data['form'] = $site->partial('forms.partials.quick-quote');
                break;

            case 'faq':
                $data['faqs'] = Faq::query()->published()->whereNull('service_id')->ordered()
                    ->when(filled($content['category'] ?? null), fn ($q) => $q->where('category', $content['category']))
                    ->limit($limit(6))->get();
                if ($data['faqs']->isEmpty()) {
                    return null;
                }
                break;
        }

        return [
            'key' => $section->key,
            'title' => filled($section->title) ? $section->title : null,
            'subtitle' => filled($section->subtitle) ? $section->subtitle : null,
            'content' => $content,
            'items' => $items,
            'data' => $data,
        ];
    }
}
