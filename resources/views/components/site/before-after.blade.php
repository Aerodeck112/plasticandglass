@props([
    'pair' => null,           // App\Models\BeforeAfter with beforeMedia/afterMedia; null → original illustrative SVG pair
    'headingLevel' => 3,
    'caption' => true,
])
{{-- Comparison slider: pointer drag, touch, keyboard (←/→, Home/End, PageUp/PageDown) on a role=slider handle.
     Without JS it shows a fixed 50/50 split. --}}
@php
    $real = $pair && $pair->beforeMedia && $pair->afterMedia;
    $illustrative = ! $real || $pair->is_illustrative;
    $uid = 'ba-'.\Illuminate\Support\Str::random(5);
    $title = $real ? $pair->title : __('site.ba.demo_title');
    $h = 'h'.min(6, max(2, (int) $headingLevel));
@endphp
<figure {{ $attributes->class('pg-ba') }} data-pg-module="before-after">
    <div class="pg-ba__stage" data-ba-stage>
        <div class="pg-ba__layer">
            @if ($real)
                <x-site.picture :media="$pair->afterMedia" sizes="(min-width: 64em) 60vw, 100vw"
                    :alt="__('site.ba.after_alt', ['title' => $title])" />
            @else
                <x-site.ba-art state="after" :uid="$uid.'a'" />
            @endif
        </div>
        <div class="pg-ba__layer pg-ba__layer--before">
            @if ($real)
                <x-site.picture :media="$pair->beforeMedia" sizes="(min-width: 64em) 60vw, 100vw"
                    :alt="__('site.ba.before_alt', ['title' => $title])" />
            @else
                <x-site.ba-art state="before" :uid="$uid.'b'" />
            @endif
        </div>
        <span class="pg-ba__tag pg-ba__tag--before" aria-hidden="true">{{ __('site.ba.before') }}</span>
        <span class="pg-ba__tag pg-ba__tag--after" aria-hidden="true">{{ __('site.ba.after') }}</span>
        @if ($illustrative)
            <span class="pg-ba__illus">{{ __('site.ba.illustrative') }}</span>
        @endif
        <div class="pg-ba__handle" role="slider" tabindex="0" aria-orientation="horizontal"
            aria-label="{{ __('site.ba.slider_label', ['title' => $title]) }}"
            aria-valuemin="0" aria-valuemax="100" aria-valuenow="50"
            aria-valuetext="{{ __('site.ba.valuetext', ['n' => 50]) }}" data-valuetext="{{ __('site.ba.valuetext', ['n' => ':n']) }}" data-ba-handle>
            <span class="pg-ba__grip" aria-hidden="true"><x-site.icon name="chevron-right" /><x-site.icon name="chevron-right" /></span>
        </div>
    </div>
    @if ($caption)
        <figcaption class="pg-ba__caption">
            <{{ $h }} class="pg-h3">{{ $title }}</{{ $h }}>
            @if ($real && filled($pair->description))
                <p>{{ $pair->description }}</p>
            @elseif (! $real)
                <p>{{ __('site.ba.demo_text') }}</p>
            @endif
            @if ($real && $pair->service && $pair->service->is_published && ! request()->routeIs('site.services.show'))
                <a class="pg-data" href="{{ route('site.services.show', $pair->service->slug) }}">{{ $pair->service->short_title ?: $pair->service->title }}</a>
            @endif
        </figcaption>
    @endif
</figure>
