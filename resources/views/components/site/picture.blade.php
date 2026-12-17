@props([
    'media' => null,
    'alt' => null,          // overrides media alt; pass '' for decorative images
    'sizes' => '100vw',
    'priority' => false,    // true for the LCP image only: eager + fetchpriority=high
    'ratio' => null,        // optional crop class suffix: 16x9, 4x3, 3x2, 1x1, 3x4, 21x9
    'mobile' => null,       // optional Media used below 48em (art direction)
])
@php
    $pic = \App\View\Site\Picture::data($media);
    $mob = $mobile ? \App\View\Site\Picture::data($mobile) : null;
@endphp
@if ($pic)
<picture {{ $attributes->class(['pg-picture', $ratio ? 'pg-picture--'.$ratio : null]) }}>
    @if ($mob)
        @foreach ($mob['sources'] as $source)
            <source media="(max-width: 47.99em)" type="{{ $source['type'] }}" srcset="{{ $source['srcset'] }}" sizes="100vw">
        @endforeach
        @if (! $mob['sources'])
            <source media="(max-width: 47.99em)" srcset="{{ $mob['fallbackSrcset'] ?? $mob['src'] }}" sizes="100vw">
        @endif
    @endif
    @foreach ($pic['sources'] as $source)
        <source type="{{ $source['type'] }}" srcset="{{ $source['srcset'] }}" sizes="{{ $sizes }}">
    @endforeach
    <img src="{{ $pic['src'] }}"
        @if ($pic['fallbackSrcset']) srcset="{{ $pic['fallbackSrcset'] }}" sizes="{{ $sizes }}" @endif
        alt="{{ $alt ?? $pic['alt'] }}"
        @if ($pic['width'] && $pic['height']) width="{{ $pic['width'] }}" height="{{ $pic['height'] }}" @endif
        @if ($priority) fetchpriority="high" loading="eager" decoding="sync" @else loading="lazy" decoding="async" @endif>
</picture>
@endif
