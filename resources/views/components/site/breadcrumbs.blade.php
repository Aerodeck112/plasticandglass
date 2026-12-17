@props(['items' => []])
@php
    // items: [['label' => 'Servicii', 'url' => '/servicii'], ['label' => 'Pagina curentă']]
    $items = array_values(array_filter($items, fn ($item) => filled($item['label'] ?? null)));
@endphp
@if ($items)
<nav {{ $attributes->class('pg-crumbs') }} aria-label="{{ __('site.a11y.breadcrumbs') }}">
    <ol>
        <li><a href="{{ route('site.home') }}">{{ __('site.nav.home') }}</a></li>
        @foreach ($items as $item)
            <li>
                @if (! $loop->last && filled($item['url'] ?? null))
                    <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                @else
                    <span @if ($loop->last) aria-current="page" @endif>{{ $item['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
@endif
