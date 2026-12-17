@extends('emails.layouts.transactional', ['heading' => __('system.mail.test.heading')])

@section('content')
    <p style="margin:0 0 14px 0;">{{ __('system.mail.test.body', ['mailer' => $mailerLabel]) }}</p>
    <p style="margin:0;color:#6B7178;font-size:13px;">{{ __('system.mail.test.sent_at', ['date' => now()->timezone(config('app.timezone'))->format('d.m.Y H:i')]) }}</p>
@endsection
