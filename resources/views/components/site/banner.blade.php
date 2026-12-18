@props(['placement'])
{{-- Active CMS banners (Conținut → Bannere) for one placement. Renders nothing – and reserves no space – when there is none. --}}
@php
    $banners = $site->banners($placement);
    $bar = $placement === 'top-bar';
@endphp
@if ($banners->isNotEmpty())
    @if ($bar)
        <aside {{ $attributes->class('pg-announce') }} aria-label="{{ __('site.banner.label') }}" data-pg-banner="{{ $placement }}">
            @foreach ($banners as $banner)
                @php $cta = \App\View\Site\Html::safeUrl($banner->cta_url); @endphp
                @continue(blank($banner->title) && blank($banner->text))
                <p class="pg-announce__item">
                    @if (filled($banner->title))<strong>{{ $banner->title }}</strong>@endif
                    @if (filled($banner->text))<span>{{ $banner->text }}</span>@endif
                    @if ($cta && filled($banner->cta_label))
                        <a href="{{ $cta }}" data-track="cta_click" data-track-location="banner_{{ $placement }}">{{ $banner->cta_label }}</a>
                    @endif
                </p>
            @endforeach
        </aside>
    @else
        <aside {{ $attributes->class('pg-banners') }} aria-label="{{ __('site.banner.label') }}" data-pg-banner="{{ $placement }}">
            <div class="pg-container pg-banners__list">
                @foreach ($banners as $banner)
                    @php
                        $cta = \App\View\Site\Html::safeUrl($banner->cta_url);
                        $hasImage = $banner->media && $banner->media->isImage();
                    @endphp
                    @continue(blank($banner->title) && blank($banner->text) && ! $hasImage)
                    <div @class(['pg-banner', 'pg-banner--media' => $hasImage])>
                        @if ($hasImage)
                            <x-site.picture class="pg-banner__media" :media="$banner->media" ratio="16x9"
                                sizes="(min-width: 48em) 20rem, 100vw" />
                        @endif
                        <div class="pg-banner__body">
                            @if (filled($banner->title))<p class="pg-h3 pg-banner__title">{{ $banner->title }}</p>@endif
                            @if (filled($banner->text))<p class="pg-banner__text">{{ $banner->text }}</p>@endif
                        </div>
                        @if ($cta && filled($banner->cta_label))
                            <a class="pg-btn pg-banner__cta" href="{{ $cta }}" data-track="cta_click" data-track-location="banner_{{ $placement }}">{{ $banner->cta_label }}</a>
                        @endif
                    </div>
                @endforeach
            </div>
        </aside>
    @endif
@endif
