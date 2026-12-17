@props(['size' => null, 'location' => 'page', 'ghost' => false])
{{-- Click-to-call / WhatsApp: rendered only when the numbers exist. data-track carries event names only – never the number. --}}
@php
    $tel = $site->telHref();
    $wa = $site->whatsappHref();
@endphp
@if ($tel)
    <a class="pg-btn {{ $ghost ? 'pg-btn--ghost' : 'pg-btn--secondary' }} {{ $size ? 'pg-btn--'.$size : '' }}" href="{{ $tel }}"
        data-track="phone_click" data-track-location="{{ $location }}">
        <x-site.icon name="phone" />
        <span><span class="pg-visually-hidden">{{ __('site.contact.call') }} </span>{{ $site->company('phone') }}</span>
    </a>
@endif
@if ($wa)
    <a class="pg-btn pg-btn--ghost {{ $size ? 'pg-btn--'.$size : '' }}" href="{{ $wa }}" target="_blank" rel="noopener noreferrer"
        data-track="whatsapp_click" data-track-location="{{ $location }}">
        <x-site.icon name="whatsapp" />
        <span>WhatsApp</span>
    </a>
@endif
