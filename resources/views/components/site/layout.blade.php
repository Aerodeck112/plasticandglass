@props([
    'title' => null,
    'description' => null,
    'seo' => null,            // model using HasSeo (Page, Service, Post, PortfolioItem) or null
    'breadcrumbs' => [],      // [['label' => …, 'url' => …], …] – last item = current page
    'bodyClass' => null,
    'crumbsVisible' => true,
    'noindex' => false,
    'image' => null,          // optional Media for og:image (passed through to the SEO partial)
])
@php
    $isPreview = (bool) ($sitePreview ?? false);
    $siteName = $site->name();
    $pageTitle = $seo?->seoTitle() ?: $title;
    $pageDescription = $seo?->seoDescription() ?: $description;
    $nav = $site->mainNav();
    $quoteUrl = $site->quoteUrl();
    $current = url()->current();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @if (view()->exists('site.partials.seo-head'))
        @include('site.partials.seo-head', [
            'title' => $title,
            'description' => $description,
            'seo' => $seo,
            'breadcrumbs' => $breadcrumbs,
            'noindex' => $noindex || $isPreview,
            'image' => $image,
        ])
    @else
        <title>{{ $pageTitle ? $pageTitle.' – '.$siteName : $siteName }}</title>
        @if ($pageDescription)
            <meta name="description" content="{{ $pageDescription }}">
        @endif
        @if ($noindex || $isPreview)
            <meta name="robots" content="noindex,nofollow">
        @endif
    @endif
    @if ($isPreview && view()->exists('site.partials.seo-head'))
        <meta name="robots" content="noindex,nofollow">
    @endif
    <meta name="theme-color" content="#14161a">
    <meta name="format-detection" content="telephone=no">
    <link rel="icon" href="/img/brand/mark-32.png" sizes="32x32" type="image/png">
    <link rel="icon" href="/img/brand/mark-192.png" sizes="192x192" type="image/png">
    <link rel="apple-touch-icon" href="/img/brand/mark-180.png">
    <link rel="preload" href="/fonts/site/archivo-latin.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/site.css', 'resources/js/site.js'])
    {{ $head ?? '' }}
</head>
<body @class(['pg-body', $bodyClass])>
    <a class="pg-skip" href="#continut">{{ __('site.a11y.skip') }}</a>

    @if ($isPreview)
        <div class="pg-preview" role="status">
            <x-site.icon name="info" />
            <span>{{ __('site.preview.banner') }}</span>
        </div>
    @endif

    <x-site.banner placement="top-bar" />

    <header class="pg-header pg-theme-dark" data-pg-header>
        <div class="pg-header__bar pg-container pg-container--wide">
            <a class="pg-header__logo" href="{{ route('site.home') }}" @if ($current === route('site.home')) aria-current="page" @endif>
                <x-site.logo />
            </a>

            <nav class="pg-nav" aria-label="{{ __('site.a11y.main_nav') }}">
                <ul class="pg-nav__list">
                    @foreach ($nav as $i => $item)
                        @php $active = $current === url($item['url']) || collect($item['children'])->contains(fn ($c) => $current === url($c['url'])); @endphp
                        <li @class(['pg-nav__item', 'has-children' => $item['children']])>
                            <a class="pg-nav__link" href="{{ $item['url'] }}"
                                @if ($current === url($item['url'])) aria-current="page" @elseif ($active) data-active @endif
                                @if ($item['target'] === '_blank') target="_blank" rel="noopener" @endif>{{ $item['label'] }}</a>
                            @if ($item['children'])
                                <button class="pg-nav__toggle" type="button" aria-expanded="false" aria-controls="pg-sub-{{ $i }}"
                                    data-pg-submenu>
                                    <span class="pg-visually-hidden">{{ __('site.a11y.submenu', ['item' => $item['label']]) }}</span>
                                    <x-site.icon name="chevron-down" />
                                </button>
                                <ul class="pg-nav__sub" id="pg-sub-{{ $i }}">
                                    @foreach ($item['children'] as $child)
                                        <li><a href="{{ $child['url'] }}" @if ($current === url($child['url'])) aria-current="page" @endif
                                            @if ($child['target'] === '_blank') target="_blank" rel="noopener" @endif>{{ $child['label'] }}</a></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="pg-header__actions">
                @if ($tel = $site->telHref())
                    <a class="pg-header__phone" href="{{ $tel }}" aria-label="{{ __('site.contact.call') }} {{ $site->company('phone') }}" data-track="phone_click" data-track-location="header">
                        <x-site.icon name="phone" />
                        <span class="pg-header__phone-text"><span class="pg-visually-hidden">{{ __('site.contact.call') }} </span>{{ $site->company('phone') }}</span>
                    </a>
                @endif
                <a class="pg-btn pg-btn--sm pg-header__cta" href="{{ $quoteUrl }}" data-track="cta_click" data-track-location="header">{{ __('site.cta.quote') }}</a>

                <details class="pg-drawer" data-pg-drawer>
                    <summary class="pg-drawer__toggle" aria-label="{{ __('site.a11y.menu') }}">
                        <x-site.icon name="menu" class="pg-drawer__open" />
                        <x-site.icon name="close" class="pg-drawer__close" />
                    </summary>
                    <nav class="pg-drawer__panel" aria-label="{{ __('site.a11y.mobile_nav') }}">
                        <ul class="pg-drawer__list">
                            @foreach ($nav as $item)
                                <li>
                                    <a href="{{ $item['url'] }}" @if ($current === url($item['url'])) aria-current="page" @endif>{{ $item['label'] }}</a>
                                    @if ($item['children'])
                                        <ul>
                                            @foreach ($item['children'] as $child)
                                                @continue($child['url'] === $item['url'])
                                                <li><a href="{{ $child['url'] }}" @if ($current === url($child['url'])) aria-current="page" @endif>{{ $child['label'] }}</a></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="pg-drawer__actions">
                            <a class="pg-btn pg-btn--block" href="{{ $quoteUrl }}" data-track="cta_click" data-track-location="drawer">{{ __('site.cta.quote') }}</a>
                            <x-site.contact-actions location="drawer" :ghost="true" />
                        </div>
                    </nav>
                </details>
            </div>
        </div>
    </header>

    <main id="continut" class="pg-main" tabindex="-1">
        @if ($breadcrumbs && $crumbsVisible)
            <div class="pg-crumbs-bar pg-theme-dark">
                <div class="pg-container pg-container--wide">
                    <x-site.breadcrumbs :items="$breadcrumbs" />
                </div>
            </div>
        @endif
        {{ $slot }}
    </main>

    <x-site.banner placement="footer" />

    <x-site.footer />

    @includeIf('site.partials.consent')
    @includeIf('site.partials.tracking')
    {{ $scripts ?? '' }}
    @includeIf('ai.widget')
</body>
</html>
