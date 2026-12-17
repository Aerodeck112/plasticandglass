@extends('emails.layouts.transactional', ['heading' => __($invitation ? 'system.mail.invitation.heading' : 'system.mail.password_reset.heading')])

@section('content')
    <p style="margin:0 0 14px 0;">{{ __('system.mail.greeting', ['name' => $userName]) }}</p>
    <p style="margin:0 0 6px 0;">{{ __($invitation ? 'system.mail.invitation.body' : 'system.mail.password_reset.body', ['app' => settings('company.name', config('app.name'))]) }}</p>
    @include('emails.layouts.partials.button', ['url' => $url, 'label' => __('system.mail.invitation.button')])
    <p style="margin:0 0 14px 0;color:#6B7178;font-size:13px;">{{ __('system.mail.invitation.expires', ['minutes' => $expiresInMinutes]) }}</p>
    <p style="margin:0;color:#6B7178;font-size:13px;word-break:break-all;">{{ __('system.mail.link_fallback') }}<br><a href="{{ $url }}">{{ $url }}</a></p>
@endsection
