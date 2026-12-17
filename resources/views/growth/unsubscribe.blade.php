{{-- Public unsubscribe page. Self-contained on purpose (no site layout dependency); the Site team may restyle it. --}}
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('growth.unsubscribe.title') }} – {{ settings('company.name', config('app.name')) }}</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f4f4f5; color: #18181b; }
        main { max-width: 32rem; margin: 10vh auto; padding: 2rem; background: #fff; border-radius: .75rem; box-shadow: 0 1px 3px rgba(0,0,0,.12); }
        h1 { font-size: 1.375rem; margin: 0 0 1rem; }
        p { line-height: 1.6; margin: 0 0 1rem; }
        button { font: inherit; font-weight: 600; padding: .75rem 1.25rem; border: 0; border-radius: .5rem; background: #b45309; color: #fff; cursor: pointer; }
        button:focus-visible { outline: 3px solid #18181b; outline-offset: 2px; }
        .muted { color: #52525b; font-size: .875rem; }
        .ok { color: #166534; font-weight: 600; }
    </style>
</head>
<body>
<main>
    @if ($done)
        <h1>{{ __('growth.unsubscribe.done_title') }}</h1>
        <p class="ok" role="status">{{ __('growth.unsubscribe.done_text', ['email' => $maskedEmail]) }}</p>
        <p class="muted">{{ __('growth.unsubscribe.done_note') }}</p>
    @else
        <h1>{{ __('growth.unsubscribe.title') }}</h1>
        <p>{{ __('growth.unsubscribe.question', ['email' => $maskedEmail]) }}</p>
        <form method="POST" action="{{ $action }}">
            @csrf
            <button type="submit">{{ __('growth.unsubscribe.confirm') }}</button>
        </form>
        <p class="muted" style="margin-top:1rem">{{ __('growth.unsubscribe.note') }}</p>
    @endif
</main>
</body>
</html>
