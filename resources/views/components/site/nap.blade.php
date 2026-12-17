@props(['location' => 'contact', 'schedule' => true])
{{-- Name / address / phone block. Every row disappears when its setting is empty. --}}
@php
    $address = $site->addressLine();
    $directions = $site->url('maps_url');
    $rows = $schedule ? $site->schedule() : [];
@endphp
@if ($address || $site->telHref() || $site->mailHref() || $site->whatsappHref() || $rows)
<address {{ $attributes->class('pg-nap') }}>
    <dl class="pg-nap__list">
        @if ($address)
            <div class="pg-nap__row">
                <dt><x-site.icon name="pin" /><span>{{ __('site.contact.address') }}</span></dt>
                <dd>
                    {{ $address }}
                    @if ($directions)
                        <a class="pg-nap__sub" href="{{ $directions }}" target="_blank" rel="noopener noreferrer" data-track="directions_click" data-track-location="{{ $location }}">{{ __('site.contact.directions') }}</a>
                    @endif
                </dd>
            </div>
        @endif
        @if ($tel = $site->telHref())
            <div class="pg-nap__row">
                <dt><x-site.icon name="phone" /><span>{{ __('site.contact.phone') }}</span></dt>
                <dd>
                    <a class="pg-nap__big" href="{{ $tel }}" data-track="phone_click" data-track-location="{{ $location }}">{{ $site->company('phone') }}</a>
                    @if ($alt = $site->telHref('phone_alt'))
                        <a class="pg-nap__sub" href="{{ $alt }}" data-track="phone_click" data-track-location="{{ $location }}">{{ $site->company('phone_alt') }}</a>
                    @endif
                </dd>
            </div>
        @endif
        @if ($wa = $site->whatsappHref())
            <div class="pg-nap__row">
                <dt><x-site.icon name="whatsapp" /><span>WhatsApp</span></dt>
                <dd><a href="{{ $wa }}" target="_blank" rel="noopener noreferrer" data-track="whatsapp_click" data-track-location="{{ $location }}">{{ __('site.contact.whatsapp_write') }}</a></dd>
            </div>
        @endif
        @if ($mail = $site->mailHref())
            <div class="pg-nap__row">
                <dt><x-site.icon name="mail" /><span>{{ __('site.contact.email') }}</span></dt>
                <dd><a href="{{ $mail }}" data-track="email_click" data-track-location="{{ $location }}">{{ $site->company('email') }}</a></dd>
            </div>
        @endif
        @if ($rows)
            <div class="pg-nap__row">
                <dt><x-site.icon name="clock" /><span>{{ __('site.contact.schedule') }}</span></dt>
                <dd><x-site.schedule :rows="$rows" /></dd>
            </div>
        @endif
    </dl>
</address>
@endif
