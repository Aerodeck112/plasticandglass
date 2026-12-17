@extends('emails.layouts.transactional', ['heading' => __('system.mail.gdpr_verify.heading')])

@section('content')
    <p style="margin:0 0 14px 0;">{{ __('system.mail.gdpr_verify.body', ['type' => $gdprRequest->type->label(), 'reference' => $gdprRequest->reference]) }}</p>
    @include('emails.layouts.partials.button', ['url' => $url, 'label' => __('system.mail.gdpr_verify.button')])
    <p style="margin:0 0 14px 0;color:#6B7178;font-size:13px;">{{ __('system.mail.gdpr_verify.ignore') }}</p>
    <p style="margin:0;color:#6B7178;font-size:13px;word-break:break-all;">{{ __('system.mail.link_fallback') }}<br><a href="{{ $url }}">{{ $url }}</a></p>
@endsection
