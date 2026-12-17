@props(['loading' => 'eager'])
{{-- Original logo artwork (white silhouette + red bands) – always on a dark plate. --}}
<picture class="pg-logo">
    <source type="image/webp" srcset="/img/brand/logo-220.webp 1x, /img/brand/logo-440.webp 2x">
    <img src="/img/brand/logo-220.png" srcset="/img/brand/logo-440.png 2x" width="190" height="83"
        alt="{{ $site->name() }}" loading="{{ $loading }}" decoding="async">
</picture>
