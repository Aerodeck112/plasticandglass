@props([
    'title' => null,
    'bodyClass' => null,
])
{{-- Lean shell for portal / token pages: brand bar only, no navigation, never indexed. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title ? $title.' – '.$site->name() : $site->name() }}</title>
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#14161a">
    <link rel="icon" href="/img/brand/mark-32.png" sizes="32x32" type="image/png">
    <link rel="preload" href="/fonts/site/archivo-latin.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/site.css', 'resources/js/site.js'])
    {{ $head ?? '' }}
</head>
<body @class(['pg-body', 'pg-body--minimal', $bodyClass])>
    <a class="pg-skip" href="#continut">{{ __('site.a11y.skip') }}</a>
    <header class="pg-header pg-header--minimal pg-theme-dark">
        <div class="pg-header__bar pg-container">
            <a class="pg-header__logo" href="{{ route('site.home') }}"><x-site.logo /></a>
            @if ($tel = $site->telHref())
                <a class="pg-header__phone" href="{{ $tel }}" data-track="phone_click" data-track-location="header">
                    <x-site.icon name="phone" />
                    <span class="pg-header__phone-text">{{ $site->company('phone') }}</span>
                </a>
            @endif
        </div>
    </header>
    <main id="continut" class="pg-main pg-main--minimal" tabindex="-1">
        {{ $slot }}
    </main>
    <footer class="pg-footer-min">
        <div class="pg-container">
            <p>© {{ now()->year }} {{ $site->company('legal_name') ?: $site->name() }}</p>
        </div>
    </footer>
    {{ $scripts ?? '' }}
</body>
</html>
