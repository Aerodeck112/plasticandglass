<x-site.layout :title="__('site.portfolio.title')" :description="__('site.portfolio.description')"
    :breadcrumbs="[['label' => __('site.portfolio.title')]]" :noindex="filled($activeService)">
    <x-site.page-hero :title="__('site.portfolio.title')" :lead="__('site.portfolio.lead')" />
    <x-site.section>
        @if ($services->count() > 1)
            <nav class="pg-filter" aria-label="{{ __('site.portfolio.filter') }}">
                <a class="pg-filter__item" href="{{ route('site.portfolio.index') }}" @if (! $activeService) aria-current="true" @endif>{{ __('site.portfolio.all') }}</a>
                @foreach ($services as $service)
                    <a class="pg-filter__item" href="{{ route('site.portfolio.index', ['serviciu' => $service->slug]) }}"
                        @if ($activeService === $service->slug) aria-current="true" @endif>{{ $service->short_title ?: $service->title }}</a>
                @endforeach
            </nav>
        @endif
        @if ($items->isEmpty())
            <div class="pg-empty">
                <p class="pg-lead">{{ __('site.portfolio.empty') }}</p>
                <div class="pg-actions">
                    <a class="pg-btn pg-btn--ghost" href="{{ route('site.gallery') }}">{{ __('site.nav.gallery') }}</a>
                    <a class="pg-btn pg-btn--ghost" href="{{ route('site.before-after') }}">{{ __('site.nav.before_after') }}</a>
                </div>
            </div>
        @else
            <div class="pg-work">
                @foreach ($items as $item)
                    <x-site.work-card :item="$item" :heading-level="2" />
                @endforeach
            </div>
            {{ $items->links('site.partials.pagination') }}
        @endif
    </x-site.section>
    <x-site.cta-band location="portfolio_footer" />
</x-site.layout>
