{{-- Self-contained error page (no database, no Vite assets): used for 403 / 419 / 429 / 500 so a failing
     dependency can never break the error page itself. Styles carry the CSP nonce (no inline style attributes). --}}
@php($code = $code ?? 500)
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('site.errors.'.$code.'.title') }} – {{ config('app.name') }}</title>
    <style nonce="{{ csp_nonce() }}">
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #14161a; color: #f9fafb; }
        main { max-width: 34rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.75rem; margin: 0 0 .75rem; }
        p { color: #d1d5db; line-height: 1.6; margin: .5rem 0; }
        .code { display: inline-block; margin: 0 0 1.25rem; padding: .25rem .75rem; border-radius: 999px; background: #d40708; color: #fff; font-weight: 700; letter-spacing: .04em; }
        a { display: inline-block; margin: 1.25rem .35rem 0; padding: .7rem 1.2rem; border-radius: .5rem; border: 1px solid #4b5563; color: #f9fafb; text-decoration: none; font-weight: 600; }
        a:hover, a:focus-visible { border-color: #f9fafb; }
        a:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <div class="code">{{ $code }}</div>
    <h1>{{ __('site.errors.'.$code.'.title') }}</h1>
    <p>{{ __('site.errors.'.$code.'.body') }}</p>
    <p>
        @if (in_array($code, [419, 429], true))
            <a href="{{ url()->current() }}">{{ __('site.errors.retry') }}</a>
        @endif
        <a href="{{ url('/') }}">{{ __('site.errors.home') }}</a>
    </p>
</main>
</body>
</html>
