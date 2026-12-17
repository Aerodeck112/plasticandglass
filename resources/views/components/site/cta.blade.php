@props(['label' => null, 'url' => null, 'variant' => 'ghost', 'location' => 'section', 'arrow' => false])
@php $href = \App\View\Site\Html::safeUrl($url); @endphp
@if ($href && filled($label))
    <a {{ $attributes->class(['pg-btn', $variant ? 'pg-btn--'.$variant : null]) }} href="{{ $href }}"
        data-track="cta_click" data-track-location="{{ $location }}">
        <span>{{ $label }}</span>
        @if ($arrow)<x-site.icon name="arrow-right" />@endif
    </a>
@endif
