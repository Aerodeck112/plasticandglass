@extends(view()->exists('emails.layouts.transactional') ? 'emails.layouts.transactional' : 'emails.forms.layout')

@section('content')
    <p style="margin:0 0 14px 0;">{{ __('portal.mail.access_link.body') }}</p>
    @include(view()->exists('emails.layouts.partials.button') ? 'emails.layouts.partials.button' : 'emails.forms.button', ['url' => $url, 'label' => __('portal.mail.access_link.button')])
    <p style="margin:0 0 14px 0;color:#6B7178;font-size:13px;">{{ __('portal.mail.access_link.note', ['hours' => \App\Services\Portal\PortalAccessLinks::LINK_TTL_HOURS]) }}</p>
    <p style="margin:0;color:#6B7178;font-size:13px;">{{ __('portal.mail.access_link.not_you') }}</p>
@endsection
