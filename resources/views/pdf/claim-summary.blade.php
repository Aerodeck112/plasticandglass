@extends('pdf.layout')

@section('title', __('crm.pdf.claim_summary').' '.$claim->number)

@section('content')
    @php $money = fn ($value) => $value === null ? __('crm.pdf.none') : \App\Support\Money::format($value); @endphp
    @php $row = fn (string $label, $value) => filled($value) ? '<tr><td class="label" style="width:48mm;padding:1mm 0;">'.e($label).'</td><td style="padding:1mm 0;">'.e($value).'</td></tr>' : ''; @endphp
    <h1>{{ __('crm.pdf.claim_summary') }}</h1>
    <div>{{ __('crm.pdf.number') }} <strong>{{ $claim->number }}</strong> · {{ __('crm.pdf.status') }}: {{ $claim->status?->label() }}</div>

    <h2>{{ __('crm.pdf.customer') }} / {{ __('crm.pdf.vehicle') }}</h2>
    <table>
        {!! $row(__('crm.pdf.customer'), $claim->customer?->display_name) !!}
        {!! $row(__('crm.pdf.phone'), $claim->customer?->phone) !!}
        {!! $row(__('crm.pdf.email'), $claim->customer?->email) !!}
        {!! $row(__('crm.pdf.vehicle'), $claim->vehicle ? trim(implode(' ', array_filter([$claim->vehicle->make, $claim->vehicle->model, $claim->vehicle->year]))) : null) !!}
        {!! $row(__('crm.pdf.plate'), $claim->vehicle?->plate) !!}
        {!! $row(__('crm.pdf.vin'), $claim->vehicle?->vin) !!}
    </table>

    <h2>{{ __('crm.pdf.insurer') }}</h2>
    <table>
        {!! $row(__('crm.pdf.insurance_type'), $claim->insurance_type?->label()) !!}
        {!! $row(__('crm.pdf.insurer'), $claim->insurer_display_name) !!}
        {!! $row(__('crm.pdf.insurer_claim_number'), $claim->insurer_claim_number) !!}
        {!! $row(__('crm.pdf.policy_number'), $claim->policy_number) !!}
        {!! $row(__('crm.pdf.event_date'), $claim->event_date?->format('d.m.Y')) !!}
        {!! $row(__('crm.pdf.deadline'), $claim->deadline_at?->format('d.m.Y H:i')) !!}
        {!! $row(__('crm.pdf.estimated_value'), $claim->estimated_value !== null ? $money($claim->estimated_value) : null) !!}
        {!! $row(__('crm.pdf.approved_value'), $claim->approved_value !== null ? $money($claim->approved_value) : null) !!}
        {!! $row(__('crm.pdf.assignee'), $claim->assignee?->name) !!}
    </table>

    @if ($claim->event_description)
        <h2>{{ __('crm.pdf.event_description') }}</h2>
        <p class="pre">{{ $claim->event_description }}</p>
    @endif
    @if ($claim->guilty_party_details)
        <h2>{{ __('crm.pdf.guilty_party') }}</h2>
        <p class="pre">{{ $claim->guilty_party_details }}</p>
    @endif

    <h2>{{ __('crm.pdf.documents') }} ({{ $attachments->count() }})</h2>
    <table class="items">
        <thead><tr><th>{{ __('crm.pdf.type') }}</th><th>{{ __('crm.public_quote.description') }}</th><th class="num">{{ __('crm.pdf.date') }}</th></tr></thead>
        <tbody>
            @forelse ($attachments as $attachment)
                <tr><td>{{ $attachment->category_label }}</td><td>{{ $attachment->original_name }}</td><td class="num">{{ $attachment->created_at?->format('d.m.Y') }}</td></tr>
            @empty
                <tr><td colspan="3" class="muted">{{ __('crm.pdf.none') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($missing->isNotEmpty())
        <h2>{{ __('crm.pdf.missing_documents') }}</h2>
        <ul>@foreach ($missing as $type)<li>{{ $type->name }}</li>@endforeach</ul>
    @endif

    @if ($claim->statusChanges->isNotEmpty())
        <h2>{{ __('crm.pdf.history') }}</h2>
        <table class="items">
            <tbody>
                @foreach ($claim->statusChanges->sortBy('id') as $change)
                    <tr>
                        <td style="width: 32mm;">{{ $change->created_at?->format('d.m.Y H:i') }}</td>
                        <td>{{ $change->from_status?->label() ?? '–' }} → {{ $change->to_status?->label() }}@if ($change->note)<br><span class="muted small">{{ $change->note }}</span>@endif</td>
                        <td style="width: 40mm;">{{ $change->user?->name }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
