@props(['item', 'feature' => false, 'headingLevel' => 3])
<article {{ $attributes->class(['pg-workcard', 'pg-workcard--feature' => $feature]) }}>
    <a class="pg-workcard__link" href="{{ route('site.portfolio.show', $item->slug) }}">
        @if ($item->coverMedia)
            <x-site.picture :media="$item->coverMedia" :ratio="$feature ? '4x3' : '3x2'" sizes="(min-width: 64em) {{ $feature ? '50vw' : '25vw' }}, (min-width: 40em) 50vw, 100vw" />
        @else
            <span class="pg-workcard__blank pg-picture pg-picture--{{ $feature ? '4x3' : '3x2' }}" aria-hidden="true"><x-site.icon name="car" /></span>
        @endif
        <span class="pg-workcard__body">
            <span class="pg-h3" role="heading" aria-level="{{ $headingLevel }}">{{ $item->title }}</span>
            <span class="pg-data">
                {{ collect([$item->vehicle_label, $item->service?->short_title ?: $item->service?->title, $item->completed_on?->format('m.Y')])->filter()->implode(' / ') }}
            </span>
        </span>
    </a>
</article>
