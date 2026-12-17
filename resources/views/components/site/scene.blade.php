@props([
    'variant' => 'generic',   // windshield | bumper | bodywork | diagnostic | generic
    'uid' => 's',
])
{{-- Original art-directed illustration (side elevation under paint-booth lights) used when a slide / page has no photo.
     Decorative: the slide text carries the meaning. --}}
@php
    $variant = in_array($variant, ['windshield', 'bumper', 'bodywork', 'diagnostic'], true) ? $variant : 'generic';
    // Zone anchor on the car (in car coordinates) the detail callout points to.
    $anchor = ['windshield' => [800, 186], 'bumper' => [1104, 352], 'bodywork' => [700, 320], 'diagnostic' => [960, 300], 'generic' => null][$variant];
@endphp
<svg {{ $attributes->class(['pg-scene', 'pg-scene--'.$variant]) }} viewBox="0 0 1600 900" preserveAspectRatio="xMaxYMax slice" aria-hidden="true" focusable="false">
    <defs>
        <pattern id="{{ $uid }}-grid" width="40" height="40" patternUnits="userSpaceOnUse"><path d="M40 0H0V40" fill="none" stroke="#fff" stroke-opacity=".045"/></pattern>
        <linearGradient id="{{ $uid }}-body" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3a4047"/><stop offset=".45" stop-color="#23272c"/><stop offset="1" stop-color="#15181b"/></linearGradient>
        <linearGradient id="{{ $uid }}-glass" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9fc1cf" stop-opacity=".4"/><stop offset="1" stop-color="#9fc1cf" stop-opacity=".08"/></linearGradient>
        <linearGradient id="{{ $uid }}-strip" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".2" stop-color="#fff" stop-opacity=".9"/><stop offset=".8" stop-color="#fff" stop-opacity=".9"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>
        <linearGradient id="{{ $uid }}-floor" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1d2125"/><stop offset="1" stop-color="#14161a"/></linearGradient>
        <radialGradient id="{{ $uid }}-glow" cx=".62" cy="0" r=".9"><stop offset="0" stop-color="#fff" stop-opacity=".14"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient>
        <clipPath id="{{ $uid }}-lens"><circle cx="0" cy="0" r="128"/></clipPath>
    </defs>

    <rect width="1600" height="900" fill="#14161a"/>
    <rect width="1600" height="900" fill="url(#{{ $uid }}-grid)"/>
    <rect width="1600" height="640" fill="url(#{{ $uid }}-glow)"/>

    {{-- booth light strips --}}
    <g class="pg-scene__lights">
        <path d="M420 44h1160l-24 18H444z" fill="url(#{{ $uid }}-strip)" opacity=".38"/>
        <path d="M560 100h960l-30 26H590z" fill="url(#{{ $uid }}-strip)" opacity=".85"/>
        <path d="M700 166h700l-26 20H726z" fill="url(#{{ $uid }}-strip)" opacity=".16"/>
    </g>

    <rect y="742" width="1600" height="158" fill="url(#{{ $uid }}-floor)"/>
    <path d="M0 742h1600" stroke="#fff" stroke-opacity=".16"/>

    <g transform="translate(500 332) scale(.86)">
        <ellipse cx="610" cy="478" rx="560" ry="14" fill="#000" opacity=".55"/>

        {{-- body --}}
        <path d="M122 398C104 398 96 386 96 366L98 318C99 296 108 278 126 268L196 244C262 184 356 140 470 127C560 118 650 120 716 132C792 148 858 188 916 236C990 244 1062 258 1108 280C1132 292 1140 312 1142 338L1144 370C1144 388 1136 398 1120 398L1034 398A92 92 0 0 0 850 398L420 398A92 92 0 0 0 236 398Z"
            fill="url(#{{ $uid }}-body)" stroke="#e9ebed" stroke-width="2.4" stroke-linejoin="round"/>
        {{-- shoulder line catching the booth light --}}
        <path class="pg-scene__shine" d="M150 276C330 258 560 250 800 254C930 256 1040 268 1110 288" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity=".75"/>
        <path d="M250 304C480 292 760 292 1040 308" fill="none" stroke="#fff" stroke-width="14" stroke-linecap="round" opacity=".05"/>
        {{-- glazing --}}
        <path d="M250 240C310 190 390 153 478 144C560 137 640 139 704 150C770 162 826 198 874 238Z" fill="url(#{{ $uid }}-glass)" stroke="#e9ebed" stroke-width="2"/>
        <path d="M560 141L548 240" stroke="#e9ebed" stroke-width="7" stroke-linecap="round"/>
        <path d="M560 141L548 240" stroke="#23272c" stroke-width="3"/>
        <path d="M548 240C546 300 548 350 556 396M300 246C292 300 300 350 330 396M874 238C884 290 880 350 862 380" fill="none" stroke="#e9ebed" stroke-opacity=".5" stroke-width="1.5"/>
        <path d="M250 240L874 238" stroke="#e9ebed" stroke-opacity=".7" stroke-width="1.5"/>
        <path d="M470 268h44M760 266h44" stroke="#e9ebed" stroke-width="4" stroke-linecap="round" opacity=".8"/>
        <path d="M842 232c10-16 34-18 44-6l-6 14-34 2z" fill="#2d3237" stroke="#e9ebed" stroke-width="1.8"/>
        <path d="M1066 276C1094 284 1118 296 1130 316L1078 308C1068 300 1062 288 1066 276Z" fill="#fff" opacity=".9"/>
        <path d="M100 300C102 286 112 276 128 272L150 300C140 312 118 314 100 310Z" fill="#f00809"/>
        <path d="M1040 350C1080 352 1118 350 1142 344M98 344C130 352 180 354 222 352" fill="none" stroke="#e9ebed" stroke-opacity=".55" stroke-width="1.5"/>
        <path d="M1090 372h44" stroke="#e9ebed" stroke-opacity=".6" stroke-width="5" stroke-linecap="round"/>
        <path d="M420 398L850 398" stroke="#e9ebed" stroke-width="2.4"/>
        <path d="M434 378L838 378" stroke="#e9ebed" stroke-opacity=".35" stroke-width="1.5"/>

        {{-- wheels --}}
        @foreach ([328, 942] as $cx)
            <g transform="translate({{ $cx }} 398)">
                <circle r="78" fill="#0d0f11" stroke="#e9ebed" stroke-width="2.4"/>
                <circle r="52" fill="#1a1d21" stroke="#b7bdc3" stroke-width="2"/>
                <path d="M0-46v92M-46 0h92M-32.5-32.5l65 65M32.5-32.5l-65 65" stroke="#b7bdc3" stroke-width="5" stroke-linecap="round"/>
                <circle r="13" fill="#0d0f11" stroke="#e9ebed" stroke-width="2"/>
                <path d="M0-104v208M-104 0h208" stroke="#fff" stroke-opacity=".3" stroke-width="1" stroke-dasharray="14 5 2 5"/>
            </g>
        @endforeach

        {{-- wheelbase dimension line (technical-drawing convention) --}}
        <g stroke="#fff" stroke-opacity=".42" stroke-width="1.2" fill="none">
            <path d="M328 512v40M942 512v40M328 536h614"/>
            <path d="M328 536l14-5v10zM942 536l-14-5v10z" fill="#fff" fill-opacity=".42" stroke="none"/>
        </g>

        @if ($variant === 'windshield')
            <path class="pg-scene__zone" d="M716 152C776 164 828 198 874 238L800 238C770 206 742 176 706 151Z" fill="#f00809" fill-opacity=".28" stroke="#f00809" stroke-width="3" stroke-linejoin="round"/>
        @elseif ($variant === 'bumper')
            <path class="pg-scene__zone" d="M1040 350C1080 352 1118 350 1142 344L1144 370C1144 388 1136 398 1120 398L1034 398C1034 380 1038 364 1040 350Z" fill="#f00809" fill-opacity=".28" stroke="#f00809" stroke-width="3" stroke-linejoin="round"/>
        @elseif ($variant === 'bodywork')
            <path class="pg-scene__zone" d="M548 246L872 244C882 292 880 350 862 380L850 396L556 396C548 350 546 300 548 246Z" fill="#f00809" fill-opacity=".2" stroke="#f00809" stroke-width="3" stroke-linejoin="round"/>
        @elseif ($variant === 'diagnostic')
            <g class="pg-scene__zone" fill="none" stroke="#f00809" stroke-width="3">
                <circle cx="960" cy="300" r="14" fill="#f00809"/>
                <circle cx="960" cy="300" r="34" opacity=".7"/>
                <circle cx="960" cy="300" r="58" opacity=".35"/>
                <path d="M960 300L760 300 700 330 420 330" stroke-dasharray="6 8" opacity=".8"/>
            </g>
        @endif
    </g>

    @if ($anchor)
        @php
            $ax = 500 + $anchor[0] * .86;
            $ay = 332 + $anchor[1] * .86;
            [$lx, $ly] = [1372, 322];
        @endphp
        {{-- leader line + enlarged detail ("Detail A" of a workshop drawing) --}}
        <path d="M{{ $ax }} {{ $ay }}L{{ $lx }} {{ $ly }}" stroke="#f00809" stroke-width="2"/>
        <circle cx="{{ $ax }}" cy="{{ $ay }}" r="5" fill="#f00809"/>
        <g transform="translate({{ $lx }} {{ $ly }})" class="pg-scene__detail">
            <circle r="128" fill="#1a1d21"/>
            <g clip-path="url(#{{ $uid }}-lens)">
                @if ($variant === 'windshield')
                    <rect x="-128" y="-128" width="256" height="256" fill="#9fc1cf" fill-opacity=".14"/>
                    <path d="M-128 40L128-90M-128 96L128-34" stroke="#fff" stroke-opacity=".12" stroke-width="18"/>
                    <g stroke="#f1f2f3" stroke-width="2.4" stroke-linecap="round" fill="none">
                        <path d="M0 0L-52-34M0 0L-20-66M0 0L34-58M0 0L64-12M0 0L48 40M0 0L-6 62M0 0L-58 30"/>
                        <path d="M-30-20L-12-38L18-32L36-8L28 22L-4 34L-32 16Z" stroke-opacity=".6"/>
                    </g>
                    <circle r="9" fill="#f1f2f3"/>
                    <circle r="84" fill="none" stroke="#f00809" stroke-width="2.4" stroke-dasharray="10 8"/>
                @elseif ($variant === 'bumper')
                    <path d="M-128 20C-60-6 60-6 128 20V128H-128Z" fill="#2d3237"/>
                    <path d="M-128 20C-60-6 60-6 128 20M-128 70C-60 48 60 48 128 70" fill="none" stroke="#e9ebed" stroke-opacity=".6" stroke-width="2"/>
                    <path d="M-70-10L-44 22L-58 46L-22 70L-34 100L4 128" fill="none" stroke="#f00809" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"/>
                    <path d="M-44 22L-12 16M-22 70L10 60" fill="none" stroke="#f00809" stroke-width="3" stroke-linecap="round"/>
                @elseif ($variant === 'bodywork')
                    <rect x="-128" y="-128" width="256" height="256" fill="#2d3237"/>
                    <g fill="none" stroke="#f00809" stroke-width="2.4">
                        <ellipse cx="6" cy="6" rx="22" ry="14"/>
                        <ellipse cx="6" cy="6" rx="46" ry="30" opacity=".8"/>
                        <ellipse cx="6" cy="6" rx="72" ry="48" opacity=".55"/>
                        <ellipse cx="6" cy="6" rx="100" ry="68" opacity=".3"/>
                    </g>
                    <path d="M-128-60C-40-76 40-76 128-60" fill="none" stroke="#fff" stroke-opacity=".55" stroke-width="2.4"/>
                @elseif ($variant === 'diagnostic')
                    <rect x="-128" y="-128" width="256" height="256" fill="#14161a"/>
                    <path d="M-128 0H128M0-128V128M-128-64H128M-128 64H128M-64-128V128M64-128V128" stroke="#fff" stroke-opacity=".1"/>
                    <path d="M-128 20H-84L-70-10L-54 44L-36-58L-18 60L-2 6L12 20H40L52-22L66 20H128" fill="none" stroke="#f00809" stroke-width="4" stroke-linejoin="round"/>
                    <path d="M-128 78H-40L-28 66L-16 78H60L72 66L84 78H128" fill="none" stroke="#9fc1cf" stroke-width="2.4" stroke-linejoin="round" opacity=".8"/>
                @endif
            </g>
            <circle r="128" fill="none" stroke="#e9ebed" stroke-width="2.4"/>
            <path d="M-128 0h-16M128 0h16M0-128v-16M0 128v16" stroke="#e9ebed" stroke-width="2.4"/>
        </g>
    @endif
</svg>
