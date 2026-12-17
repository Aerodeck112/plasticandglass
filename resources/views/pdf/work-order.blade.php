@extends('pdf.layout')

@section('title', __('crm.pdf.work_order').' '.$workOrder->number)

@section('content')
    @php $money = fn ($value) => \App\Support\Money::format($value); @endphp
    <table class="meta">
        <tr>
            <td style="width: 55%;">
                <h1>{{ __('crm.pdf.work_order') }}</h1>
                <div>{{ __('crm.pdf.number') }} <strong>{{ $workOrder->number }}</strong></div>
                <div>{{ $workOrder->title }}</div>
                <div>{{ __('crm.pdf.status') }}: {{ $workOrder->status?->label() }}</div>
                <div>{{ __('crm.pdf.received') }}: {{ $workOrder->created_at?->format('d.m.Y H:i') }}</div>
                @if ($workOrder->estimated_completion_at)<div>{{ __('crm.pdf.estimated') }}: {{ $workOrder->estimated_completion_at->format('d.m.Y H:i') }}</div>@endif
                @if ($workOrder->completed_at)<div>{{ __('crm.pdf.completed') }}: {{ $workOrder->completed_at->format('d.m.Y H:i') }}</div>@endif
                @if ($workOrder->assignee)<div>{{ __('crm.pdf.assignee') }}: {{ $workOrder->assignee->name }}</div>@endif
                @if ($workOrder->department)<div>{{ __('crm.pdf.department') }}: {{ $workOrder->department->name }}</div>@endif
            </td>
            <td style="width: 45%;">
                <div class="box">
                    <div class="label">{{ __('crm.pdf.customer') }}</div>
                    @if ($workOrder->customer)
                        <strong>{{ $workOrder->customer->display_name }}</strong><br>
                        @if ($workOrder->customer->phone){{ __('crm.pdf.phone') }}: {{ $workOrder->customer->phone }}<br>@endif
                        @if ($workOrder->customer->email){{ $workOrder->customer->email }}@endif
                    @else
                        {{ __('crm.pdf.none') }}
                    @endif
                    <div class="label" style="margin-top: 2mm;">{{ __('crm.pdf.vehicle') }}</div>
                    @if ($workOrder->vehicle)
                        {{ trim(implode(' ', array_filter([$workOrder->vehicle->make, $workOrder->vehicle->model, $workOrder->vehicle->year]))) }}
                        @if ($workOrder->vehicle->plate)<br>{{ __('crm.pdf.plate') }}: {{ $workOrder->vehicle->plate }}@endif
                        @if ($workOrder->vehicle->vin)<br>{{ __('crm.pdf.vin') }}: {{ $workOrder->vehicle->vin }}@endif
                    @else
                        {{ __('crm.pdf.none') }}
                    @endif
                    @if ($workOrder->mileage_in)<br>{{ __('crm.pdf.mileage') }}: {{ number_format($workOrder->mileage_in, 0, ',', '.') }} km @endif
                </div>
            </td>
        </tr>
    </table>

    <h2>{{ __('crm.pdf.operations') }}</h2>
    <table class="items">
        <thead>
            <tr>
                <th style="width: 12mm;">{{ __('crm.pdf.done') }}</th>
                <th>{{ __('crm.public_quote.description') }}</th>
                <th>{{ __('crm.pdf.type') }}</th>
                <th class="num">{{ __('crm.public_quote.qty') }}</th>
                <th>{{ __('crm.public_quote.unit') }}</th>
                <th class="num">{{ __('crm.public_quote.unit_price') }}</th>
                <th class="num">{{ __('crm.public_quote.line_total') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $item)
                <tr>
                    <td><span class="check">{{ $item->is_done ? 'x' : '' }}</span></td>
                    <td>{{ $item->description }}</td>
                    <td>{{ $item->type?->label() }}</td>
                    <td class="num">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }}</td>
                    <td>{{ $item->unit }}</td>
                    <td class="num">{{ $money($item->unit_price) }}</td>
                    <td class="num">{{ $money($item->line_price) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('crm.pdf.none') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('crm.pdf.labor') }}</td><td class="num">{{ $money($workOrder->labor_cost) }}</td></tr>
        <tr><td>{{ __('crm.pdf.materials') }}</td><td class="num">{{ $money($workOrder->materials_cost) }}</td></tr>
        <tr class="grand"><td>{{ __('crm.pdf.total_no_vat') }}</td><td class="num">{{ $money($workOrder->total_cost) }}</td></tr>
    </table>

    @if ($workOrder->customer_visible_notes)
        <h2>{{ __('crm.pdf.notes') }}</h2>
        <p class="pre">{{ $workOrder->customer_visible_notes }}</p>
    @endif

    <table class="sign">
        <tr>
            <td><div class="line">{{ __('crm.pdf.signature_company') }}</div></td>
            <td><div class="line">{{ __('crm.pdf.signature_customer') }}</div></td>
        </tr>
    </table>
@endsection
