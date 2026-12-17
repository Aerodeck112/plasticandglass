@php
    $labels = [
        'requirements' => 'Cerințe server', 'database' => 'Bază de date', 'site' => 'Adresă și fus orar', 'admin' => 'Administrator',
        'mail' => 'E-mail (SMTP)', 'run' => 'Instalare', 'cron' => 'Cron', 'finish' => 'Verificare finală',
    ];
    $currentIndex = array_search($step ?? '', array_keys($labels), true);
@endphp
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Instalare') – Plastic and Glass</title>
    <style nonce="{{ csp_nonce() }}">
        *, *::before, *::after { box-sizing: border-box; }
        :root { --bg: #f3f4f6; --card: #fff; --ink: #111827; --muted: #6b7280; --line: #e5e7eb; --brand: #b45309; --brand-ink: #fff; --ok: #047857; --warn: #b45309; --fail: #b91c1c; }
        body { margin: 0; font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background: var(--bg); color: var(--ink); }
        .wrap { max-width: 60rem; margin: 0 auto; padding: 1.5rem 1rem 4rem; }
        header.top { display: flex; align-items: center; gap: .75rem; margin-bottom: 1.25rem; }
        .mark { width: 44px; height: 44px; border-radius: 12px; background: #111827; color: #f59e0b; display: grid; place-items: center; font-weight: 700; }
        header.top h1 { font-size: 1.15rem; margin: 0; }
        header.top p { margin: 0; color: var(--muted); font-size: .875rem; }
        ol.steps { list-style: none; display: flex; flex-wrap: wrap; gap: .35rem; padding: 0; margin: 0 0 1.25rem; counter-reset: s; }
        ol.steps li { counter-increment: s; font-size: .8rem; padding: .3rem .65rem; border-radius: 999px; background: #e5e7eb; color: #374151; }
        ol.steps li::before { content: counter(s) ". "; }
        ol.steps li.done { background: #d1fae5; color: #065f46; }
        ol.steps li.current { background: #111827; color: #fff; font-weight: 600; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 1.5rem; box-shadow: 0 1px 2px rgba(0,0,0,.04); }
        h2 { margin: 0 0 .25rem; font-size: 1.35rem; }
        h3 { margin: 1.5rem 0 .5rem; font-size: 1.05rem; }
        p.lead { color: var(--muted); margin: 0 0 1.25rem; }
        label { display: block; font-weight: 600; font-size: .9rem; margin: 1rem 0 .3rem; }
        input[type=text], input[type=email], input[type=password], input[type=number], input[type=url], select, textarea {
            width: 100%; padding: .6rem .7rem; border: 1px solid #9ca3af; border-radius: 8px; font: inherit; background: #fff; color: inherit; }
        input:focus-visible, select:focus-visible, button:focus-visible, a:focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }
        .hint { font-size: .85rem; color: var(--muted); margin: .25rem 0 0; }
        .row { display: grid; gap: 0 1rem; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); }
        .actions { margin-top: 1.5rem; display: flex; gap: .75rem; flex-wrap: wrap; align-items: center; }
        button, a.btn { appearance: none; border: 0; border-radius: 8px; padding: .65rem 1.2rem; font: inherit; font-weight: 600; cursor: pointer; background: var(--brand); color: var(--brand-ink); text-decoration: none; display: inline-block; }
        button.secondary, a.btn.secondary { background: #e5e7eb; color: #111827; }
        button[disabled] { opacity: .55; cursor: not-allowed; }
        .alert { border-radius: 10px; padding: .8rem 1rem; margin: 0 0 1rem; border: 1px solid; }
        .alert.error { background: #fef2f2; border-color: #fecaca; color: #7f1d1d; }
        .alert.ok { background: #ecfdf5; border-color: #a7f3d0; color: #064e3b; }
        .alert.warn { background: #fffbeb; border-color: #fde68a; color: #78350f; }
        table.checks { width: 100%; border-collapse: collapse; font-size: .92rem; }
        table.checks th, table.checks td { text-align: left; padding: .5rem .6rem; border-bottom: 1px solid var(--line); vertical-align: top; }
        .badge { display: inline-block; min-width: 4.6rem; text-align: center; padding: .1rem .5rem; border-radius: 999px; font-size: .78rem; font-weight: 700; color: #fff; }
        .badge.ok { background: var(--ok); } .badge.warn { background: var(--warn); } .badge.fail { background: var(--fail); } .badge.todo { background: #6b7280; }
        code, pre { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .85rem; }
        pre { background: #111827; color: #f9fafb; padding: .8rem 1rem; border-radius: 8px; overflow-x: auto; white-space: pre-wrap; word-break: break-all; margin: .4rem 0; }
        code { background: #f3f4f6; padding: .1rem .3rem; border-radius: 4px; }
        pre code { background: none; padding: 0; }
        .check-row { display: flex; gap: .5rem; align-items: flex-start; margin-top: 1rem; }
        .check-row input { margin-top: .3rem; }
        .check-row label { margin: 0; font-weight: 500; }
        footer { margin-top: 1.5rem; font-size: .8rem; color: var(--muted); text-align: center; }
    </style>
</head>
<body>
<div class="wrap">
    <header class="top">
        <div class="mark" aria-hidden="true">PG</div>
        <div>
            <h1>Plastic and Glass – program de instalare</h1>
            <p>Versiunea {{ config('platform.version') }}</p>
        </div>
    </header>

    @if ($currentIndex !== false)
        <ol class="steps" aria-label="Pașii instalării">
            @foreach ($labels as $key => $label)
                <li class="{{ $loop->index < $currentIndex ? 'done' : ($loop->index === $currentIndex ? 'current' : '') }}" @if ($loop->index === $currentIndex) aria-current="step" @endif>{{ $label }}</li>
            @endforeach
        </ol>
    @endif

    <main class="card">
        @if (session('notice'))
            <div class="alert ok" role="status">{{ session('notice') }}</div>
        @endif

        @foreach ((array) session('warnings', []) as $warning)
            <div class="alert warn" role="status">{{ $warning }}</div>
        @endforeach

        @if ($errors->any())
            <div class="alert error" role="alert">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>

    <footer>După finalizare, programul de instalare se blochează automat și nu mai poate fi accesat.</footer>
</div>
@stack('scripts')
</body>
</html>
