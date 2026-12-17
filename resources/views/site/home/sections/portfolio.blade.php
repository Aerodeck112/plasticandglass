<x-site.section id="portofoliu" :title="$title" :subtitle="$subtitle">
    <x-slot:aside>
        <x-site.cta :label="$content['cta_label'] ?? __('site.home.portfolio.cta')" :url="$content['cta_url'] ?? route('site.portfolio.index')" variant="quiet" location="home_portfolio" />
    </x-slot:aside>
    <div class="pg-work pg-work--feature">
        @foreach ($data['items'] as $item)
            <x-site.work-card :item="$item" :feature="$loop->first" />
        @endforeach
    </div>
</x-site.section>
