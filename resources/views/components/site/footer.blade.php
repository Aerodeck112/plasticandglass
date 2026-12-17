@php
    $columns = $site->footerColumns();
    $legal = $site->legalLinks();
    $schedule = $site->schedule();
    $address = $site->addressLine();
    $socials = $site->socials();
    $identity = array_filter([
        $site->company('legal_name'),
        $site->company('cui') ? __('site.footer.cui', ['value' => $site->company('cui')]) : null,
        $site->company('reg_com') ? __('site.footer.reg_com', ['value' => $site->company('reg_com')]) : null,
    ]);
    $directions = $site->url('maps_url');
@endphp
<footer class="pg-footer pg-theme-dark">
    <div class="pg-container pg-container--wide">
        <div class="pg-footer__grid">
            <div class="pg-footer__brand">
                <x-site.logo loading="lazy" />
                @if ($site->tagline())
                    <p class="pg-footer__tagline">{{ $site->tagline() }}</p>
                @endif
                @if ($socials)
                    <ul class="pg-footer__social">
                        @foreach ($socials as $network => $url)
                            <li>
                                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" data-track="social_click" data-track-location="footer">
                                    <x-site.icon :name="$network" />
                                    <span class="pg-visually-hidden">{{ ucfirst($network) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @if ($address || $site->telHref() || $site->mailHref() || $schedule)
                <div class="pg-footer__col">
                    <h2 class="pg-footer__title">{{ __('site.footer.contact') }}</h2>
                    <address class="pg-footer__nap">
                        @if ($address)
                            <p>
                                {{ $address }}
                                @if ($directions)
                                    <br><a href="{{ $directions }}" target="_blank" rel="noopener noreferrer" data-track="directions_click" data-track-location="footer">{{ __('site.contact.directions') }}</a>
                                @endif
                            </p>
                        @endif
                        @if ($tel = $site->telHref())
                            <p><a href="{{ $tel }}" data-track="phone_click" data-track-location="footer">{{ $site->company('phone') }}</a>
                                @if ($alt = $site->telHref('phone_alt'))
                                    <br><a href="{{ $alt }}" data-track="phone_click" data-track-location="footer">{{ $site->company('phone_alt') }}</a>
                                @endif
                            </p>
                        @endif
                        @if ($mail = $site->mailHref())
                            <p><a href="{{ $mail }}" data-track="email_click" data-track-location="footer">{{ $site->company('email') }}</a></p>
                        @endif
                    </address>
                    @if ($schedule)
                        <h3 class="pg-footer__subtitle">{{ __('site.contact.schedule') }}</h3>
                        <x-site.schedule :rows="$schedule" />
                    @endif
                </div>
            @endif

            @foreach ($columns as $column)
                <nav class="pg-footer__col" aria-label="{{ $column['title'] }}">
                    <h2 class="pg-footer__title">{{ $column['title'] }}</h2>
                    <ul class="pg-footer__links">
                        @foreach ($column['items'] as $item)
                            <li><a href="{{ $item['url'] }}" @if (($item['target'] ?? '') === '_blank' || ($item['external'] ?? false)) target="_blank" rel="noopener" @endif>{{ $item['label'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endforeach
        </div>

        <div class="pg-footer__base">
            <p class="pg-footer__legalname">
                © {{ now()->year }} {{ $identity ? implode(' · ', $identity) : $site->name() }}
            </p>
            @if ($legal)
                <nav aria-label="{{ __('site.footer.legal') }}">
                    <ul class="pg-footer__legal">
                        @foreach ($legal as $item)
                            <li><a href="{{ $item['url'] }}" @if (($item['target'] ?? '') === '_blank' || ($item['external'] ?? false)) target="_blank" rel="noopener" @endif>{{ $item['label'] }}@if ($item['external'] ?? false)<x-site.icon name="external" />@endif</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
    </div>
</footer>
