@props(['items' => [], 'ordered' => false, 'columns' => 2])
{{-- [{title,text,icon}] as a ruled spec list; ordered = a real sequence (numbered). --}}
@if ($items)
<{{ $ordered ? 'ol' : 'ul' }} {{ $attributes->class(['pg-items', 'pg-items--ordered' => $ordered, 'pg-items--cols-'.$columns]) }}>
    @foreach ($items as $item)
        <li class="pg-items__item">
            @if ($ordered)
                <span class="pg-items__num" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
            @else
                <x-site.icon :name="$item['icon'] ?? 'check'" class="pg-items__icon" />
            @endif
            <div class="pg-items__body">
                <h3 class="pg-items__title">{{ $item['title'] }}</h3>
                @if ($item['text'] ?? null)
                    <p class="pg-items__text">{{ $item['text'] }}</p>
                @endif
            </div>
        </li>
    @endforeach
</{{ $ordered ? 'ol' : 'ul' }}>
@endif
