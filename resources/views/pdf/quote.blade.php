@extends('pdf.layout')

@section('title', __('crm.pdf.quote').' '.$quote->number)

@section('content')
    @php $currency = $quote->currency ?: 'RON'; @endphp
    @php $money = fn ($value) => \App\Support\Money::format($value, $currency); @endphp
    <table class="meta">
        <tr>
            <td style="width: 55%;">
                <h1>{{ __('crm.pdf.quote') }}</h1>
                <div>{{ __('crm.pdf.number') }} <strong>{{ $quote->number }}</strong> · {{ __('crm.pdf.version') }} {{ $quote->version }}</div>
                <div>{{ __('crm.pdf.date') }}: {{ ($quote->sent_at ?? $quote->created_at ?? now())->format('d.m.Y') }}</div>
                @if ($quote->valid_until)
                    <div>{{ __('crm.public_quote.valid_until') }}: <strong>{{ $quote->valid_until->format('d.m.Y') }}</strong></div>
                @endif
            </td>
            <td style="width: 45%;">
                <div class="box">
                    <div class="label">{{ __('crm.pdf.customer') }}</div>
                    @if ($quote->customer)
                        <strong>{{ $quote->customer->display_name }}</strong><br>
                        @if ($quote->customer->isCompany() && $quote->customer->cui){{ __('crm.pdf.cui') }}: {{ $quote->customer->cui }}<br>@endif
                        @if ($quote->customer->isCompany() && $quote->customer->reg_com){{ __('crm.pdf.reg_com') }}: {{ $quote->customer->reg_com }}<br>@endif
                        @php $customerAddress = implode(', ', array_filter([$quote->customer->address, $quote->customer->city, $quote->customer->county])); @endphp
                        @if ($customerAddress){{ $customerAddress }}<br>@endif
                        @if ($quote->customer->phone){{ __('crm.pdf.phone') }}: {{ $quote->customer->phone }}<br>@endif
                        @if ($quote->customer->email){{ $quote->customer->email }}@endif
                    @elseif ($quote->lead)
                        <strong>{{ $quote->lead->contact_name }}</strong><br>
                        @if ($quote->lead->contact_phone){{ __('crm.pdf.phone') }}: {{ $quote->lead->contact_phone }}<br>@endif
                        @if ($quote->lead->contact_email){{ $quote->lead->contact_email }}@endif
                    @else
                        {{ __('crm.pdf.none') }}
                    @endif
                    @if ($quote->vehicle)
                        <div class="label" style="margin-top: 2mm;">{{ __('crm.pdf.vehicle') }}</div>
                        {{ trim(implode(' ', array_filter([$quote->vehicle->make, $quote->vehicle->model, $quote->vehicle->year]))) }}
                        @if ($quote->vehicle->plate)<br>{{ __('crm.pdf.plate') }}: {{ $quote->vehicle->plate }}@endif
                        @if ($quote->vehicle->vin)<br>{{ __('crm.pdf.vin') }}: {{ $quote->vehicle->vin }}@endif
                    @endif
                </div>
            </td>
        </tr>
    </table>

    @if ($quote->title)<h2>{{ $quote->title }}</h2>@endif
    @if ($quote->intro)<p class="pre">{{ $quote->intro }}</p>@endif

    <table class="items" style="margin-top: 4mm;">
        <thead>
            <tr>
                <th style="width: 6mm;">#</th>
                <th>{{ __('crm.public_quote.description') }}</th>
                <th class="num">{{ __('crm.public_quote.qty') }}</th>
                <th>{{ __('crm.public_quote.unit') }}</th>
                <th class="num">{{ __('crm.public_quote.unit_price') }}</th>
                <th class="num">{{ __('crm.public_quote.discount') }}</th>
                <th class="num">{{ __('crm.public_quote.vat') }}</th>
                <th class="num">{{ __('crm.public_quote.line_total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $index => $item)
                @php $line = $totals['lines'][$index] ?? null; @endphp
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $item->description }}<br><span class="muted small">{{ $item->type?->label() }}</span></td>
                    <td class="num">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }}</td>
                    <td>{{ $item->unit }}</td>
                    <td class="num">{{ $money($item->unit_price) }}</td>
                    <td class="num">{{ (float) $item->discount_percent > 0 ? rtrim(rtrim(number_format((float) $item->discount_percent, 2, ',', '.'), '0'), ',').'%' : '–' }}</td>
                    <td class="num">{{ $line ? rtrim(rtrim(number_format((float) $line['vat_rate'], 2, ',', '.'), '0'), ',').'%' : '–' }}</td>
                    <td class="num">{{ $money($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('crm.public_quote.subtotal') }}</td><td class="num">{{ $money($totals['subtotal']) }}</td></tr>
        @if ((float) $totals['discount_total'] > 0)
            <tr><td>{{ __('crm.public_quote.global_discount') }}</td><td class="num">−{{ $money($totals['discount_total']) }}</td></tr>
        @endif
        @foreach ($totals['vat_breakdown'] as $row)
            <tr><td>{{ __('crm.public_quote.vat') }} {{ rtrim(rtrim(number_format((float) $row['rate'], 2, ',', '.'), '0'), ',') }}%</td><td class="num">{{ $money($row['vat']) }}</td></tr>
        @endforeach
        <tr class="grand"><td>{{ __('crm.public_quote.total') }}</td><td class="num">{{ $money($totals['total']) }}</td></tr>
    </table>

    <p class="muted small">{{ __('crm.public_quote.vat_note') }}</p>

    @if ($quote->terms)
        <h2>{{ __('crm.public_quote.terms') }}</h2>
        <p class="pre small">{{ $quote->terms }}</p>
    @endif
@endsection
