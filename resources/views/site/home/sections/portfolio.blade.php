<x-site.section id="portofoliu" :title="$title" :subtitle="$subtitle">
    <x-slot:aside>
        <x-site.cta :label="$content['cta_label'] ?? __('site.home.portfolio.cta')" :url="$content['cta_url'] ?? route('site.portfolio.index')" variant="quiet" location="home_portfolio" />
    </x-slot:aside>
    @php
        // Keep the feature grid free of holes: 1 large + 4 small, or 1 large + 2 small.
        $n = $data['items']->count();
        $shown = $n >= 5 ? $data['items']->take(5) : ($n >= 3 ? $data['items']->take(3) : $data['items']);
    @endphp
    <div @class(['pg-work', 'pg-work--feature' => $shown->count() >= 3, 'pg-work--trio' => $shown->count() === 3])>
        @foreach ($shown as $item)
            <x-site.work-card :item="$item" :feature="$loop->first && $shown->count() >= 3" />
        @endforeach
    </div>
</x-site.section>
