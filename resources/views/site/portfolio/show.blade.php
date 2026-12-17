@php
    $crumbs = [['label' => __('site.portfolio.title'), 'url' => route('site.portfolio.index')], ['label' => $item->title]];
    $meta = array_filter([
        __('site.portfolio.vehicle') => $item->vehicle_label,
        __('site.portfolio.service') => $item->service?->title,
        __('site.portfolio.completed') => $item->completed_on?->translatedFormat('F Y'),
    ]);
@endphp
<x-site.layout :title="$item->title" :description="$item->summary" :seo="$item" :breadcrumbs="$crumbs" :image="$item->coverMedia">
    <x-site.page-hero :title="$item->title" :lead="$item->summary" :media="$item->coverMedia">
        @if ($meta)
            <dl class="pg-page-hero__meta">
                @foreach ($meta as $label => $value)
                    <div class="pg-data"><dt class="pg-visually-hidden">{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif
    </x-site.page-hero>

    @if (filled($item->body))
        <x-site.section>
            <div class="pg-prose">{{ \App\View\Site\Html::clean($item->body) }}</div>
        </x-site.section>
    @endif

    @if ($gallery->isNotEmpty())
        <x-site.section alt :title="__('site.portfolio.gallery_title')">
            <x-site.gallery-grid :photos="$gallery" group="portfolio" />
        </x-site.section>
    @endif

    @if ($related->isNotEmpty())
        <x-site.section :title="__('site.portfolio.related_title')">
            <div class="pg-work">
                @foreach ($related as $other)
                    <x-site.work-card :item="$other" />
                @endforeach
            </div>
        </x-site.section>
    @endif

    <x-site.cta-band :service="$item->service?->is_published ? $item->service : null" location="portfolio_item_footer" />
</x-site.layout>
