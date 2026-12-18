@extends(view()->exists('emails.layouts.transactional') ? 'emails.layouts.transactional' : 'emails.forms.layout')

@section('content')
    <p style="margin:0 0 14px 0;">{{ $intro ?? __('forms.mail.staff.intro', ['form' => $formName]) }}</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px 0;">
        @foreach ([
            __('forms.mail.staff.lead') => $lead->reference,
            __('forms.mail.staff.request') => $requestReference !== $lead->reference ? $requestReference : null,
            __('forms.mail.staff.type') => $lead->type?->label(),
            __('forms.mail.staff.title') => $lead->title,
            __('forms.mail.staff.priority') => $lead->priority?->label(),
            __('forms.mail.staff.insurance') => $lead->via_insurance ? __('forms.yes') : null,
            __('forms.mail.staff.files') => $attachmentsCount > 0 ? (string) $attachmentsCount : null,
            __('forms.mail.staff.received') => $lead->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i'),
        ] as $label => $value)
            @if (filled($value))
                <tr>
                    <td style="padding:6px 12px 6px 0;border-bottom:1px solid #E3E5E8;font-size:13px;color:#6B7178;vertical-align:top;width:38%;">{{ $label }}</td>
                    <td style="padding:6px 0;border-bottom:1px solid #E3E5E8;font-size:14px;vertical-align:top;">{{ $value }}</td>
                </tr>
            @endif
        @endforeach
    </table>
    @if ($duplicateOf !== [])
        <p style="margin:0 0 14px 0;padding:12px 14px;background-color:#FFF6E0;border-left:4px solid #F2B233;">{{ __('forms.mail.staff.duplicate', ['references' => implode(', ', $duplicateOf)]) }}</p>
    @endif
    @include(view()->exists('emails.layouts.partials.button') ? 'emails.layouts.partials.button' : 'emails.forms.button', ['url' => $adminUrl, 'label' => __('forms.mail.staff.button')])
    <p style="margin:0;color:#6B7178;font-size:13px;">{{ __('forms.mail.staff.privacy') }}</p>
@endsection
