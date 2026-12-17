@props(['blocks' => []])
{{-- pages.blocks from the CMS builder: [{type, data: {...}}] (types: text, image, cta, faq, gallery; plus steps/features). --}}
@foreach ((array) $blocks as $block)
    @php
        $type = $block['type'] ?? null;
        $d = (array) ($block['data'] ?? $block);
        $heading = $d['heading'] ?? $d['title'] ?? null;
    @endphp
    @switch($type)
        @case('text')
            <section class="pg-block pg-stack">
                @if (filled($heading))<h2 class="pg-h2">{{ $heading }}</h2>@endif
                <div class="pg-prose">{{ \App\View\Site\Html::clean($d['html'] ?? $d['text'] ?? '') }}</div>
            </section>
            @break
        @case('image')
            @php $media = filled($d['media_id'] ?? null) ? \App\Models\Media::find((int) $d['media_id']) : null; @endphp
            @if ($media)
                <figure class="pg-block pg-figure-block">
                    <x-site.picture :media="$media" sizes="(min-width: 64em) 60vw, 100vw" />
                    @if (filled($d['caption'] ?? null))<figcaption class="pg-data">{{ $d['caption'] }}</figcaption>@endif
                </figure>
            @endif
            @break
        @case('gallery')
            @php
                $ids = array_values(array_filter(array_map('intval', (array) ($d['media_ids'] ?? []))));
                $photos = $ids ? \App\Models\Media::query()->whereIn('id', $ids)->get()->sortBy(fn ($m) => array_search($m->id, $ids))->values() : collect();
            @endphp
            @if ($photos->isNotEmpty())
                <section class="pg-block pg-stack">
                    @if (filled($heading))<h2 class="pg-h2">{{ $heading }}</h2>@endif
                    <x-site.gallery-grid :photos="$photos" />
                </section>
            @endif
            @break
        @case('faq')
            @php $faqs = array_values(array_filter((array) ($d['items'] ?? []), fn ($f) => filled($f['question'] ?? null) && filled($f['answer'] ?? null))); @endphp
            @if ($faqs)
                <section class="pg-block pg-stack">
                    <h2 class="pg-h2">{{ filled($heading) ? $heading : __('site.faq.title') }}</h2>
                    <x-site.faq-list :faqs="$faqs" />
                </section>
            @endif
            @break
        @case('steps')
            @php $steps = \App\View\Site\Html::items($d['items'] ?? []); @endphp
            @if ($steps)
                <section class="pg-block pg-stack">
                    @if (filled($heading))<h2 class="pg-h2">{{ $heading }}</h2>@endif
                    <x-site.process :steps="$steps" />
                </section>
            @endif
            @break
        @case('features')
            @php $features = \App\View\Site\Html::items($d['items'] ?? []); @endphp
            @if ($features)
                <section class="pg-block pg-stack">
                    @if (filled($heading))<h2 class="pg-h2">{{ $heading }}</h2>@endif
                    <x-site.items :items="$features" :columns="2" />
                </section>
            @endif
            @break
        @case('cta')
            @if (filled($heading))
                <aside class="pg-block pg-callout">
                    <div class="pg-stack">
                        <h2 class="pg-h3">{{ $heading }}</h2>
                        @if (filled($d['text'] ?? null))<p>{{ $d['text'] }}</p>@endif
                    </div>
                    <x-site.cta :label="$d['button_label'] ?? $d['cta_label'] ?? null" :url="$d['button_url'] ?? $d['cta_url'] ?? null" variant="" location="page_block" />
                </aside>
            @endif
            @break
    @endswitch
@endforeach
