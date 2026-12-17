@props(['service' => null, 'headingLevel' => 3])
{{-- Scan-tool inspired demo. Server-rendered state = finished scan (static fallback); JS replays it as a live sequence.
     Every value is fictional and labelled as such. --}}
@php
    $modules = (array) __('site.anim.diagnostic.modules');
    $faultIndex = 2;
    $uid = 'diag-'.\Illuminate\Support\Str::random(4);
    $h = 'h'.min(6, max(2, (int) $headingLevel));
@endphp
<figure class="pg-anim pg-anim--diagnostic" data-pg-module="diagnostic" aria-labelledby="{{ $uid }}-title">
    <div class="pg-anim__stage pg-theme-dark">
        <div class="pg-scan" data-scan>
            <div class="pg-scan__bar">
                <span class="pg-scan__demo"><x-site.icon name="info" />{{ __('site.anim.diagnostic.demo') }}</span>
                <span class="pg-scan__status" data-scan-status aria-live="polite">{{ __('site.anim.diagnostic.status_done') }}</span>
            </div>
            <div class="pg-scan__body">
                <ul class="pg-scan__modules" aria-label="{{ __('site.anim.diagnostic.modules_label') }}">
                    @foreach ($modules as $i => $module)
                        <li class="pg-scan__module {{ $i === $faultIndex ? 'is-fault' : 'is-ok' }}" data-scan-module data-fault="{{ $i === $faultIndex ? '1' : '0' }}">
                            <span class="pg-scan__led" aria-hidden="true"></span>
                            <span class="pg-scan__name">{{ $module }}</span>
                            <span class="pg-scan__state" data-scan-state
                                data-wait="{{ __('site.anim.diagnostic.wait') }}" data-run="{{ __('site.anim.diagnostic.run') }}"
                                data-ok="{{ __('site.anim.diagnostic.ok') }}" data-fault-text="{{ __('site.anim.diagnostic.fault') }}">{{ $i === $faultIndex ? __('site.anim.diagnostic.fault') : __('site.anim.diagnostic.ok') }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="pg-scan__gauges">
                    @foreach ([['rpm', 820, 0, 7000, 'rot/min'], ['volt', 14.1, 10, 16, 'V']] as [$g, $value, $min, $max, $unit])
                        @php $frac = ($value - $min) / ($max - $min); @endphp
                        <div class="pg-dial" data-dial="{{ $g }}" data-min="{{ $min }}" data-max="{{ $max }}" data-value="{{ $value }}">
                            <svg viewBox="0 0 200 130" aria-hidden="true" focusable="false">
                                <path d="M20 110A80 80 0 0 1 180 110" fill="none" stroke="#2d3237" stroke-width="12" stroke-linecap="round"/>
                                <path class="pg-dial__arc" d="M20 110A80 80 0 0 1 180 110" fill="none" stroke="#f00809" stroke-width="12" stroke-linecap="round"
                                    pathLength="100" stroke-dasharray="{{ round($frac * 100, 1) }} 100" data-dial-arc/>
                                <g stroke="#8f979f" stroke-width="2">
                                    @for ($t = 0; $t <= 10; $t++)
                                        @php $a = M_PI * (1 - $t / 10); $x1 = 100 + cos($a) * 64; $y1 = 110 - sin($a) * 64; $x2 = 100 + cos($a) * ($t % 5 === 0 ? 52 : 58); $y2 = 110 - sin($a) * ($t % 5 === 0 ? 52 : 58); @endphp
                                        <path d="M{{ round($x1, 1) }} {{ round($y1, 1) }}L{{ round($x2, 1) }} {{ round($y2, 1) }}"/>
                                    @endfor
                                </g>
                            </svg>
                            <p class="pg-dial__read"><strong data-dial-value>{{ str_replace('.', ',', (string) $value) }}</strong> <span>{{ $unit }}</span></p>
                            <p class="pg-dial__label">{{ __('site.anim.diagnostic.dial_'.$g) }}</p>
                        </div>
                    @endforeach
                    <div class="pg-scan__trace">
                        <svg viewBox="0 0 300 60" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                            <path d="M0 30H300" stroke="#2d3237" stroke-width="1"/>
                            <polyline data-scan-trace points="0,34 20,30 40,36 60,28 80,33 100,31 120,35 140,29 160,32 180,34 200,30 220,33 240,29 260,34 280,31 300,32"
                                fill="none" stroke="#9fc1cf" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
                        </svg>
                        <p class="pg-dial__label">{{ __('site.anim.diagnostic.trace') }}</p>
                    </div>
                </div>
                <div class="pg-scan__codes" data-scan-codes>
                    <p class="pg-scan__codes-title">{{ __('site.anim.diagnostic.codes_title') }}</p>
                    <p class="pg-scan__code"><strong>DEMO-0001</strong> <span>{{ __('site.anim.diagnostic.code_text') }}</span></p>
                </div>
            </div>
            <div class="pg-scan__progress" aria-hidden="true"><span data-scan-progress></span></div>
        </div>
        <div class="pg-anim__scrub">
            <button class="pg-btn pg-btn--sm pg-btn--secondary" type="button" data-scan-start data-status-run="{{ __('site.anim.diagnostic.status_run') }}" hidden>
                <x-site.icon name="replay" /><span>{{ __('site.anim.diagnostic.start') }}</span>
            </button>
        </div>
    </div>
    <figcaption class="pg-anim__panel">
        <{{ $h }} class="pg-h3" id="{{ $uid }}-title">{{ __('site.anim.diagnostic.title') }}</{{ $h }}>
        <p>{{ __('site.anim.diagnostic.text') }}</p>
        <ul class="pg-ticks">
            @foreach ((array) __('site.anim.diagnostic.points') as $point)
                <li><x-site.icon name="check" /><span>{{ $point }}</span></li>
            @endforeach
        </ul>
        <p class="pg-note"><x-site.icon name="info" /><span>{{ __('site.anim.diagnostic.note') }}</span></p>
        <div class="pg-actions">
            <a class="pg-btn" href="{{ $site->quoteUrl($service) }}" data-track="cta_click" data-track-location="anim_diagnostic">{{ __('site.anim.diagnostic.cta') }}</a>
            @if ($service && ! request()->routeIs('site.services.show'))
                <a class="pg-btn pg-btn--quiet" href="{{ route('site.services.show', $service->slug) }}">{{ __('site.anim.about_service') }}</a>
            @endif
        </div>
    </figcaption>
</figure>
