@props([
    'title',
    'lead' => null,
    'media' => null,       // Media → photo on the right
    'scene' => null,       // scene variant when there is no photo (windshield|bumper|bodywork|diagnostic|generic)
    'kicker' => null,
    'priority' => true,
])
@php $split = $media || $scene; @endphp
<header {{ $attributes->class(['pg-page-hero', 'pg-theme-dark', 'pg-page-hero--split' => $split]) }}>
    <div class="pg-container pg-container--wide pg-page-hero__grid">
        <div class="pg-page-hero__copy">
            @if ($kicker)
                <p class="pg-slide__kicker">{{ $kicker }}</p>
            @endif
            <h1 class="pg-h1">{{ $title }}</h1>
            @if (filled($lead))
                <p class="pg-lead">{{ $lead }}</p>
            @endif
            {{ $slot }}
        </div>
        @if ($split)
            <div class="pg-page-hero__media">
                @if ($media)
                    <x-site.picture :media="$media" :priority="$priority" sizes="(min-width: 60em) 50vw, 100vw" />
                @else
                    <x-site.scene :variant="$scene" uid="ph" />
                @endif
            </div>
        @endif
    </div>
</header>
