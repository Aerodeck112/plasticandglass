@php
    $founded = $site->founded();
    $count = $slides->count();
@endphp
<x-site.layout :title="$site->tagline()" :description="__('site.home.description')" body-class="pg-page-home">
    @if ($count)
        <section class="pg-hero pg-theme-dark" aria-roledescription="carousel" aria-label="{{ __('site.hero.label') }}"
            data-pg-module="slider" data-autoplay="7000">
            <div class="pg-hero__slides" data-slides>
                @foreach ($slides as $slide)
                    @php
                        $hasPhoto = $slide->media && $slide->media->isImage();
                        $variant = $slide->service?->animation?->value ?? 'generic';
                        $kicker = $slide->service ? ($slide->service->short_title ?: $slide->service->title) : null;
                        $cta = \App\View\Site\Html::safeUrl($slide->cta_url);
                        $cta2 = \App\View\Site\Html::safeUrl($slide->secondary_cta_url);
                        $tag = $loop->first ? 'h1' : 'h2';
                    @endphp
                    <div @class(['pg-slide', 'pg-slide--photo' => $hasPhoto, 'pg-slide--scene' => ! $hasPhoto, 'is-active' => $loop->first])
                        role="group" aria-roledescription="slide"
                        aria-label="{{ __('site.hero.slide_of', ['n' => $loop->iteration, 'total' => $count]) }}"
                        data-slide @if (! $loop->first) hidden @endif>
                        <div class="pg-slide__media">
                            @if ($hasPhoto)
                                <x-site.picture :media="$slide->media" :mobile="$slide->mobileMedia" :priority="$loop->first"
                                    sizes="100vw" alt="" />
                            @else
                                <x-site.scene :variant="$variant" :uid="'hs'.$loop->iteration" />
                            @endif
                        </div>
                        <div class="pg-slide__content pg-container pg-container--wide">
                            @if ($kicker)
                                <p class="pg-slide__kicker">{{ $kicker }}</p>
                            @endif
                            <{{ $tag }} class="pg-h1 pg-slide__title">{{ $slide->title }}</{{ $tag }}>
                            @if (filled($slide->subtitle) || filled($slide->text))
                                <p class="pg-slide__text">{{ $slide->subtitle ?: $slide->text }}</p>
                            @endif
                            @if (($cta && filled($slide->cta_label)) || ($cta2 && filled($slide->secondary_cta_label)))
                                <div class="pg-actions pg-slide__actions">
                                    @if ($cta && filled($slide->cta_label))
                                        <a class="pg-btn pg-btn--lg" href="{{ $cta }}" data-track="cta_click" data-track-location="hero">{{ $slide->cta_label }}</a>
                                    @endif
                                    @if ($cta2 && filled($slide->secondary_cta_label))
                                        <a class="pg-btn pg-btn--lg pg-btn--ghost" href="{{ $cta2 }}" data-track="cta_click" data-track-location="hero">{{ $slide->secondary_cta_label }}</a>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="pg-hero__rail">
                <div class="pg-hero__rail-inner pg-container pg-container--wide">
                    @if ($count > 1)
                        <div class="pg-hero__controls">
                            <button class="pg-iconbtn" type="button" data-prev aria-label="{{ __('site.hero.prev') }}"><x-site.icon name="arrow-left" /></button>
                            <button class="pg-iconbtn" type="button" data-toggle aria-pressed="false" aria-label="{{ __('site.hero.pause') }}"
                                data-label-pause="{{ __('site.hero.pause') }}" data-label-play="{{ __('site.hero.play') }}">
                                <x-site.icon name="pause" data-when="playing" />
                                <x-site.icon name="play" data-when="paused" />
                            </button>
                            <button class="pg-iconbtn" type="button" data-next aria-label="{{ __('site.hero.next') }}"><x-site.icon name="arrow-right" /></button>
                        </div>
                        <ol class="pg-gauge" aria-label="{{ __('site.hero.pick') }}">
                            @foreach ($slides as $slide)
                                @php $label = $slide->service ? ($slide->service->short_title ?: $slide->service->title) : $slide->title; @endphp
                                <li>
                                    <button class="pg-gauge__seg" type="button" data-goto="{{ $loop->index }}"
                                        @if ($loop->first) aria-current="true" @endif>
                                        <span class="pg-gauge__fill" data-fill></span>
                                        <span class="pg-gauge__num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                        <span class="pg-gauge__label">{{ $label }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <div class="pg-gauge" aria-hidden="true"></div>
                    @endif
                    @if ($founded)
                        <p class="pg-hero__stat">
                            <strong>{{ __('site.hero.since', ['year' => $founded['year']]) }}</strong>
                            <span>{{ $site->yearsLabel() }}</span>
                        </p>
                    @endif
                </div>
            </div>
        </section>
    @else
        {{-- No slides configured: a calm brand hero (never an empty frame). --}}
        <section class="pg-hero pg-theme-dark">
            <div class="pg-hero__slides">
                <div class="pg-slide pg-slide--scene is-active">
                    <div class="pg-slide__media"><x-site.scene variant="generic" uid="hs0" /></div>
                    <div class="pg-slide__content pg-container pg-container--wide">
                        <h1 class="pg-h1 pg-slide__title">{{ $site->tagline() ?: __('site.hero.fallback_title') }}</h1>
                        <div class="pg-actions pg-slide__actions">
                            <a class="pg-btn pg-btn--lg" href="{{ $site->quoteUrl() }}" data-track="cta_click" data-track-location="hero">{{ __('site.cta.quote') }}</a>
                            <a class="pg-btn pg-btn--lg pg-btn--ghost" href="{{ route('site.services.index') }}">{{ __('site.cta.services') }}</a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif

    <x-site.banner placement="home-top" />

    @php $bannerAfter = intdiv(count($sections), 2); @endphp
    @foreach ($sections as $section)
        @if ($loop->index === $bannerAfter && $loop->index > 0)
            <x-site.banner placement="home-middle" />
        @endif
        @include('site.home.sections.'.$section['key'], [
            'section' => $section,
            'title' => $section['title'] ?? __('site.home.'.$section['key'].'.title'),
            'subtitle' => $section['subtitle'],
            'content' => $section['content'],
            'items' => $section['items'],
            'data' => $section['data'],
        ])
    @endforeach

    <x-site.banner placement="home-bottom" />
</x-site.layout>
