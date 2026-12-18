{{-- Minimal standalone page for /gdpr/cerere and the verification result. The Site team may wrap the partial in its own layout instead. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('system.gdpr.public.title') }} – {{ settings('company.name', config('app.name')) }}</title>
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; line-height: 1.55; color: #1f2326; background: #f2f3f5; margin: 0; }
        main { max-width: 40rem; margin: 2rem auto; padding: 1.5rem; background: #fff; border-radius: 6px; }
        label { display: block; font-weight: 600; margin-bottom: .25rem; }
        input[type=text], input[type=email], select, textarea { width: 100%; box-sizing: border-box; padding: .6rem; border: 1px solid #8a9097; border-radius: 4px; font: inherit; }
        input[type=checkbox] { margin-right: .4rem; }
        .gdpr-form__field--checkbox label { font-weight: 400; }
        button { padding: .7rem 1.4rem; border: 0; border-radius: 4px; background: #1f2326; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible, a:focus-visible { outline: 3px solid #2563eb; outline-offset: 2px; }
        .gdpr-form__errors { border-left: 4px solid #b91c1c; padding: .5rem 1rem; background: #fef2f2; }
        .gdpr-form__success, .gdpr-status { border-left: 4px solid #15803d; padding: .75rem 1rem; background: #f0fdf4; }
        .gdpr-status--invalid { border-color: #b91c1c; background: #fef2f2; }
        small { display: block; color: #4b5157; }
    </style>
</head>
<body>
<main>
    <p><a href="{{ url('/') }}">← {{ settings('company.name', config('app.name')) }}</a></p>

    @if (($status ?? null) === 'verified')
        <h1>{{ __('system.gdpr.public.verified_title') }}</h1>
        <p class="gdpr-status" role="status">{{ __('system.gdpr.public.verified', ['reference' => $reference ?? '']) }}</p>
    @elseif (($status ?? null) === 'invalid')
        <h1>{{ __('system.gdpr.public.invalid_link_title') }}</h1>
        <p class="gdpr-status gdpr-status--invalid" role="alert">{{ __('system.gdpr.public.invalid_link') }}</p>
        <p><a href="{{ route('gdpr.request') }}">{{ __('system.gdpr.public.new_request') }}</a></p>
    @endif

    @unless ($hideForm ?? false)
        @include('filament.system.gdpr.public-form', ['status' => $status ?? null, 'headingTag' => 'h1'])
    @endunless
</main>
</body>
</html>
