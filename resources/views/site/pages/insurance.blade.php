@php $steps = \App\View\Site\Html::items(__('site.insurance.steps')); @endphp
<x-site.layout :title="$page->title" :description="$page->excerpt" :seo="$page" :breadcrumbs="[['label' => $page->title]]">
    <x-site.page-hero :title="$page->title" :lead="$page->excerpt">
        <div class="pg-actions">
            <a class="pg-btn pg-btn--lg" href="{{ $site->claimUrl() }}" data-track="cta_click" data-track-location="insurance_hero">
                <x-site.icon name="camera" /><span>{{ __('site.home.insurance.cta') }}</span>
            </a>
            <x-site.contact-actions size="lg" location="insurance_hero" :ghost="true" />
        </div>
    </x-site.page-hero>

    {{-- Structure provided by the site: a transparent, conditional explanation of the process. Text above/below comes from the CMS. --}}
    <x-site.section :title="__('site.insurance.process_title')" :subtitle="__('site.insurance.process_lead')">
        <x-site.process :steps="$steps" />
        <p class="pg-note pg-note--block"><x-site.icon name="info" /><span>{{ __('site.insurance.disclaimer') }}</span></p>
    </x-site.section>

    @if (filled($page->body) || $page->blocks)
        <x-site.section alt>
            <div class="pg-page-body">@include('site.partials.page-body')</div>
        </x-site.section>
    @endif

    <x-site.section :title="__('site.insurance.docs_title')" :subtitle="__('site.insurance.docs_lead')">
        <ul class="pg-ticks pg-ticks--cols">
            @foreach ((array) __('site.insurance.docs') as $doc)
                <li><x-site.icon name="document" /><span>{{ $doc }}</span></li>
            @endforeach
        </ul>
    </x-site.section>

    @if ($faqs->isNotEmpty())
        <x-site.section alt :title="__('site.faq.title')">
            <x-site.faq-list :faqs="$faqs" class="pg-faq--wide" />
        </x-site.section>
    @endif

    <x-site.cta-band :claim="true" :title="__('site.insurance.band_title')" :text="__('site.insurance.band_text')" location="insurance_footer" />
</x-site.layout>
