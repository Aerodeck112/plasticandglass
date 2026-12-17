@props(['title' => null, 'text' => null, 'service' => null, 'claim' => false, 'location' => 'cta_band'])
{{-- Closing call to action used at the end of inner pages. --}}
<section {{ $attributes->class('pg-cta-band pg-theme-dark') }} aria-labelledby="cta-band-title">
    <div class="pg-container pg-cta-band__inner">
        <div class="pg-stack">
            <h2 class="pg-h2" id="cta-band-title">{{ $title ?: __('site.cta.band_title') }}</h2>
            <p class="pg-lead">{{ $text ?: __('site.cta.band_text') }}</p>
        </div>
        <div class="pg-actions">
            @if ($claim)
                <a class="pg-btn pg-btn--lg" href="{{ $site->claimUrl() }}" data-track="cta_click" data-track-location="{{ $location }}">
                    <x-site.icon name="camera" /><span>{{ __('site.home.insurance.cta') }}</span>
                </a>
            @else
                <a class="pg-btn pg-btn--lg" href="{{ $site->quoteUrl($service) }}" data-track="cta_click" data-track-location="{{ $location }}">{{ __('site.cta.quote') }}</a>
            @endif
            @if ($appointment = $site->appointmentUrl())
                <a class="pg-btn pg-btn--lg pg-btn--ghost" href="{{ $appointment }}" data-track="cta_click" data-track-location="{{ $location }}">{{ __('site.cta.appointment') }}</a>
            @endif
            <x-site.contact-actions size="lg" :location="$location" :ghost="true" />
        </div>
    </div>
</section>
