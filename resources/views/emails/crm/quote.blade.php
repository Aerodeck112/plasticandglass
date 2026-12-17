@extends('emails.crm.layout')

@section('content')
    <p>{{ __('crm.mail.greeting') }}</p>
    @if (filled($personalMessage))
        <p style="white-space:pre-wrap;">{{ $personalMessage }}</p>
    @endif
    <p>{{ __('crm.mail.quote.intro', ['number' => $quote->number]) }}</p>
    <p><strong>{{ __('crm.mail.quote.total', ['total' => \App\Support\Money::format($quote->total, $quote->currency ?: 'RON')]) }}</strong></p>
    @if ($quote->valid_until)
        <p>{{ __('crm.mail.quote.valid_until', ['date' => $quote->valid_until->format('d.m.Y')]) }}</p>
    @endif
    <p style="margin:24px 0;">
        <a href="{{ $publicUrl }}" style="background:#b45309;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:8px;display:inline-block;">{{ __('crm.mail.quote.cta') }}</a>
    </p>
    <p style="font-size:12px;color:#6b7280;">{{ __('crm.mail.quote.link_note') }}<br>{{ $publicUrl }}</p>
@endsection
