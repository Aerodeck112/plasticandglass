<x-site.layout :title="$page->title" :description="$page->excerpt" :seo="$page" :breadcrumbs="[['label' => $page->title]]">
    <x-site.page-hero :title="$page->title" :lead="$page->excerpt" scene="generic">
        <div class="pg-actions">
            <a class="pg-btn pg-btn--lg" href="{{ $site->quoteUrl() }}" data-track="cta_click" data-track-location="fleets_hero">{{ __('site.fleets.cta') }}</a>
            <x-site.contact-actions size="lg" location="fleets_hero" :ghost="true" />
        </div>
    </x-site.page-hero>

    <x-site.section :title="__('site.fleets.items_title')">
        <x-site.items :items="\App\View\Site\Html::items(__('site.fleets.items'))" :columns="3" />
    </x-site.section>

    @if (filled($page->body) || $page->blocks)
        <x-site.section alt>
            <div class="pg-page-body">@include('site.partials.page-body')</div>
        </x-site.section>
    @endif

    <x-site.section :title="__('site.fleets.process_title')">
        <x-site.process :steps="\App\View\Site\Html::items(__('site.fleets.steps'))" />
    </x-site.section>

    @if ($site->services()->isNotEmpty())
        <x-site.section alt :title="__('site.about.services_title')">
            <x-site.service-catalog :services="$site->services()" />
        </x-site.section>
    @endif

    <x-site.cta-band :title="__('site.fleets.band_title')" :text="__('site.fleets.band_text')" location="fleets_footer" />
</x-site.layout>
