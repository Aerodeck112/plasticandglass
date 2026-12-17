@extends('emails.crm.layout')

@section('content')
    <p>{{ __('crm.mail.greeting') }}</p>
    <p>{{ __('crm.mail.reminder.intro') }}</p>
    <p>
        <strong>{{ __('crm.mail.reminder.when', ['time' => $appointment->starts_at->format('d.m.Y H:i')]) }}</strong><br>
        {{ __('crm.mail.reminder.what', ['title' => $appointment->title]) }}
        @if ($appointment->vehicle)<br>{{ __('crm.mail.reminder.vehicle', ['vehicle' => $appointment->vehicle->label]) }}@endif
    </p>
    <p>{{ filled($phone) ? __('crm.mail.reminder.contact', ['phone' => $phone]) : __('crm.mail.reminder.contact_generic') }}</p>
@endsection
