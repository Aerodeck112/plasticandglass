@props([
    'key',                 // windshield | bumper | bodywork
    'service' => null,
    'headingLevel' => 3,
    'ctaLabel' => null,
])
{{-- Shared shell of the step-by-step illustrations (resources/js/site/stepper.js drives --p / --t1…--tn).
     Without JS, with reduced motion or on low-end devices it is a static illustration + the full step list. --}}
@php
    $steps = (array) __('site.anim.'.$key.'.steps');
    $uid = 'anim-'.$key.'-'.\Illuminate\Support\Str::random(4);
    $h = 'h'.min(6, max(2, (int) $headingLevel));
@endphp
<figure {{ $attributes->class(['pg-anim', 'pg-anim--'.$key]) }} data-pg-module="stepper" data-steps="{{ count($steps) }}"
    aria-labelledby="{{ $uid }}-title">
    <div class="pg-anim__stage pg-theme-dark">
        <div class="pg-anim__art" role="img" aria-label="{{ __('site.anim.'.$key.'.alt') }}">
            {{ $slot }}
        </div>
        <p class="pg-anim__badge">{{ __('site.anim.illustration') }}</p>
        <div class="pg-anim__scrub">
            <button class="pg-iconbtn" type="button" data-play aria-label="{{ __('site.anim.play') }}"
                data-label-play="{{ __('site.anim.play') }}" data-label-pause="{{ __('site.anim.pause') }}" data-label-replay="{{ __('site.anim.replay') }}" hidden>
                <x-site.icon name="play" data-icon="play" />
                <x-site.icon name="pause" data-icon="pause" hidden />
                <x-site.icon name="replay" data-icon="replay" hidden />
            </button>
            <input class="pg-range" type="range" min="0" max="{{ (count($steps) - 1) * 100 }}" value="0" step="1" data-scrub
                aria-label="{{ __('site.anim.scrub') }}" hidden>
        </div>
    </div>
    <figcaption class="pg-anim__panel">
        <{{ $h }} class="pg-h3" id="{{ $uid }}-title">{{ __('site.anim.'.$key.'.title') }}</{{ $h }}>
        <ol class="pg-anim__steps">
            @foreach ($steps as $i => $step)
                <li @class(['pg-anim__step', 'is-current' => $i === 0]) data-step-item>
                    <button class="pg-anim__stepbtn" type="button" data-step="{{ $i }}" @if ($i === 0) aria-current="step" @endif>
                        <span class="pg-anim__stepnum" aria-hidden="true">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <span>{{ $step['title'] }}</span>
                    </button>
                    <p class="pg-anim__steptext">{{ $step['text'] }}</p>
                </li>
            @endforeach
        </ol>
        <p class="pg-visually-hidden" aria-live="polite" data-live></p>
        <p class="pg-note"><x-site.icon name="info" /><span>{{ __('site.anim.'.$key.'.note') }}</span></p>
        <div class="pg-actions">
            <a class="pg-btn" href="{{ $site->quoteUrl($service) }}" data-track="cta_click" data-track-location="anim_{{ $key }}">{{ $ctaLabel ?: __('site.anim.'.$key.'.cta') }}</a>
            @if ($service && ! request()->routeIs('site.services.show'))
                <a class="pg-btn pg-btn--quiet" href="{{ route('site.services.show', $service->slug) }}">{{ __('site.anim.about_service') }}</a>
            @endif
        </div>
    </figcaption>
</figure>
