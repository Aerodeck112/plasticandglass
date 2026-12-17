@props(['steps' => [], 'headingLevel' => 3])
{{-- A real sequence: numbered, connected by a measured line. --}}
@if ($steps)
<ol {{ $attributes->class('pg-process') }}>
    @foreach ($steps as $step)
        <li class="pg-process__step">
            <span class="pg-process__num" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
            <h{{ $headingLevel }} class="pg-process__title">{{ $step['title'] }}</h{{ $headingLevel }}>
            @if ($step['text'] ?? null)
                <p class="pg-process__text">{{ $step['text'] }}</p>
            @endif
        </li>
    @endforeach
</ol>
@endif
