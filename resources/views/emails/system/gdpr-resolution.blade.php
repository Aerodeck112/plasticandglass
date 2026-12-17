@extends('emails.layouts.transactional', ['heading' => __('system.mail.gdpr_resolution.heading')])

@section('content')
    <p style="margin:0 0 14px 0;">{{ __('system.mail.gdpr_resolution.body', ['type' => $gdprRequest->type->label(), 'reference' => $gdprRequest->reference, 'status' => $gdprRequest->status->label()]) }}</p>
    @if (filled(settings('gdpr.dpo_email')))
        <p style="margin:0;color:#6B7178;font-size:13px;">{{ __('system.mail.gdpr_resolution.contact', ['email' => settings('gdpr.dpo_email')]) }}</p>
    @endif
@endsection
