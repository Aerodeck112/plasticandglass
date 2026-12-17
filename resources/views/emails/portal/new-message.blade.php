@extends(view()->exists('emails.layouts.transactional') ? 'emails.layouts.transactional' : 'emails.forms.layout')

@section('content')
    <p style="margin:0 0 14px 0;">{{ __('portal.mail.new_message.body') }}</p>
    @include(view()->exists('emails.layouts.partials.button') ? 'emails.layouts.partials.button' : 'emails.forms.button', ['url' => $url, 'label' => __('portal.mail.new_message.button')])
    <p style="margin:0;color:#6B7178;font-size:13px;">{{ __('portal.mail.new_message.note') }}</p>
@endsection
