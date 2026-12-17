<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <title>{{ __('crm.public_quote.title', ['number' => $quote->number]) }} – {{ $company['name'] ?? config('platform.name') }}</title>
    <style>
        :root { --ink: #111827; --muted: #6b7280; --line: #e5e7eb; --brand: #b45309; --bg: #f3f4f6; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: var(--ink); background: var(--bg); line-height: 1.5; }
        .wrap { max-width: 880px; margin: 0 auto; padding: 16px; }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 14px; padding: 20px; margin-bottom: 16px; }
        header.card { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; border-top: 4px solid var(--brand); }
        h1 { font-size: 1.5rem; margin: 0; } h2 { font-size: 1.1rem; margin: 0 0 10px; }
        .muted { color: var(--muted); font-size: .9rem; }
        .grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
        .scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .95rem; }
        th, td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
        th { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
        .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .totals { margin-left: auto; max-width: 360px; margin-top: 12px; }
        .totals td { border: 0; padding: 4px 10px; }
        .totals .grand td { font-size: 1.2rem; font-weight: 700; border-top: 2px solid var(--ink); padding-top: 8px; }
        .alert { border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; font-weight: 600; }
        .alert.success { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .alert.warning { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .alert.info { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }
        label { display: block; font-weight: 600; margin-bottom: 4px; }
        input[type=text], textarea { width: 100%; padding: 10px 12px; border: 1px solid #9ca3af; border-radius: 8px; font: inherit; }
        input:focus, textarea:focus, button:focus-visible, summary:focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }
        .check { display: flex; gap: 10px; align-items: flex-start; margin: 12px 0; font-weight: 400; }
        .check input { width: 20px; height: 20px; margin-top: 2px; }
        button { font: inherit; font-weight: 700; border: 0; border-radius: 8px; padding: 12px 18px; cursor: pointer; }
        .btn-accept { background: #047857; color: #fff; } .btn-reject { background: #fff; color: #b91c1c; border: 1px solid #b91c1c; }
        .error { color: #b91c1c; font-size: .9rem; margin-top: 4px; }
        .pre { white-space: pre-wrap; }
        details summary { cursor: pointer; font-weight: 600; color: var(--muted); }
    </style>
</head>
<body>
@php
    $currency = $quote->currency ?: 'RON';
    $money = fn ($value) => \App\Support\Money::format($value, $currency);
    $pct = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',').'%';
@endphp
<div class="wrap">
    <header class="card">
        <div>
            <div class="muted">{{ $company['name'] ?? config('platform.name') }}</div>
            <h1>{{ __('crm.public_quote.title', ['number' => $quote->number]) }}</h1>
            <div class="muted">{{ __('crm.public_quote.version', ['version' => $quote->version]) }}</div>
        </div>
        <div class="muted" style="text-align:right;">
            @if (! empty($company['phone']))<div>{{ $company['phone'] }}</div>@endif
            @if (! empty($company['email']))<div>{{ $company['email'] }}</div>@endif
        </div>
    </header>

    <main>
        @foreach (['success', 'warning'] as $type)
            @if (session('crm_quote_'.$type))
                <div class="alert {{ $type }}" role="status">{{ session('crm_quote_'.$type) }}</div>
            @endif
        @endforeach

        @if ($state === 'accepted')
            <div class="alert success" role="status">{{ __('crm.public_quote.accepted', ['date' => $quote->accepted_at?->format('d.m.Y H:i'), 'name' => $quote->accepted_name]) }}</div>
        @elseif ($state === 'rejected')
            <div class="alert info" role="status">{{ __('crm.public_quote.rejected', ['date' => $quote->rejected_at?->format('d.m.Y H:i')]) }}</div>
        @elseif ($state === 'expired')
            <div class="alert warning" role="status">{{ __('crm.public_quote.expired') }}</div>
        @elseif ($state === 'cancelled')
            <div class="alert warning" role="status">{{ __('crm.public_quote.cancelled') }}</div>
        @elseif ($state === 'closed')
            <div class="alert warning" role="status">{{ __('crm.public_quote.not_available') }}</div>
        @endif

        <section class="card">
            <div class="grid">
                <div>
                    <div class="muted">{{ __('crm.public_quote.for') }}</div>
                    <strong>{{ $quote->customer?->display_name ?? '–' }}</strong>
                </div>
                @if ($quote->vehicle)
                    <div>
                        <div class="muted">{{ __('crm.public_quote.vehicle') }}</div>
                        <strong>{{ $quote->vehicle->label }}</strong>
                    </div>
                @endif
                <div>
                    <div class="muted">{{ __('crm.public_quote.date') }}</div>
                    <strong>{{ ($quote->sent_at ?? $quote->created_at)?->format('d.m.Y') }}</strong>
                </div>
                @if ($quote->valid_until)
                    <div>
                        <div class="muted">{{ __('crm.public_quote.valid_until') }}</div>
                        <strong>{{ $quote->valid_until->format('d.m.Y') }}</strong>
                    </div>
                @endif
            </div>
            @if ($quote->title)<h2 style="margin-top:16px;">{{ $quote->title }}</h2>@endif
            @if ($quote->intro)<p class="pre">{{ $quote->intro }}</p>@endif
        </section>

        <section class="card">
            <div class="scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('crm.public_quote.description') }}</th>
                            <th scope="col" class="num">{{ __('crm.public_quote.qty') }}</th>
                            <th scope="col" class="num">{{ __('crm.public_quote.unit_price') }}</th>
                            <th scope="col" class="num">{{ __('crm.public_quote.discount') }}</th>
                            <th scope="col" class="num">{{ __('crm.public_quote.vat') }}</th>
                            <th scope="col" class="num">{{ __('crm.public_quote.line_total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $index => $item)
                            <tr>
                                <td>{{ $item->description }}</td>
                                <td class="num">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }} {{ $item->unit }}</td>
                                <td class="num">{{ $money($item->unit_price) }}</td>
                                <td class="num">{{ (float) $item->discount_percent > 0 ? $pct($item->discount_percent) : '–' }}</td>
                                <td class="num">{{ isset($totals['lines'][$index]) ? $pct($totals['lines'][$index]['vat_rate']) : '–' }}</td>
                                <td class="num">{{ $money($item->line_total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <table class="totals">
                <tr><td>{{ __('crm.public_quote.subtotal') }}</td><td class="num">{{ $money($totals['subtotal']) }}</td></tr>
                @if ((float) $totals['discount_total'] > 0)
                    <tr><td>{{ __('crm.public_quote.global_discount') }}</td><td class="num">−{{ $money($totals['discount_total']) }}</td></tr>
                @endif
                @foreach ($totals['vat_breakdown'] as $row)
                    <tr><td>{{ __('crm.public_quote.vat') }} {{ $pct($row['rate']) }}</td><td class="num">{{ $money($row['vat']) }}</td></tr>
                @endforeach
                <tr class="grand"><td>{{ __('crm.public_quote.total') }}</td><td class="num">{{ $money($totals['total']) }}</td></tr>
            </table>
            <p class="muted">{{ __('crm.public_quote.vat_note') }}</p>
        </section>

        @if ($quote->terms)
            <section class="card">
                <h2>{{ __('crm.public_quote.terms') }}</h2>
                <p class="pre">{{ $quote->terms }}</p>
            </section>
        @endif

        @if ($state === 'open')
            <section class="card">
                <h2>{{ __('crm.public_quote.accept_heading') }}</h2>
                <form method="POST" action="{{ route('crm.quote.accept', ['token' => $token]) }}">
                    @csrf
                    <label for="accepted_name">{{ __('crm.public_quote.accept_name') }}</label>
                    <input type="text" id="accepted_name" name="accepted_name" value="{{ old('accepted_name') }}" required minlength="3" maxlength="255" autocomplete="name"
                           @error('accepted_name') aria-invalid="true" aria-describedby="accepted_name_error" @enderror>
                    @error('accepted_name')<div class="error" id="accepted_name_error">{{ $message }}</div>@enderror
                    <label class="check" for="confirm">
                        <input type="checkbox" id="confirm" name="confirm" value="1" required @checked(old('confirm'))>
                        <span>{{ __('crm.public_quote.accept_confirm') }}</span>
                    </label>
                    @error('confirm')<div class="error">{{ $message }}</div>@enderror
                    <button type="submit" class="btn-accept">{{ __('crm.public_quote.accept_button') }}</button>
                </form>
            </section>

            <section class="card">
                <details @if ($errors->has('reject_reason')) open @endif>
                    <summary>{{ __('crm.public_quote.reject_heading') }}</summary>
                    <form method="POST" action="{{ route('crm.quote.reject', ['token' => $token]) }}" style="margin-top:12px;">
                        @csrf
                        <label for="reject_reason">{{ __('crm.public_quote.reject_reason') }}</label>
                        <textarea id="reject_reason" name="reject_reason" rows="3" maxlength="500">{{ old('reject_reason') }}</textarea>
                        @error('reject_reason')<div class="error">{{ $message }}</div>@enderror
                        <p><button type="submit" class="btn-reject">{{ __('crm.public_quote.reject_button') }}</button></p>
                    </form>
                </details>
            </section>
        @endif
    </main>
</div>
</body>
</html>
