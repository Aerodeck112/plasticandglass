<div>
    @include('filament.crm.partials.styles')
    @php
        $money = fn ($value) => \App\Support\Money::format($value, $quote['currency'] ?? 'RON');
        $pct = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',').'%';
    @endphp
    <p class="crm-muted">
        {{ $quote['number'] ?? '' }} · {{ $quote['title'] ?? '' }}
        @if (! empty($quote['valid_until'])) · valabilă până la {{ \Illuminate\Support\Carbon::parse($quote['valid_until'])->format('d.m.Y') }} @endif
    </p>
    <div class="crm-scroll">
        <table class="crm-table">
            <thead><tr><th>Descriere</th><th class="crm-num">Cant.</th><th class="crm-num">Preț unitar</th><th class="crm-num">Discount</th><th class="crm-num">Valoare (fără TVA)</th></tr></thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td>{{ $item['description'] ?? '' }}</td>
                        <td class="crm-num">{{ rtrim(rtrim(number_format((float) ($item['quantity'] ?? 0), 2, ',', '.'), '0'), ',') }} {{ $item['unit'] ?? '' }}</td>
                        <td class="crm-num">{{ $money($item['unit_price'] ?? 0) }}</td>
                        <td class="crm-num">{{ (float) ($item['discount_percent'] ?? 0) > 0 ? $pct($item['discount_percent']) : '–' }}</td>
                        <td class="crm-num">{{ $money($item['line_total'] ?? 0) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <table style="margin-left:auto;margin-top:.75rem;font-size:.875rem;">
        <tr><td style="padding:2px 16px 2px 0;">Subtotal (fără TVA)</td><td class="crm-num">{{ $money($totals['subtotal']) }}</td></tr>
        @if ((float) $totals['discount_total'] > 0)
            <tr><td style="padding:2px 16px 2px 0;">Discount global</td><td class="crm-num">−{{ $money($totals['discount_total']) }}</td></tr>
        @endif
        @foreach ($totals['vat_breakdown'] as $row)
            <tr><td style="padding:2px 16px 2px 0;">TVA {{ $pct($row['rate']) }}</td><td class="crm-num">{{ $money($row['vat']) }}</td></tr>
        @endforeach
        <tr><td style="padding:4px 16px 2px 0;font-weight:700;">Total de plată</td><td class="crm-num" style="font-weight:700;">{{ $money($totals['total']) }}</td></tr>
    </table>
</div>
