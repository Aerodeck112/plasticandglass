{{-- Admin PWA: manifest + theme colour + icons (injected by PlatformServiceProvider, HEAD_END hook). --}}
<link rel="manifest" href="{{ url('/admin/manifest.webmanifest') }}">
<meta name="theme-color" content="{{ config('platform.pwa.theme_color', '#111827') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ config('platform.pwa.short_name', 'P&G CRM') }}">
<link rel="apple-touch-icon" href="{{ asset(config('platform.pwa.icons_path', 'pwa/icons').'/apple-touch-icon.png') }}">
<link rel="stylesheet" href="{{ asset('pwa/pwa.css') }}?v={{ config('platform.version') }}">
