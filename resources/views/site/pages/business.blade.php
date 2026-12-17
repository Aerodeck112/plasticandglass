<x-site.layout :title="$page->title" :description="$page->excerpt" :seo="$page" :breadcrumbs="[['label' => $page->title]]">
    <x-site.page-hero :title="$page->title" :lead="$page->excerpt" scene="generic">
        <div class="pg-actions">
            <a class="pg-btn pg-btn--lg" href="{{ $site->quoteUrl() }}" data-track="cta_click" data-track-location="business_hero">{{ __('site.business.cta') }}</a>
            <x-site.contact-actions size="lg" location="business_hero" :ghost="true" />
        </div>
    </x-site.page-hero>

    <x-site.section :title="__('site.business.items_title')">
        <x-site.items :items="\App\View\Site\Html::items(__('site.business.items'))" :columns="3" />
    </x-site.section>

    @if (filled($page->body) || $page->blocks)
        <x-site.section alt>
            <div class="pg-page-body">@include('site.partials.page-body')</div>
        </x-site.section>
    @endif

    <x-site.section :title="__('site.business.process_title')">
        <x-site.process :steps="\App\View\Site\Html::items(__('site.business.steps'))" />
    </x-site.section>

    @if ($site->services()->isNotEmpty())
        <x-site.section alt :title="__('site.about.services_title')">
            <x-site.service-catalog :services="$site->services()" />
        </x-site.section>
    @endif

    <x-site.cta-band :title="__('site.business.band_title')" :text="__('site.business.band_text')" location="business_footer" />
</x-site.layout>
