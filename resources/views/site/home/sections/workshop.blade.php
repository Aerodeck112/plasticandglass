@php $media = $data['media']; $founded = $site->founded(); @endphp
<x-site.section id="atelier" :title="$title" :subtitle="$subtitle" dark>
    <div @class(['pg-workshop', 'pg-workshop--no-media' => $media->isEmpty()])>
        @if ($media->isNotEmpty())
            <div class="pg-mosaic pg-mosaic--{{ min(5, $media->count()) }}">
                @foreach ($media as $photo)
                    <x-site.picture :media="$photo" sizes="(min-width: 64em) 30vw, 50vw" class="pg-mosaic__item" />
                @endforeach
            </div>
        @endif
        <div class="pg-stack pg-workshop__copy">
            @if (filled($content['text'] ?? null))
                <p class="pg-lead">{{ $content['text'] }}</p>
            @endif
            @if ($founded && $site->yearsLabel())
                <p class="pg-figure">
                    <strong>{{ $founded['years'] }}</strong>
                    <span>{{ __('site.about.years_caption', ['year' => $founded['year']]) }}</span>
                </p>
            @endif
            <x-site.items :items="$items" :columns="1" />
            <div class="pg-actions">
                <x-site.cta :label="$content['cta_label'] ?? (in_array('despre-noi', $site->publishedPageSlugs(), true) ? __('site.home.workshop.cta') : null)"
                    :url="$content['cta_url'] ?? route('site.about')" variant="ghost" location="home_workshop" />
            </div>
        </div>
    </div>
</x-site.section>
