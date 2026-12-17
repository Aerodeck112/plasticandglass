@php $pairs = $data['pairs']->filter(fn ($p) => $p->beforeMedia && $p->afterMedia)->values(); @endphp
<x-site.section id="inainte-si-dupa" :title="$title" :subtitle="$subtitle">
    <x-slot:aside>
        <x-site.cta :label="$content['cta_label'] ?? __('site.home.before_after.cta')" :url="$content['cta_url'] ?? route('site.before-after')" variant="quiet" location="home_before_after" />
    </x-slot:aside>
    @if ($pairs->isNotEmpty())
        <div @class(['pg-ba-grid', 'pg-ba-grid--single' => $pairs->count() === 1])>
            @foreach ($pairs as $pair)
                <x-site.before-after :pair="$pair" :heading-level="3" />
            @endforeach
        </div>
    @else
        <div class="pg-ba-grid pg-ba-grid--single">
            <x-site.before-after :heading-level="3" />
        </div>
    @endif
</x-site.section>
