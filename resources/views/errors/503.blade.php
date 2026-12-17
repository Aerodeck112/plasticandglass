<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta http-equiv="refresh" content="60">
    <title>{{ __('platform.maintenance.title') }} – {{ config('app.name') }}</title>
    <style nonce="{{ csp_nonce() }}">
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #111827; color: #f9fafb; }
        main { max-width: 34rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.75rem; margin: 0 0 .75rem; }
        p { color: #d1d5db; line-height: 1.6; margin: .5rem 0; }
        .mark { width: 64px; height: 64px; margin: 0 auto 1.5rem; border-radius: 16px; background: #f59e0b; display: grid; place-items: center; font-weight: 700; color: #111827; font-size: 1.5rem; }
        small { color: #9ca3af; }
    </style>
</head>
<body>
<main>
    <div class="mark" aria-hidden="true">PG</div>
    <h1>{{ __('platform.maintenance.heading') }}</h1>
    <p>{{ __('platform.maintenance.body') }}</p>
    <p><small>{{ __('platform.maintenance.retry') }}</small></p>
</main>
</body>
</html>
