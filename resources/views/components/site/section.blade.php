@props([
    'title' => null,
    'subtitle' => null,
    'id' => null,
    'dark' => false,
    'alt' => false,
    'level' => 2,
    'wide' => false,
])
@php $headingId = $id ? $id.'-titlu' : null; @endphp
<section {{ $attributes->class(['pg-section', 'pg-theme-dark' => $dark, 'pg-section--alt' => $alt]) }}
    @if ($id) id="{{ $id }}" @endif
    @if ($headingId && $title) aria-labelledby="{{ $headingId }}" @endif>
    <div @class(['pg-container', 'pg-container--wide' => $wide])>
        @if ($title || isset($aside))
            <header class="pg-section__head">
                <div class="pg-section__titles">
                    @if ($title)
                        <h{{ $level }} class="pg-h2" @if ($headingId) id="{{ $headingId }}" @endif>{{ $title }}</h{{ $level }}>
                    @endif
                    @if ($subtitle)
                        <p class="pg-lead">{{ $subtitle }}</p>
                    @endif
                </div>
                @isset($aside)
                    <div class="pg-section__aside">{{ $aside }}</div>
                @endisset
            </header>
        @endif
        {{ $slot }}
    </div>
</section>
