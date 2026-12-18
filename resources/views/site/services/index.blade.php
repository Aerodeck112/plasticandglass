<x-site.layout :title="__('site.services.title')" :description="__('site.services.description')"
    :breadcrumbs="[['label' => __('site.services.title')]]">
    <x-site.page-hero :title="__('site.services.title')" :lead="__('site.services.lead')" />
    <x-site.banner placement="services" />

    @if ($services->isEmpty())
        <x-site.section>
            <p class="pg-lead">{{ __('site.services.empty') }}</p>
            <div class="pg-actions pg-empty-actions">
                <a class="pg-btn" href="{{ route('site.contact') }}">{{ __('site.nav.contact') }}</a>
            </div>
        </x-site.section>
    @else
        @foreach ($groups as $category => $items)
            <x-site.section :title="$category !== '' && $groups->count() > 1 ? $category : null" :alt="$loop->even"
                :class="$loop->first ? '' : 'pg-section--tight'">
                <x-site.service-catalog :services="$items" :heading-level="$category !== '' && $groups->count() > 1 ? 3 : 2" />
            </x-site.section>
        @endforeach
    @endif

    <x-site.cta-band location="services_index" />
</x-site.layout>
