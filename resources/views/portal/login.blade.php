@extends('portal.layout')
@section('title', __('portal.access.title'))
@section('content')
    <section class="pg-portal__narrow">
        <h1 class="pg-h2">{{ __('portal.access.title') }}</h1>
        @if (session('portal.link_requested'))
            <div class="pg-alert pg-alert--success" role="status" data-testid="portal-link-requested">
                <strong class="pg-alert__title">{{ __('portal.access.requested_title') }}</strong>
                <p>{{ __('portal.access.requested') }}</p>
            </div>
        @endif
        <p>{{ __('portal.access.intro') }}</p>
        <form class="pg-portal__form" method="post" action="{{ route('portal.link.request') }}">
            @csrf
            <div class="pg-form__hp" aria-hidden="true">
                <label for="portal-hp">Website</label>
                <input type="text" id="portal-hp" name="website_url" value="" tabindex="-1" autocomplete="off">
            </div>
            <div class="pg-field">
                <label class="pg-label" for="portal-email">{{ __('portal.access.email_label') }}</label>
                <input class="pg-input" type="email" id="portal-email" name="email" required autocomplete="email" maxlength="255" inputmode="email">
            </div>
            <button type="submit" class="pg-btn pg-btn--block">{{ __('portal.access.button') }}</button>
        </form>
        <p class="pg-hint">{{ __('portal.access.help') }}</p>
    </section>
@endsection
