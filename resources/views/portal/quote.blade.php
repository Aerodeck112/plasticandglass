@extends('portal.layout')
@section('title', __('portal.quote.title', ['number' => $quote->number]))
@section('content')
    <p><a class="pg-btn pg-btn--quiet" href="{{ route('portal.dashboard') }}">← {{ __('portal.request.back') }}</a></p>
    <header class="pg-portal__head">
        <h1 class="pg-h2">{{ __('portal.quote.title', ['number' => $quote->number]) }}</h1>
        <span class="pg-portal__badge">{{ $quote->isExpired() ? \App\Enums\QuoteStatus::Expired->label() : $quote->status->label() }}</span>
    </header>

    <dl class="pg-portal__facts">
        @if ($quote->title)<div><dt>{{ __('portal.quote.item') }}</dt><dd>{{ $quote->title }}</dd></div>@endif
        @if ($quote->vehicle)<div><dt>{{ __('portal.request.vehicle') }}</dt><dd>{{ $quote->vehicle->label }}</dd></div>@endif
        @if ($quote->valid_until)<div><dt>{{ __('portal.quote.valid_until') }}</dt><dd>{{ $quote->valid_until->format('d.m.Y') }}</dd></div>@endif
    </dl>

    @if ($quote->intro)<p class="pg-portal__prose">{{ $quote->intro }}</p>@endif

    <div class="pg-portal__table-wrap" tabindex="0" role="region" aria-label="{{ __('portal.quote.title', ['number' => $quote->number]) }}">
        <table class="pg-portal__table">
            <thead>
                <tr><th scope="col">{{ __('portal.quote.item') }}</th><th scope="col">{{ __('portal.quote.quantity') }}</th><th scope="col">{{ __('portal.quote.unit_price') }}</th><th scope="col">{{ __('portal.quote.line_total') }}</th></tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td>{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }} {{ $item->unit }}</td>
                        <td>{{ \App\Support\Money::format($item->unit_price, $quote->currency) }}</td>
                        <td>{{ \App\Support\Money::format($item->line_total, $quote->currency) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><th scope="row" colspan="3">{{ __('portal.quote.subtotal') }}</th><td>{{ \App\Support\Money::format($quote->subtotal, $quote->currency) }}</td></tr>
                @if ((float) $quote->discount_total > 0)
                    <tr><th scope="row" colspan="3">{{ __('portal.quote.discount') }}</th><td>−{{ \App\Support\Money::format($quote->discount_total, $quote->currency) }}</td></tr>
                @endif
                @if ($quote->vat_rate !== null)
                    <tr><th scope="row" colspan="3">{{ __('portal.quote.vat_rate', ['rate' => rtrim(rtrim((string) $quote->vat_rate, '0'), '.')]) }}</th><td>{{ \App\Support\Money::format($quote->vat_total, $quote->currency) }}</td></tr>
                @endif
                <tr class="pg-portal__total"><th scope="row" colspan="3">{{ __('portal.quote.total') }}</th><td>{{ \App\Support\Money::format($quote->total, $quote->currency) }}</td></tr>
            </tfoot>
        </table>
    </div>

    @if ($quote->terms)
        <h2 class="pg-h4">{{ __('portal.quote.terms') }}</h2>
        <p class="pg-portal__prose">{{ $quote->terms }}</p>
    @endif

    @if (class_exists(\App\Services\Crm\QuoteService::class))
        <p><a class="pg-btn pg-btn--ghost" href="{{ route('portal.quotes.pdf', ['quote' => $quote->id]) }}">{{ __('portal.quote.download') }}</a></p>
    @endif

    @if ($quote->status === \App\Enums\QuoteStatus::Accepted)
        <div class="pg-alert pg-alert--success">{{ __('portal.quote.accepted_on', ['date' => $quote->accepted_at?->format('d.m.Y H:i'), 'name' => $quote->accepted_name]) }}</div>
    @elseif ($quote->status === \App\Enums\QuoteStatus::Rejected)
        <div class="pg-alert">{{ __('portal.quote.rejected_on', ['date' => $quote->rejected_at?->format('d.m.Y H:i')]) }}</div>
    @elseif ($quote->isExpired())
        <div class="pg-alert pg-alert--warning">{{ __('portal.quote.expired') }}</div>
    @endif

    @if ($canAnswer)
        <div class="pg-portal__answers">
            <form class="pg-card pg-portal__form" method="post" action="{{ route('portal.quotes.accept', ['quote' => $quote->id]) }}">
                @csrf
                <h2 class="pg-h4">{{ __('portal.quote.accept_title') }}</h2>
                <div class="pg-field">
                    <label class="pg-label" for="accepted-name">{{ __('portal.quote.name_label') }} <span class="pg-label__req" aria-hidden="true">*</span></label>
                    <input class="pg-input" type="text" id="accepted-name" name="accepted_name" required maxlength="255" autocomplete="name" value="{{ old('accepted_name') }}">
                </div>
                <label class="pg-check" for="accept-confirm">
                    <input type="checkbox" id="accept-confirm" name="confirm" value="1" required>
                    <span>{{ __('portal.quote.confirm_label', ['number' => $quote->number]) }}</span>
                </label>
                <button type="submit" class="pg-btn">{{ __('portal.quote.accept_button') }}</button>
            </form>
            <form class="pg-card pg-portal__form" method="post" action="{{ route('portal.quotes.reject', ['quote' => $quote->id]) }}">
                @csrf
                <h2 class="pg-h4">{{ __('portal.quote.reject_title') }}</h2>
                <div class="pg-field">
                    <label class="pg-label" for="reject-reason">{{ __('portal.quote.reason_label') }}</label>
                    <textarea class="pg-textarea" id="reject-reason" name="reason" maxlength="500" rows="3">{{ old('reason') }}</textarea>
                </div>
                <button type="submit" class="pg-btn pg-btn--ghost">{{ __('portal.quote.reject_button') }}</button>
            </form>
        </div>
    @endif
@endsection
