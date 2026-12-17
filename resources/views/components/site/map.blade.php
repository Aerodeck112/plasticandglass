{{-- Consent-first map: nothing is requested from a third party until the visitor presses the button. --}}
@php
    $embed = $site->url('maps_embed_url');
    $directions = $site->url('maps_url');
    $address = $site->addressLine();
    // Only well-known map hosts may be framed.
    if ($embed && ! preg_match('#^https://(www\.google\.com/maps/embed|maps\.google\.com/maps|www\.openstreetmap\.org/export/embed\.html)#', $embed)) {
        $embed = null;
    }
@endphp
@if ($address || $embed || $directions)
<div {{ $attributes->class('pg-map pg-theme-dark') }} data-pg-module="map" @if ($embed) data-embed="{{ $embed }}" @endif
    data-title="{{ __('site.map.title', ['name' => $site->name()]) }}">
    <svg class="pg-map__art" viewBox="0 0 640 420" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
        <rect width="640" height="420" fill="#1a1d21"/>
        <g stroke="#fff" stroke-opacity=".07" fill="none">
            <path d="M0 60h640M0 140h640M0 220h640M0 300h640M0 380h640M80 0v420M180 0v420M280 0v420M380 0v420M480 0v420M580 0v420"/>
        </g>
        <g fill="none" stroke="#454b52" stroke-linecap="round">
            <path d="M-20 330C120 300 210 250 330 210S560 120 660 70" stroke-width="18"/>
            <path d="M120-20C150 90 240 150 330 210S470 330 500 440" stroke-width="12"/>
            <path d="M-20 120C90 130 180 170 330 210" stroke-width="7"/>
            <path d="M330 210C420 230 540 250 660 250" stroke-width="7"/>
        </g>
        <g transform="translate(330 210)">
            <circle r="44" fill="#f00809" fill-opacity=".16"/>
            <circle r="20" fill="#f00809" fill-opacity=".3"/>
            <path d="M0-46c15 0 26 11 26 25C26-6 15 6 0 22-15 6-26-6-26-21c0-14 11-25 26-25Z" fill="#f00809" transform="translate(0 -20)"/>
            <circle cy="-42" r="9" fill="#fff"/>
        </g>
    </svg>
    <div class="pg-map__panel">
        @if ($address)
            <p class="pg-map__address">{{ $address }}</p>
        @endif
        <div class="pg-actions">
            @if ($embed)
                <button class="pg-btn pg-btn--secondary" type="button" data-map-load data-track="map_load" data-track-location="map">
                    <x-site.icon name="pin" /><span>{{ __('site.map.load') }}</span>
                </button>
            @endif
            @if ($directions)
                <a class="pg-btn pg-btn--ghost" href="{{ $directions }}" target="_blank" rel="noopener noreferrer" data-track="directions_click" data-track-location="map">
                    <x-site.icon name="route" /><span>{{ __('site.contact.directions') }}</span>
                </a>
            @endif
        </div>
        @if ($embed)
            <p class="pg-map__note">{{ __('site.map.notice') }}</p>
        @endif
    </div>
</div>
@endif
