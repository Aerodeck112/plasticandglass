@php
    $site = $site ?? app(\App\View\Site\SiteData::class);
    $services = $site->services();
@endphp
<x-site.layout :title="__('site.404.title')" :noindex="true" body-class="pg-page-404">
    <x-site.page-hero :title="__('site.404.title')" :lead="__('site.404.lead')" kicker="404" />
    <x-site.section>
        <div class="pg-split">
            <div class="pg-stack" data-pg-module="service-search">
                <h2 class="pg-h3">{{ __('site.404.search_title') }}</h2>
                @if ($services->isNotEmpty())
                    <div class="pg-field" hidden data-search-box>
                        <label class="pg-label" for="s404">{{ __('site.404.search_label') }}</label>
                        <div class="pg-searchinput">
                            <x-site.icon name="search" />
                            <input class="pg-input" type="search" id="s404" autocomplete="off" data-search-input>
                        </div>
                    </div>
                    <ul class="pg-linklist pg-linklist--stack">
                        @foreach ($services as $service)
                            <li data-search-item><a href="{{ route('site.services.show', $service->slug) }}">
                                <x-site.icon :name="\App\View\Site\Icons::forService($service)" /><span>{{ $service->title }}</span>
                            </a></li>
                        @endforeach
                    </ul>
                    <p class="pg-hint" hidden data-search-empty role="status">{{ __('site.404.search_none') }}</p>
                @else
                    <p>{{ __('site.services.empty') }}</p>
                @endif
            </div>
            <div class="pg-stack">
                <h2 class="pg-h3">{{ __('site.404.links_title') }}</h2>
                <ul class="pg-linklist pg-linklist--stack">
                    <li><a href="{{ route('site.home') }}"><x-site.icon name="arrow-right" /><span>{{ __('site.nav.home') }}</span></a></li>
                    <li><a href="{{ route('site.services.index') }}"><x-site.icon name="arrow-right" /><span>{{ __('site.nav.services') }}</span></a></li>
                    <li><a href="{{ $site->quoteUrl() }}"><x-site.icon name="arrow-right" /><span>{{ __('site.cta.quote') }}</span></a></li>
                    <li><a href="{{ route('site.faq') }}"><x-site.icon name="arrow-right" /><span>{{ __('site.nav.faq') }}</span></a></li>
                    <li><a href="{{ route('site.contact') }}"><x-site.icon name="arrow-right" /><span>{{ __('site.nav.contact') }}</span></a></li>
                </ul>
                <div class="pg-actions"><x-site.contact-actions location="404" :ghost="true" /></div>
            </div>
        </div>
    </x-site.section>
</x-site.layout>
