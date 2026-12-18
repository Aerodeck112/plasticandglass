@props(['loading' => 'eager'])
{{-- Vector trace of the original logo artwork (white silhouette + red bands) – always on a dark plate.
     A dark-on-light variant exists at /img/brand/logo-dark.svg. --}}
<span class="pg-logo">
    <img src="/img/brand/logo.svg" width="190" height="85"
        alt="{{ $site->name() }}" loading="{{ $loading }}" decoding="async">
</span>
