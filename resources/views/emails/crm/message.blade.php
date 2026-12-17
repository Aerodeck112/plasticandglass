@extends('emails.crm.layout')

@section('content')
    <div style="white-space:pre-wrap;">{{ $bodyText }}</div>
    @if (filled($reference))
        <p style="font-size:12px;color:#6b7280;margin-top:24px;">{{ __('crm.mail.reference', ['reference' => $reference]) }}</p>
    @endif
@endsection
