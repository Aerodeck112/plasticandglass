@extends('portal.layout')
@section('title', __('portal.appointments.heading'))
@section('content')
    <h1 class="pg-h2">{{ __('portal.appointments.heading') }}</h1>
    @forelse ($appointments as $appointment)
        @php $requested = $appointment->status === \App\Enums\AppointmentStatus::Requested; @endphp
        <article class="pg-card pg-portal__card pg-portal__card--stack">
            <div>
                <h2 class="pg-portal__card-title">{{ $appointment->starts_at->format('d.m.Y') }}@unless ($requested), {{ $appointment->starts_at->format('H:i') }}@endunless</h2>
                <p class="pg-hint">
                    {{ $appointment->status->label() }}@if ($appointment->service) · {{ $appointment->service->short_title ?: $appointment->service->title }}@endif @if ($appointment->vehicle) · {{ $appointment->vehicle->label }}@endif
                </p>
                @if ($requested)<p class="pg-hint">{{ __('portal.appointments.requested_note') }}</p>@endif
            </div>
            @if (in_array($appointment->status, [\App\Enums\AppointmentStatus::Requested, \App\Enums\AppointmentStatus::Confirmed], true) && $appointment->starts_at->isFuture())
                <details class="pg-portal__details">
                    <summary>{{ __('portal.appointments.reschedule') }}</summary>
                    <form class="pg-portal__form" method="post" action="{{ route('portal.appointments.reschedule', ['appointment' => $appointment->id]) }}">
                        @csrf
                        <div class="pg-field">
                            <label class="pg-label" for="resched-date-{{ $appointment->id }}">{{ __('portal.appointments.date_label') }}</label>
                            <input class="pg-input" type="date" id="resched-date-{{ $appointment->id }}" name="preferred_date" min="{{ today()->addDay()->format('Y-m-d') }}">
                        </div>
                        <div class="pg-field">
                            <label class="pg-label" for="resched-msg-{{ $appointment->id }}">{{ __('portal.appointments.message_label') }} <span class="pg-label__req" aria-hidden="true">*</span></label>
                            <textarea class="pg-textarea" id="resched-msg-{{ $appointment->id }}" name="message" required maxlength="1000" rows="3"></textarea>
                        </div>
                        <button type="submit" class="pg-btn pg-btn--sm">{{ __('portal.appointments.send') }}</button>
                    </form>
                </details>
            @endif
        </article>
    @empty
        <p>{{ __('portal.appointments.empty') }}</p>
    @endforelse
@endsection
