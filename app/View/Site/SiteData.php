<?php

namespace App\View\Site;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Read-only data shared by the public layout: company details (only filled values), navigation, footer menus.
 * Registered as a scoped singleton (one instance per request) by SiteServiceProvider.
 */
class SiteData
{
    /** @var array<string, mixed> */
    private array $memo = [];

    /**
     * Filled company setting or null – templates must hide null values.
     */
    public function company(string $key): mixed
    {
        $value = settings('company.'.$key);

        if (is_string($value)) {
            $value = trim($value);
        }

        return blank($value) ? null : $value;
    }

    public function name(): string
    {
        return (string) ($this->company('name') ?: config('app.name'));
    }

    public function tagline(): ?string
    {
        $value = settings('site.tagline');

        return filled($value) ? (string) $value : null;
    }

    /**
     * tel: href for a phone setting (digits and leading + only), or null.
     */
    public function telHref(string $key = 'phone'): ?string
    {
        $phone = $this->company($key);
        if (! is_string($phone)) {
            return null;
        }

        $clean = preg_replace('/(?!^\+)[^\d]/', '', $phone);

        return strlen((string) $clean) >= 6 ? 'tel:'.$clean : null;
    }

    public function whatsappHref(): ?string
    {
        $number = $this->company('whatsapp');
        if (! is_string($number)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $number);
        if (strlen((string) $digits) < 8) {
            return null;
        }
        // Romanian national format 07xx… → 407xx…
        if (str_starts_with($digits, '0') && ! str_starts_with($digits, '00')) {
            $digits = '4'.$digits;
        }

        return 'https://wa.me/'.ltrim($digits, '0');
    }

    public function mailHref(): ?string
    {
        $email = $this->company('email');

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$email : null;
    }

    /**
     * One-line postal address assembled from the filled parts, or null.
     */
    public function addressLine(): ?string
    {
        $parts = array_filter([
            $this->company('address'),
            trim(implode(' ', array_filter([$this->company('postal_code'), $this->company('city')]))),
            $this->company('county'),
        ]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * Opening hours normalised to rows of [days, hours]; a free-text value becomes rows with only "days".
     *
     * @return list<array{days: string, hours: ?string}>
     */
    public function schedule(): array
    {
        $raw = $this->company('schedule');
        if ($raw === null) {
            return [];
        }

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            } else {
                return array_values(array_map(
                    fn (string $line) => ['days' => trim($line), 'hours' => null],
                    array_filter(preg_split('/\R/', $raw) ?: [], fn ($line) => trim($line) !== ''),
                ));
            }
        }

        $rows = [];
        foreach ((array) $raw as $key => $value) {
            if (is_array($value)) {
                $days = $value['days'] ?? $value['day'] ?? $value['label'] ?? (is_string($key) ? $key : null);
                $hours = $value['hours'] ?? $value['value'] ?? null;
                if ($hours === null && isset($value['open'], $value['close'])) {
                    $hours = $value['open'].'–'.$value['close'];
                }
                if (! empty($value['closed'])) {
                    $hours = __('site.contact.closed');
                }
            } else {
                $days = is_string($key) ? $key : $value;
                $hours = is_string($key) ? $value : null;
            }
            if (filled($days)) {
                $rows[] = ['days' => (string) $days, 'hours' => filled($hours) ? (string) $hours : null];
            }
        }

        // Merge runs of consecutive days with identical hours: "Luni–Vineri 08:00–17:00".
        $merged = [];
        foreach ($rows as $row) {
            $last = count($merged) - 1;
            if ($last >= 0 && $row['hours'] !== null && $merged[$last]['hours'] === $row['hours']) {
                $merged[$last]['last'] = $row['days'];
            } else {
                $merged[] = $row + ['last' => null];
            }
        }

        return array_map(fn (array $row) => [
            'days' => $row['last'] ? $row['days'].'–'.$row['last'] : $row['days'],
            'hours' => $row['hours'],
        ], $merged);
    }

