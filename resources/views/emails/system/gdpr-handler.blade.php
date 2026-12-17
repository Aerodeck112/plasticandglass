@extends('emails.layouts.transactional', ['heading' => __('system.mail.gdpr_handler.heading')])

@section('content')
    <p style="margin:0 0 14px 0;">{{ __('system.mail.gdpr_handler.body') }}</p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 6px 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:22px;color:#2B2F33;">
        <tr><td style="padding:2px 16px 2px 0;color:#6B7178;">{{ __('system.gdpr.fields.reference') }}</td><td><strong>{{ $gdprRequest->reference }}</strong></td></tr>
        <tr><td style="padding:2px 16px 2px 0;color:#6B7178;">{{ __('system.gdpr.fields.type') }}</td><td>{{ $gdprRequest->type->label() }}</td></tr>
        @if ($gdprRequest->due_at)
            <tr><td style="padding:2px 16px 2px 0;color:#6B7178;">{{ __('system.gdpr.fields.due_at') }}</td><td>{{ $gdprRequest->due_at->format('d.m.Y') }}</td></tr>
        @endif
    </table>
    @include('emails.layouts.partials.button', ['url' => $url, 'label' => __('system.mail.gdpr_handler.button')])
@endsection
