@extends('portal.layout')
@section('title', __('portal.dashboard.heading'))
@section('content')
    <header class="pg-portal__head">
        <h1 class="pg-h2">{{ __('portal.dashboard.heading') }}</h1>
        <p class="pg-hint">{{ __('portal.dashboard.greeting', ['name' => $customer->display_name]) }}</p>
        @if (Route::has('forms.quote'))
            <a class="pg-btn pg-btn--sm" href="{{ route('forms.quote') }}">{{ __('portal.dashboard.new_request') }}</a>
        @endif
    </header>

    <section aria-labelledby="portal-requests">
        <h2 class="pg-h4" id="portal-requests">{{ __('portal.dashboard.requests') }}</h2>
        @forelse ($leads as $lead)
            <article class="pg-card pg-portal__card">
                <div>
                    <p class="pg-portal__ref">{{ $status->reference($lead) }}</p>
                    <h3 class="pg-portal__card-title">{{ $lead->type?->label() }}@if ($lead->vehicle) · {{ $lead->vehicle->label }}@endif</h3>
                    <p class="pg-hint">{{ __('portal.dashboard.received', ['date' => $lead->created_at?->format('d.m.Y')]) }}</p>
                </div>
                <div class="pg-portal__card-side">
                    <span class="pg-portal__badge pg-portal__badge--{{ $status->stageTone($lead->stage) }}">{{ $status->stageLabel($lead->stage) }}</span>
                    <a class="pg-btn pg-btn--ghost pg-btn--sm" href="{{ route('portal.requests.show', ['lead' => $lead->id]) }}">{{ __('portal.dashboard.view') }}</a>
                </div>
            </article>
        @empty
            <p>{{ __('portal.dashboard.empty') }}</p>
        @endforelse
    </section>

    @if ($quotes->isNotEmpty())
        <section aria-labelledby="portal-quotes">
            <h2 class="pg-h4" id="portal-quotes">{{ __('portal.dashboard.quotes') }}</h2>
            @foreach ($quotes as $quote)
                <article class="pg-card pg-portal__card">
                    <div>
                        <p class="pg-portal__ref">{{ $quote->number }}</p>
                        <h3 class="pg-portal__card-title">{{ $quote->title ?: __('portal.quote.title', ['number' => $quote->number]) }}</h3>
                        <p class="pg-hint">{{ \App\Support\Money::format($quote->total, $quote->currency) }}</p>
                    </div>
                    <div class="pg-portal__card-side">
                        <span class="pg-portal__badge">{{ $quote->isExpired() ? \App\Enums\QuoteStatus::Expired->label() : $quote->status->label() }}</span>
                        <a class="pg-btn pg-btn--ghost pg-btn--sm" href="{{ route('portal.quotes.show', ['quote' => $quote->id]) }}">{{ __('portal.dashboard.view') }}</a>
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    @if ($workOrders->isNotEmpty())
        <section aria-labelledby="portal-work-orders">
            <h2 class="pg-h4" id="portal-work-orders">{{ __('portal.dashboard.work_orders') }}</h2>
            @foreach ($workOrders as $workOrder)
                <article class="pg-card pg-portal__card">
                    <div>
                        <p class="pg-portal__ref">{{ $workOrder->number }}</p>
                        <h3 class="pg-portal__card-title">{{ $workOrder->vehicle?->label ?: __('portal.work_order.title', ['number' => $workOrder->number]) }}</h3>
                    </div>
                    <div class="pg-portal__card-side">
                        <span class="pg-portal__badge">{{ $workOrder->status->label() }}</span>
                        <a class="pg-btn pg-btn--ghost pg-btn--sm" href="{{ route('portal.work-orders.show', ['workOrder' => $workOrder->id]) }}">{{ __('portal.dashboard.view') }}</a>
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    @if ($appointments->isNotEmpty())
        <section aria-labelledby="portal-appointments">
            <h2 class="pg-h4" id="portal-appointments">{{ __('portal.dashboard.appointments') }}</h2>
            <ul class="pg-portal__list">
                @foreach ($appointments as $appointment)
                    <li><strong>{{ $appointment->starts_at->format('d.m.Y') }}@if ($appointment->status !== \App\Enums\AppointmentStatus::Requested), {{ $appointment->starts_at->format('H:i') }}@endif</strong> – {{ $appointment->status->label() }}</li>
                @endforeach
            </ul>
            <a class="pg-btn pg-btn--quiet" href="{{ route('portal.appointments.index') }}">{{ __('portal.dashboard.all_appointments') }}</a>
        </section>
    @endif
@endsection
