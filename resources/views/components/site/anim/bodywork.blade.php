@props(['service' => null, 'headingLevel' => 3, 'pair' => null])
{{-- Bodywork + paint: the layers of a refinish built up one by one (stepper), next to the before/after slider. --}}
<div class="pg-anim-duo">
    <x-site.anim.frame key="bodywork" :service="$service" :heading-level="$headingLevel">
        <svg viewBox="0 0 800 500" aria-hidden="true" focusable="false">
            <defs>
                <linearGradient id="al-metal" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#69717a"/><stop offset=".5" stop-color="#b7bdc3"/><stop offset="1" stop-color="#69717a"/></linearGradient>
                <linearGradient id="al-clear" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#fff" stop-opacity=".1"/><stop offset=".45" stop-color="#fff" stop-opacity=".5"/><stop offset="1" stop-color="#fff" stop-opacity=".1"/></linearGradient>
            </defs>
            <rect width="800" height="500" fill="#14161a"/>
            <g stroke="#fff" stroke-opacity=".05"><path d="M0 100h800M0 200h800M0 300h800M0 400h800M100 0v500M300 0v500M500 0v500M700 0v500"/></g>
            {{-- exploded isometric stack; each slab = one layer --}}
            @php
                $layers = [
                    ['al-l0', 380, 'url(#al-metal)', '#454b52'],
                    ['al-l1', 318, '#d8dcdf', '#8f979f'],
                    ['al-l2', 256, '#8f979f', '#69717a'],
                    ['al-l3', 194, '#c0191a', '#7a0f10'],
                    ['al-l4', 132, 'url(#al-clear)', '#ffffff'],
                ];
            @endphp
            @foreach ($layers as $i => [$class, $y, $fill, $edge])
                <g class="al-layer {{ $class }}" transform="translate(0 {{ $y }})">
                    <path d="M170 40L430-30L680 20L420 90Z" fill="{{ $fill }}" stroke="#e9ebed" stroke-width="2" stroke-linejoin="round"/>
                    <path d="M170 40V56L420 106V90Z" fill="{{ $edge }}" fill-opacity=".9" stroke="#e9ebed" stroke-width="1.5" stroke-linejoin="round"/>
                    <path d="M420 90V106L680 36V20Z" fill="{{ $edge }}" fill-opacity=".6" stroke="#e9ebed" stroke-width="1.5" stroke-linejoin="round"/>
                    @if ($i === 0)
                        {{-- straightened dent marks on bare metal --}}
                        <g fill="none" stroke="#454b52" stroke-width="1.6"><ellipse cx="420" cy="30" rx="60" ry="16"/><ellipse cx="420" cy="30" rx="30" ry="8"/></g>
                    @elseif ($i === 1)
                        <path d="M330 34C380 6 470 8 520 30C480 52 380 56 330 34Z" fill="#f3f4f4" stroke="#8f979f" stroke-width="1.5"/>
                    @endif
                    {{-- leader tick to the step list --}}
                    <path d="M680 20h60" stroke="#f00809" stroke-width="2"/>
                    <circle cx="744" cy="20" r="4" fill="#f00809"/>
                </g>
            @endforeach
        </svg>
    </x-site.anim.frame>
    <x-site.before-after :pair="$pair" :heading-level="$headingLevel + 1" class="pg-anim-duo__ba" />
</div>
