@php
    $animation = $service->animation?->value;
    $crumbs = [['label' => __('site.services.title'), 'url' => route('site.services.index')], ['label' => $service->short_title ?: $service->title]];
    $quoteUrl = $site->quoteUrl($service);
    $isClaimish = str_contains($service->slug, 'daun') || str_contains($service->slug, 'constat');
@endphp
<x-site.layout :title="$service->title" :description="$service->excerpt" :seo="$service" :breadcrumbs="$crumbs" :image="$service->heroMedia"
    body-class="pg-page-service has-sticky-cta">
    <x-site.page-hero :title="$service->title" :lead="$service->excerpt" :media="$service->heroMedia" :scene="$animation ?: 'generic'"
        :kicker="filled($service->category) ? $service->category : null">
        <div class="pg-actions">
            <a class="pg-btn pg-btn--lg" href="{{ $quoteUrl }}" data-track="cta_click" data-track-location="service_hero">{{ __('site.cta.quote_service') }}</a>
            <x-site.contact-actions size="lg" location="service_hero" :ghost="true" />
        </div>
    </x-site.page-hero>

    @if (filled($service->body) || $benefits)
        <x-site.section>
            <div class="pg-with-aside">
                <div class="pg-stack">
                    @if (filled($service->body))
                        <div class="pg-prose">{{ \App\View\Site\Html::clean($service->body) }}</div>
                    @endif
                </div>
                <aside class="pg-aside-card" aria-label="{{ __('site.services.aside_label') }}">
                    <p class="pg-h3">{{ __('site.services.aside_title') }}</p>
                    <p>{{ __('site.services.aside_text') }}</p>
                    <a class="pg-btn pg-btn--block" href="{{ $quoteUrl }}" data-track="cta_click" data-track-location="service_aside">{{ __('site.cta.quote_service') }}</a>
                    @if ($isClaimish || $site->routeIf('forms.claim'))
                        <a class="pg-btn pg-btn--ghost pg-btn--block" href="{{ $site->claimUrl() }}" data-track="cta_click" data-track-location="service_aside">{{ __('site.cta.claim') }}</a>
                    @endif
                    @if ($appointment = $site->appointmentUrl())
                        <a class="pg-btn pg-btn--ghost pg-btn--block" href="{{ $appointment }}" data-track="cta_click" data-track-location="service_aside">{{ __('site.cta.appointment') }}</a>
                    @endif
                    @if ($tel = $site->telHref())
                        <a class="pg-aside-card__phone" href="{{ $tel }}" data-track="phone_click" data-track-location="service_aside">
                            <x-site.icon name="phone" /><span>{{ $site->company('phone') }}</span>
                        </a>
                    @endif
                </aside>
            </div>
        </x-site.section>
    @endif

    @if ($animation)
        <x-site.section alt id="ilustratie" :title="__('site.services.anim_title')">
            @if ($animation === 'bodywork')
                <x-site.anim.bodywork :service="$service" :heading-level="3" :pair="$pairs->first()" />
            @else
                <x-dynamic-component :component="'site.anim.'.$animation" :service="$service" :heading-level="3" />
            @endif
        </x-site.section>
    @endif

    @if ($steps)
        <x-site.section id="etape" :title="__('site.services.steps_title')">
            <x-site.process :steps="$steps" />
        </x-site.section>
    @endif

    @if ($benefits)
        <x-site.section alt id="beneficii" :title="__('site.services.benefits_title')">
            <x-site.items :items="$benefits" :columns="3" />
        </x-site.section>
    @endif

    @php $restPairs = $animation === 'bodywork' ? $pairs->skip(1) : $pairs; @endphp
    @if ($restPairs->isNotEmpty())
        <x-site.section id="rezultate" :title="__('site.services.results_title')">
            <div @class(['pg-ba-grid', 'pg-ba-grid--single' => $restPairs->count() === 1])>
                @foreach ($restPairs as $pair)
                    <x-site.before-after :pair="$pair" :heading-level="3" />
                @endforeach
            </div>
        </x-site.section>
    @endif

    @if ($portfolio->isNotEmpty())
        <x-site.section id="lucrari" :title="__('site.services.portfolio_title')">
            <div class="pg-work">
                @foreach ($portfolio as $item)
                    <x-site.work-card :item="$item" />
                @endforeach
            </div>
        </x-site.section>
    @endif

    @if ($faqs->isNotEmpty())
        <x-site.section alt id="intrebari" :title="__('site.services.faq_title')">
            <x-site.faq-list :faqs="$faqs" class="pg-faq--wide" />
        </x-site.section>
    @endif

    @if ($others->isNotEmpty())
        <x-site.section id="alte-servicii" :title="__('site.services.others_title')">
            <ul class="pg-linklist">
                @foreach ($others as $other)
                    <li><a href="{{ route('site.services.show', $other->slug) }}">
                        <x-site.icon :name="\App\View\Site\Icons::forService($other)" /><span>{{ $other->short_title ?: $other->title }}</span>
                    </a></li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    @if ($articles->isNotEmpty())
        <x-site.section alt id="articole" :title="__('site.services.articles_title')">
            <div class="pg-posts">
                @foreach ($articles as $article)
                    <x-site.post-card :post="$article" :heading-level="3" />
                @endforeach
            </div>
        </x-site.section>
    @endif

    <x-site.cta-band :service="$service" location="service_footer" />

    {{-- Sticky call to action (small screens): always one tap away from the right form. --}}
    <div class="pg-sticky-cta pg-theme-dark pg-no-print">
        @if ($tel = $site->telHref())
            <a class="pg-btn pg-btn--ghost" href="{{ $tel }}" data-track="phone_click" data-track-location="sticky">
                <x-site.icon name="phone" /><span>{{ __('site.contact.call_short') }}</span>
            </a>
        @endif
        <a class="pg-btn" href="{{ $quoteUrl }}" data-track="cta_click" data-track-location="sticky">{{ __('site.cta.quote_service') }}</a>
    </div>
</x-site.layout>
