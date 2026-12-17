@extends('portal.layout')
@section('title', __('portal.privacy.heading'))
@section('content')
    <h1 class="pg-h2">{{ __('portal.privacy.heading') }}</h1>
    <h2 class="pg-h4">{{ __('portal.privacy.contact') }}</h2>
    <dl class="pg-portal__facts">
        <div><dt>{{ __('forms.intake.attributes.last_name') }}</dt><dd>{{ $customer->display_name }}</dd></div>
        @if ($customer->email)<div><dt>{{ __('forms.intake.attributes.email') }}</dt><dd>{{ $customer->email }}</dd></div>@endif
        @if ($customer->phone)<div><dt>{{ __('forms.intake.attributes.phone') }}</dt><dd>{{ $customer->phone }}</dd></div>@endif
    </dl>
    <p>{{ __('portal.privacy.intro') }}</p>
    <div class="pg-portal__answers">
        <form method="post" action="{{ route('portal.privacy.store') }}">
            @csrf
            <input type="hidden" name="type" value="export">
            <button type="submit" class="pg-btn pg-btn--ghost">{{ __('portal.privacy.export') }}</button>
        </form>
        <form method="post" action="{{ route('portal.privacy.store') }}">
            @csrf
            <input type="hidden" name="type" value="erasure">
            <button type="submit" class="pg-btn pg-btn--ghost">{{ __('portal.privacy.erasure') }}</button>
            <p class="pg-hint">{{ __('portal.privacy.erasure_note') }}</p>
        </form>
    </div>
@endsection
