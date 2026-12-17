@php $pages = $site->publishedPageSlugs(); @endphp
<x-site.section id="flote" :title="$title" :subtitle="$subtitle" alt>
    <div class="pg-split">
        <div class="pg-stack">
            @if (filled($content['text'] ?? null))
                <p class="pg-lead">{{ $content['text'] }}</p>
            @endif
            <div class="pg-actions">
                <x-site.cta :label="$content['cta_label'] ?? (in_array('flote-auto', $pages, true) ? __('site.home.fleets.cta') : null)"
                    :url="$content['cta_url'] ?? route('site.fleets')" variant="secondary" location="home_fleets" />
                <x-site.cta :label="$content['secondary_cta_label'] ?? (in_array('solutii-pentru-companii', $pages, true) ? __('site.home.fleets.cta_secondary') : null)"
                    :url="$content['secondary_cta_url'] ?? route('site.business')" variant="ghost" location="home_fleets" />
            </div>
        </div>
        <x-site.items :items="$items" :columns="1" />
    </div>
</x-site.section>
