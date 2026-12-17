@extends(view()->exists('emails.layouts.transactional') ? 'emails.layouts.transactional' : 'emails.forms.layout')

@section('content')
    <p style="margin:0 0 14px 0;">{{ filled($firstName) ? __('forms.mail.confirmation.greeting', ['name' => $firstName]) : __('forms.mail.confirmation.greeting_plain') }}</p>
    <p style="margin:0 0 14px 0;">{{ __('forms.mail.confirmation.intro', ['form' => $formName]) }}</p>
    <p style="margin:0 0 18px 0;padding:14px 16px;background-color:#F2F3F5;border-left:4px solid #1F2326;">
        {{ __('forms.mail.confirmation.reference_label') }}<br>
        <strong style="font-size:20px;line-height:28px;letter-spacing:0.5px;">{{ $requestReference }}</strong>
    </p>
    @if ($summary !== [])
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px 0;">
            @foreach ($summary as $row)
                <tr>
                    <td style="padding:6px 12px 6px 0;border-bottom:1px solid #E3E5E8;font-size:13px;color:#6B7178;vertical-align:top;width:42%;">{{ $row['label'] }}</td>
                    <td style="padding:6px 0;border-bottom:1px solid #E3E5E8;font-size:14px;vertical-align:top;">{{ $row['value'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif
    <p style="margin:0 0 6px 0;font-weight:bold;">{{ __('forms.mail.confirmation.next_title') }}</p>
    <p style="margin:0 0 14px 0;">{{ __('forms.mail.confirmation.next_body') }}</p>
    @if ($portalUrl)
        <p style="margin:0 0 6px 0;">{{ __('forms.mail.confirmation.portal_intro') }}</p>
        @include(view()->exists('emails.layouts.partials.button') ? 'emails.layouts.partials.button' : 'emails.forms.button', ['url' => $portalUrl, 'label' => __('forms.mail.confirmation.portal_button')])
        <p style="margin:0 0 14px 0;color:#6B7178;font-size:13px;">{{ __('forms.mail.confirmation.portal_note') }}</p>
    @endif
    @if (filled(settings('company.phone')))
        <p style="margin:0 0 14px 0;">{{ __('forms.mail.confirmation.phone', ['phone' => settings('company.phone')]) }}</p>
    @endif
    <p style="margin:0;color:#6B7178;font-size:13px;">{{ __('forms.mail.confirmation.not_you') }}</p>
@endsection
