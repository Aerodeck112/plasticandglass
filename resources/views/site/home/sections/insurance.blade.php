@php
    $cta = \App\View\Site\Html::safeUrl($content['cta_url'] ?? null) ?: $site->claimUrl();
    $ctaLabel = filled($content['cta_label'] ?? null) ? $content['cta_label'] : __('site.home.insurance.cta');
@endphp
<x-site.section id="asigurare" :title="$title" :subtitle="$subtitle" dark class="pg-insurance">
    <div class="pg-split">
        <div class="pg-stack">
            @if (filled($content['text'] ?? null))
                <p class="pg-lead">{{ $content['text'] }}</p>
            @endif
            <div class="pg-actions">
                <a class="pg-btn pg-btn--lg" href="{{ $cta }}" data-track="cta_click" data-track-location="home_insurance">
                    <x-site.icon name="camera" /><span>{{ $ctaLabel }}</span>
                </a>
                <x-site.cta :label="$content['secondary_cta_label'] ?? __('site.home.insurance.more')"
                    :url="$content['secondary_cta_url'] ?? (in_array('reparatii-prin-asigurare', $site->publishedPageSlugs(), true) ? route('site.insurance') : null)"
                    variant="ghost" class="pg-btn--lg" location="home_insurance" />
            </div>
            <p class="pg-note"><x-site.icon name="info" /><span>{{ filled($content['note'] ?? null) ? $content['note'] : __('site.insurance.disclaimer') }}</span></p>
        </div>
        <x-site.items :items="$items" :columns="1" />
    </div>
</x-site.section>