    /**
     * Founding year / whole years of activity derived from company.founded_on (null when unset or invalid).
     *
     * @return array{year: int, years: int}|null
     */
    public function founded(): ?array
    {
        $value = $this->company('founded_on');
        if (! is_string($value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }

        if ($date->isFuture()) {
            return null;
        }

        return ['year' => $date->year, 'years' => (int) $date->diffInYears(now())];
    }

    /**
     * "24 de ani de activitate" – Romanian plural rule ("de" from 20 upwards), null when founded_on is unset.
     */
    public function yearsLabel(): ?string
    {
        $founded = $this->founded();
        if ($founded === null || $founded['years'] < 1) {
            return null;
        }

        $n = $founded['years'];
        $key = $n === 1 ? 'site.years.one' : (($n % 100 === 0 || $n % 100 >= 20) ? 'site.years.many' : 'site.years.few');

        return __($key, ['n' => $n]);
    }

    /**
     * Caption placed next to the big years figure: "de ani de activitate, din 2002" (number shown separately).
     */
    public function yearsCaption(): ?string
    {
        $founded = $this->founded();
        if ($founded === null || $founded['years'] < 1) {
            return null;
        }

        $n = $founded['years'];
        $key = $n === 1 ? 'one' : (($n % 100 === 0 || $n % 100 >= 20) ? 'many' : 'few');

        return __('site.about.years_caption.'.$key, ['year' => $founded['year']]);
    }

    /**
     * @return array<string, string> network => url
     */
    public function socials(): array
    {
        $out = [];
        foreach (['facebook', 'instagram', 'youtube', 'tiktok'] as $network) {
            $url = $this->company($network.'_url');
            if (is_string($url) && preg_match('#^https?://#i', $url)) {
                $out[$network] = $url;
            }
        }

        return $out;
    }

    /**
     * Safe absolute http(s) URL from a company setting, or null.
     */
    public function url(string $key): ?string
    {
        $url = $this->company($key);

        return is_string($url) && preg_match('#^https://#i', $url) ? $url : null;
    }

    /**
     * URL of a route owned by another module, or null when that module has not registered it.
     *
     * @param  array<string, mixed>  $params
     */
    public function routeIf(string $name, array $params = []): ?string
    {
        return Route::has($name) ? route($name, $params) : null;
    }

    /**
     * Pre-render a partial owned by another module (forms). Must be called from a controller, BEFORE the page view starts
     * rendering: a failing partial is reported and null is returned, so the page shows its fallback instead of a 500.
     */
    public function partial(string $name, array $data = []): ?\Illuminate\Support\HtmlString
    {
        if (! view()->exists($name)) {
            return null;
        }

        try {
            return new \Illuminate\Support\HtmlString(view($name, $data)->render());
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public function quoteUrl(?Service $service = null): string
    {
        return $this->routeIf('forms.quote', $service ? ['serviciu' => $service->slug] : [])
            ?? route('site.contact');
    }

    public function claimUrl(): string
    {
        return $this->routeIf('forms.claim') ?? route('site.insurance');
    }

    public function appointmentUrl(): ?string
    {
        return $this->routeIf('forms.appointment');
    }

    /**
     * Currently active banners (CMS → Bannere) for a placement, in display order. One query per request.
     *
     * @return Collection<int, \App\Models\Banner>
     */
    public function banners(string $placement): Collection
    {
        if (! isset($this->memo['banners'])) {
            try {
                $this->memo['banners'] = \App\Models\Banner::query()->current()->ordered()->with('media')->get()->groupBy('placement');
            } catch (Throwable) {
                $this->memo['banners'] = collect();
            }
        }

        return $this->memo['banners']->get($placement, collect())->values();
    }

    /**
     * Main navigation: Menu "main" when it has visible items, otherwise a default built from published content.
     *
     * @return list<array{label: string, url: string, target: string, children: list<array{label: string, url: string, target: string}>}>
     */
    public function mainNav(): array
    {
        return $this->memo['main'] ??= $this->menu('main') ?: $this->defaultNav();
    }

    /**
     * @return list<array{label: string, url: string, target: string, children: list<array<string, string>>}>
     */
    public function menu(string $key): array
    {
        if (array_key_exists('menu:'.$key, $this->memo)) {
            return $this->memo['menu:'.$key];
        }

        $items = [];
        try {
            $menu = Menu::query()->where('key', $key)->first();
            if ($menu) {
                $rows = $menu->items()->where('is_visible', true)
                    ->with(['linkable', 'children' => fn ($q) => $q->where('is_visible', true)->with('linkable')])
                    ->get();
                foreach ($rows as $row) {
                    $item = $this->menuItem($row);
                    if ($item === null) {
                        continue;
                    }
                    $item['children'] = $row->children
                        ->map(fn (MenuItem $child) => $this->menuItem($child))
                        ->filter()->values()->all();
                    $items[] = $item;
                }
            }
        } catch (Throwable) {
            $items = []; // tables not migrated yet (installer) – the layout must still render
        }

        return $this->memo['menu:'.$key] = $items;
    }

    /**
     * @return array{label: string, url: string, target: string, children: list<mixed>}|null
     */
    private function menuItem(MenuItem $item): ?array
    {
        $url = filled($item->url) ? (string) $item->url : $this->linkableUrl($item);
        if ($url === null || blank($item->label)) {
            return null;
        }
        if (! preg_match('#^(https?://|/|\#|mailto:|tel:)#i', $url)) {
            $url = '/'.ltrim($url, '/');
        }

        return [
            'label' => (string) $item->label,
            'url' => $url,
            'target' => $item->target === '_blank' ? '_blank' : '_self',
            'external' => (bool) preg_match('#^https?://#i', $url) && ! str_starts_with($url, url('/')),
            'children' => [],
        ];
    }

    private function linkableUrl(MenuItem $item): ?string
    {
        $model = $item->linkable;

        return $model ? self::urlFor($model) : null;
    }

    /**
     * Public URL of a content model (null when it is not publicly reachable).
     */
    public static function urlFor(object $model): ?string
    {
        return match (true) {
            $model instanceof Service => route('site.services.show', $model->slug),
            $model instanceof \App\Models\Post => route('site.blog.show', $model->slug),
            $model instanceof \App\Models\PortfolioItem => route('site.portfolio.show', $model->slug),
            $model instanceof \App\Models\Page => self::pageUrl($model->slug),
            default => null,
        };
    }

    /** Slugs of CMS pages that have a dedicated route/template. */
    public const PAGE_ROUTES = [
        'despre-noi' => 'site.about',
        'reparatii-prin-asigurare' => 'site.insurance',
        'dosare-de-dauna' => 'site.claims',
        'solutii-pentru-companii' => 'site.business',
        'flote-auto' => 'site.fleets',
    ];

    public static function pageUrl(string $slug): string
    {
        return isset(self::PAGE_ROUTES[$slug]) ? route(self::PAGE_ROUTES[$slug]) : route('site.page', $slug);
    }

    /**
     * @return Collection<int, Service>
     */
    public function services(): Collection
    {
        if (! isset($this->memo['services'])) {
            try {
                $this->memo['services'] = Service::query()->published()->ordered()->get();
            } catch (Throwable) {
                $this->memo['services'] = new Collection;
            }
        }

        return $this->memo['services'];
    }

    /**
     * Slugs of the published CMS pages among the given ones (one query, memoised).
     *
     * @return list<string>
     */
    public function publishedPageSlugs(): array
    {
        if (! isset($this->memo['pages'])) {
            try {
                $this->memo['pages'] = \App\Models\Page::query()->published()->pluck('title', 'slug')->all();
            } catch (Throwable) {
                $this->memo['pages'] = [];
            }
        }

        return array_keys($this->memo['pages']);
    }

    public function pageTitle(string $slug): ?string
    {
        $this->publishedPageSlugs();

        return $this->memo['pages'][$slug] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function defaultNav(): array
    {
        $link = fn (string $label, string $url, array $children = []) => [
            'label' => $label, 'url' => $url, 'target' => '_self', 'external' => false, 'children' => $children,
        ];
        $pages = $this->publishedPageSlugs();
        $has = fn (string $slug) => in_array($slug, $pages, true);

        $nav = [];
        $services = $this->services();
        if ($services->isNotEmpty()) {
            $nav[] = $link(__('site.nav.services'), route('site.services.index'), $services->take(10)->map(
                fn (Service $s) => $link($s->short_title ?: $s->title, route('site.services.show', $s->slug)),
            )->all());
        }

        $insurance = array_values(array_filter([
            $has('reparatii-prin-asigurare') ? $link(__('site.nav.insurance'), route('site.insurance')) : null,
            $has('dosare-de-dauna') ? $link(__('site.nav.claims'), route('site.claims')) : null,
        ]));
        if ($insurance !== []) {
            $first = array_shift($insurance);
            $first['children'] = $insurance === [] ? [] : array_merge([$link($first['label'], $first['url'])], $insurance);
            $nav[] = $first;
        }

        $business = array_values(array_filter([
            $has('solutii-pentru-companii') ? $link(__('site.nav.business'), route('site.business')) : null,
            $has('flote-auto') ? $link(__('site.nav.fleets'), route('site.fleets')) : null,
        ]));
        if ($business !== []) {
            $first = array_shift($business);
            $first['children'] = $business === [] ? [] : array_merge([$link($first['label'], $first['url'])], $business);
            $nav[] = $first;
        }

        $nav[] = $link(__('site.nav.work'), route('site.portfolio.index'), [
            $link(__('site.nav.portfolio'), route('site.portfolio.index')),
            $link(__('site.nav.before_after'), route('site.before-after')),
            $link(__('site.nav.gallery'), route('site.gallery')),
        ]);
        if ($has('despre-noi')) {
            $nav[] = $link(__('site.nav.about'), route('site.about'));
        }
        $nav[] = $link(__('site.nav.contact'), route('site.contact'));

        return $nav;
    }

    /**
     * Footer columns: CMS menus footer-1 / footer-2 when filled, otherwise defaults from published content.
     *
     * @return list<array{title: string, items: list<array<string, mixed>>}>
     */
    public function footerColumns(): array
    {
        $link = fn (string $label, string $url) => ['label' => $label, 'url' => $url, 'target' => '_self', 'external' => false];
        $pages = $this->publishedPageSlugs();
        $has = fn (string $slug) => in_array($slug, $pages, true);

        $one = $this->menu('footer-1') ?: $this->services()->take(8)->map(
            fn (Service $s) => $link($s->short_title ?: $s->title, route('site.services.show', $s->slug)),
        )->all();

        $two = $this->menu('footer-2') ?: array_values(array_filter([
            $has('despre-noi') ? $link(__('site.nav.about'), route('site.about')) : null,
            $has('reparatii-prin-asigurare') ? $link(__('site.nav.insurance'), route('site.insurance')) : null,
            $has('dosare-de-dauna') ? $link(__('site.nav.claims'), route('site.claims')) : null,
            $has('solutii-pentru-companii') ? $link(__('site.nav.business'), route('site.business')) : null,
            $has('flote-auto') ? $link(__('site.nav.fleets'), route('site.fleets')) : null,
            $link(__('site.nav.portfolio'), route('site.portfolio.index')),
            $link(__('site.nav.before_after'), route('site.before-after')),
            $link(__('site.nav.gallery'), route('site.gallery')),
            $link(__('site.nav.blog'), route('site.blog.index')),
            $link(__('site.nav.faq'), route('site.faq')),
            $link(__('site.nav.contact'), route('site.contact')),
        ]));

        return array_values(array_filter([
            $one === [] ? null : ['title' => __('site.footer.services'), 'items' => $one],
            $two === [] ? null : ['title' => __('site.footer.explore'), 'items' => $two],
        ]));
    }

    /**
     * Legal links: menu footer-legal when filled, otherwise every published legal page.
     *
     * @return list<array<string, mixed>>
     */
    public function legalLinks(): array
    {
        $menu = $this->menu('footer-legal');
        if ($menu !== []) {
            return $menu;
        }

        try {
            return \App\Models\Page::query()->published()->legal()->orderBy('title')->get()
                ->map(fn ($page) => [
                    'label' => (string) $page->title, 'url' => self::pageUrl($page->slug), 'target' => '_self', 'external' => false,
                ])->all();
        } catch (Throwable) {
            return [];
        }
    }
}
