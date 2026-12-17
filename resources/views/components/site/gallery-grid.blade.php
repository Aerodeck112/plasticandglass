@props(['photos' => [], 'captions' => [], 'group' => 'g'])
{{-- Thumbnails open in the accessible lightbox (resources/js/site/lightbox.js); without JS each links to the full image. --}}
<ul {{ $attributes->class('pg-gallery') }} data-pg-module="lightbox" data-group="{{ $group }}"
    data-sprite="{{ \App\View\Site\Icons::url() }}" data-dialog="{{ __('site.gallery.dialog') }}" data-close="{{ __('site.gallery.close') }}"
    data-prev="{{ __('site.gallery.prev') }}" data-next="{{ __('site.gallery.next') }}" data-counter="{{ __('site.gallery.counter', ['n' => ':n', 'total' => ':total']) }}">
    @foreach ($photos as $photo)
        @php
            $caption = $captions[$photo->id] ?? null;
            $large = $photo->variantUrl('webp_1600');
        @endphp
        <li>
            <a class="pg-gallery__link" href="{{ $large }}" data-lightbox data-caption="{{ $caption ?: $photo->alt }}"
                @if ($photo->width && $photo->height) data-w="{{ $photo->width }}" data-h="{{ $photo->height }}" @endif>
                <x-site.picture :media="$photo" ratio="1x1" sizes="(min-width: 64em) 20vw, (min-width: 40em) 33vw, 50vw"
                    :alt="$photo->alt ?: ($caption ?: __('site.gallery.photo_alt', ['n' => $loop->iteration]))" />
                <span class="pg-gallery__zoom" aria-hidden="true"><x-site.icon name="expand" /></span>
            </a>
        </li>
    @endforeach
</ul>
