<x-site.layout :title="__('site.gallery.title')" :description="__('site.gallery.description')" :breadcrumbs="[['label' => __('site.gallery.title')]]">
    <x-site.page-hero :title="__('site.gallery.title')" :lead="__('site.gallery.lead')" />
    @forelse ($albums as $album)
        @php
            $photos = $album->items->pluck('media')->filter()->values();
            $captions = $album->items->filter(fn ($i) => $i->media && filled($i->caption))->mapWithKeys(fn ($i) => [$i->media_id => $i->caption])->all();
        @endphp
        <x-site.section :title="$album->title" :subtitle="$album->description" :alt="$loop->even" :id="'album-'.$album->slug">
            <x-site.gallery-grid :photos="$photos" :captions="$captions" :group="'album-'.$album->id" />
        </x-site.section>
    @empty
        <x-site.section>
            <div class="pg-empty">
                <p class="pg-lead">{{ __('site.gallery.empty') }}</p>
                <div class="pg-actions"><a class="pg-btn pg-btn--ghost" href="{{ route('site.services.index') }}">{{ __('site.cta.services') }}</a></div>
            </div>
        </x-site.section>
    @endforelse
    <x-site.cta-band location="gallery_footer" />
</x-site.layout>
