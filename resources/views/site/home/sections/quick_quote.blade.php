<x-site.section id="oferta-rapida" :title="$title" :subtitle="$subtitle" dark>
    <div class="pg-split pg-split--form">
        <div class="pg-stack">
            @if (filled($content['text'] ?? null))
                <p class="pg-lead">{{ $content['text'] }}</p>
            @endif
            <x-site.items :items="$items" :columns="1" />
        </div>
        <div class="pg-formbox">
            @if (view()->exists('forms.partials.quick-quote'))
                @include('forms.partials.quick-quote')
            @else
                <div class="pg-stack">
                    <p>{{ __('site.home.quick_quote.fallback') }}</p>
                    <div class="pg-actions">
                        <a class="pg-btn pg-btn--lg" href="{{ $site->quoteUrl() }}" data-track="cta_click" data-track-location="home_quick_quote">{{ __('site.cta.quote') }}</a>
                        <x-site.contact-actions size="lg" location="home_quick_quote" :ghost="true" />
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-site.section>
