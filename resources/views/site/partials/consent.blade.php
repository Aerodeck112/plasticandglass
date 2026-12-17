{{--
    Cookie consent banner + preferences dialog (SEO & Consent module). No third-party CMP.
    Behaviour lives in resources/js/entries/consent.js; styles in resources/css/entries/consent.css.
    Any element with [data-consent-open] (e.g. the footer link "Setări cookie") re-opens the dialog.
--}}
@php
    $pgTracking = app(\App\Services\Seo\Tracking\TrackingConfig::class);
    $pgPolicy = $pgTracking->policyLinks();
    $pgCategories = ['necessary', 'preferences', 'analytics', 'marketing'];
@endphp
@if ($pgTracking->bannerEnabled())
    @include('site.partials.pg-config')
    <div class="pg-consent" id="pg-consent" data-pg-consent hidden>
        <section class="pg-consent__banner" data-consent-banner role="region" aria-label="{{ __('seo.consent.region_label') }}" hidden>
            <div class="pg-consent__body">
                <h2 class="pg-consent__title" id="pg-consent-title">{{ __('seo.consent.title') }}</h2>
                <p class="pg-consent__text">
                    {{ __('seo.consent.text') }}
                    @if ($pgPolicy['cookies'])
                        <a href="{{ $pgPolicy['cookies'] }}">{{ __('seo.consent.cookie_policy') }}</a>
                    @endif
                    @if ($pgPolicy['privacy'])
                        <a href="{{ $pgPolicy['privacy'] }}">{{ __('seo.consent.privacy_policy') }}</a>
                    @endif
                </p>
            </div>
            <div class="pg-consent__actions">
                <button type="button" class="pg-consent__btn" data-consent-action="reject_all">{{ __('seo.consent.reject_all') }}</button>
                <button type="button" class="pg-consent__btn" data-consent-action="customize" aria-haspopup="dialog" aria-controls="pg-consent-dialog">{{ __('seo.consent.customize') }}</button>
                <button type="button" class="pg-consent__btn" data-consent-action="accept_all">{{ __('seo.consent.accept_all') }}</button>
            </div>
        </section>

        <div class="pg-consent__overlay" data-consent-overlay hidden>
            <div class="pg-consent__dialog" id="pg-consent-dialog" data-consent-dialog role="dialog" aria-modal="true"
                aria-labelledby="pg-consent-dialog-title" aria-describedby="pg-consent-dialog-intro" tabindex="-1">
                <header class="pg-consent__head">
                    <h2 class="pg-consent__title" id="pg-consent-dialog-title">{{ __('seo.consent.settings_title') }}</h2>
                    <button type="button" class="pg-consent__close" data-consent-action="close" aria-label="{{ __('seo.consent.close') }}">
                        <span aria-hidden="true">×</span>
                    </button>
                </header>
                <p class="pg-consent__text" id="pg-consent-dialog-intro">{{ __('seo.consent.settings_intro') }}</p>
                <form class="pg-consent__form" data-consent-form>
                    @foreach ($pgCategories as $pgCategory)
                        <div class="pg-consent__cat">
                            <div class="pg-consent__cat-head">
                                <label class="pg-consent__cat-title" for="pg-consent-{{ $pgCategory }}">{{ __('seo.consent.categories.'.$pgCategory.'.title') }}</label>
                                @if ($pgCategory === 'necessary')
                                    <span class="pg-consent__always">{{ __('seo.consent.always_on') }}</span>
                                    <input class="pg-consent__switch" type="checkbox" id="pg-consent-necessary" checked disabled
                                        aria-describedby="pg-consent-desc-necessary">
                                @else
                                    <input class="pg-consent__switch" type="checkbox" id="pg-consent-{{ $pgCategory }}" name="{{ $pgCategory }}"
                                        data-consent-category="{{ $pgCategory }}" aria-describedby="pg-consent-desc-{{ $pgCategory }}">
                                @endif
                            </div>
                            <p class="pg-consent__cat-text" id="pg-consent-desc-{{ $pgCategory }}">{{ __('seo.consent.categories.'.$pgCategory.'.text') }}</p>
                        </div>
                    @endforeach
                    <div class="pg-consent__actions">
                        <button type="button" class="pg-consent__btn" data-consent-action="reject_all">{{ __('seo.consent.reject_all') }}</button>
                        <button type="submit" class="pg-consent__btn" data-consent-action="save">{{ __('seo.consent.save') }}</button>
                        <button type="button" class="pg-consent__btn" data-consent-action="accept_all">{{ __('seo.consent.accept_all') }}</button>
                    </div>
                </form>
                @if ($pgPolicy['cookies'] || $pgPolicy['privacy'])
                    <p class="pg-consent__links">
                        @if ($pgPolicy['cookies'])
                            <a href="{{ $pgPolicy['cookies'] }}">{{ __('seo.consent.cookie_policy') }}</a>
                        @endif
                        @if ($pgPolicy['privacy'])
                            <a href="{{ $pgPolicy['privacy'] }}">{{ __('seo.consent.privacy_policy') }}</a>
                        @endif
                    </p>
                @endif
            </div>
        </div>
    </div>
    {!! \App\Services\Seo\Tracking\ViteEntry::tags(['resources/css/entries/consent.css', 'resources/js/entries/consent.js']) !!}
@endif
