<x-site.layout :title="__('site.ba.title')" :description="__('site.ba.description')" :breadcrumbs="[['label' => __('site.ba.title')]]">
    <x-site.page-hero :title="__('site.ba.title')" :lead="__('site.ba.lead')" />
    <x-site.section>
        @if ($pairs->isNotEmpty())
            <div @class(['pg-ba-grid', 'pg-ba-grid--single' => $pairs->count() === 1])>
                @foreach ($pairs as $pair)
                    <x-site.before-after :pair="$pair" :heading-level="2" />
                @endforeach
            </div>
        @else
            <div class="pg-ba-grid pg-ba-grid--single">
                <x-site.before-after :heading-level="2" />
            </div>
            <p class="pg-note pg-note--block"><x-site.icon name="info" /><span>{{ __('site.ba.empty') }}</span></p>
        @endif
    </x-site.section>
    <x-site.cta-band location="before_after_footer" />
</x-site.layout>
