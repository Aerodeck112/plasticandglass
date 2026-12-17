<x-site.layout :title="__('forms.thanks.title')" :noindex="true" :crumbs-visible="false">
    <x-slot:head>
        @vite(['resources/css/entries/forms.css', 'resources/js/entries/forms.js'])
    </x-slot:head>
    <section class="pg-section pg-form-page">
        <div class="pg-container pg-form-page__inner">
            <div class="pg-form-thanks" data-pg-thanks @if ($track) data-pg-track="{{ json_encode($track) }}" @endif>
                <h1 class="pg-h1" tabindex="-1" data-pg-thanks-title>{{ __('forms.thanks.heading') }}</h1>
                <p class="pg-lead">{{ $result['message'] }}</p>
                <div class="pg-form-thanks__ref">
                    <span class="pg-form-thanks__ref-label">{{ __('forms.thanks.reference_label') }}</span>
                    <strong class="pg-form-thanks__ref-value" data-testid="request-reference">{{ $result['reference'] }}</strong>
                </div>
                <p>{{ __('forms.thanks.reference_hint') }}</p>
                <p class="pg-hint">{{ __('forms.thanks.email_hint') }}</p>
                <p class="pg-form-thanks__actions">
                    <a class="pg-btn" href="{{ url('/') }}">{{ __('forms.thanks.home') }}</a>
                    @if (Route::has('portal.login'))
                        <a class="pg-btn pg-btn--ghost" href="{{ route('portal.login') }}">{{ __('forms.thanks.portal') }}</a>
                    @endif
                </p>
            </div>
        </div>
    </section>
</x-site.layout>
