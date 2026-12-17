@props(['service' => null, 'headingLevel' => 3])
{{-- Stone-chip repair: clean → inject resin → UV cure → polish. The last frame keeps a faint mark on purpose:
     the visible result depends on the damage and must never be shown as "gone". --}}
<x-site.anim.frame key="windshield" :service="$service" :heading-level="$headingLevel">
    <svg viewBox="0 0 800 500" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="aw-glass" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9fc1cf" stop-opacity=".34"/><stop offset=".55" stop-color="#9fc1cf" stop-opacity=".12"/><stop offset="1" stop-color="#9fc1cf" stop-opacity=".22"/></linearGradient>
            <radialGradient id="aw-uv"><stop offset="0" stop-color="#a78bff" stop-opacity=".85"/><stop offset=".5" stop-color="#7c5cff" stop-opacity=".35"/><stop offset="1" stop-color="#7c5cff" stop-opacity="0"/></radialGradient>
            <clipPath id="aw-clip"><path d="M150 96C300 70 500 70 650 96C676 100 690 112 698 134L760 372C766 394 754 410 732 412C520 426 280 426 68 412C46 410 34 394 40 372L102 134C110 112 124 100 150 96Z"/></clipPath>
        </defs>
        <rect width="800" height="500" fill="#14161a"/>
        {{-- roof edge + bonnet --}}
        <path d="M120 78C300 44 500 44 680 78" fill="none" stroke="#454b52" stroke-width="3"/>
        <path d="M0 470C240 438 560 438 800 470V500H0Z" fill="#212529" stroke="#454b52" stroke-width="2"/>
        {{-- glass --}}
        <path d="M150 96C300 70 500 70 650 96C676 100 690 112 698 134L760 372C766 394 754 410 732 412C520 426 280 426 68 412C46 410 34 394 40 372L102 134C110 112 124 100 150 96Z" fill="url(#aw-glass)" stroke="#e9ebed" stroke-width="3"/>
        <g clip-path="url(#aw-clip)">
            <path d="M-40 330L420 40M40 420L560 60" stroke="#fff" stroke-opacity=".07" stroke-width="46"/>
            <path d="M350 82h100l-8 34h-84z" fill="#212529" stroke="#69717a" stroke-width="2"/>
            {{-- wipers --}}
            <path d="M120 404L420 372M440 408L700 380" stroke="#0d0f11" stroke-width="9" stroke-linecap="round"/>
        </g>

        <g transform="translate(520 250)">
            {{-- dust / loose glass around the chip: removed in step 2 --}}
            <g class="aw-dust" fill="#e9ebed">
                <circle cx="-34" cy="-40" r="2.5"/><circle cx="42" cy="-30" r="2"/><circle cx="52" cy="26" r="2.5"/><circle cx="-46" cy="22" r="2"/><circle cx="10" cy="52" r="2"/><circle cx="-12" cy="-56" r="1.8"/><circle cx="30" cy="50" r="1.6"/><circle cx="-58" cy="-10" r="1.8"/>
            </g>
            {{-- the chip: star break --}}
            <g class="aw-cracks" fill="none" stroke="#f1f2f3" stroke-width="2.6" stroke-linecap="round">
                <path d="M0 0L-40-26M0 0L-14-50M0 0L28-44M0 0L50-8M0 0L36 32M0 0L-6 48M0 0L-44 22"/>
                <path d="M-22-14L-8-28L14-24L27-5L21 17L-3 26L-24 12Z" stroke-opacity=".7" stroke-width="1.8"/>
            </g>
            {{-- resin following the cracks --}}
            <g class="aw-resin" fill="none" stroke="#9fc1cf" stroke-width="5" stroke-linecap="round">
                <path pathLength="1" d="M0 0L-40-26"/><path pathLength="1" d="M0 0L-14-50"/><path pathLength="1" d="M0 0L28-44"/><path pathLength="1" d="M0 0L50-8"/><path pathLength="1" d="M0 0L36 32"/><path pathLength="1" d="M0 0L-6 48"/><path pathLength="1" d="M0 0L-44 22"/>
            </g>
            <circle class="aw-pit" r="7" fill="#f1f2f3"/>
            {{-- UV lamp glow --}}
            <circle class="aw-uv" r="150" fill="url(#aw-uv)"/>
            {{-- zone marker --}}
            <g class="aw-mark" fill="none" stroke="#f00809" stroke-width="2.6">
                <circle r="76" stroke-dasharray="10 8"/>
                <path d="M-100 0h-22M100 0h22M0-100v-22M0 100v22"/>
            </g>
            {{-- cleaning pad --}}
            <g class="aw-pad">
                <rect x="-46" y="-30" width="92" height="60" rx="8" fill="#e9ebed" fill-opacity=".9" stroke="#b7bdc3" stroke-width="2"/>
                <path d="M-30-12h60M-30 2h60M-30 16h40" stroke="#b7bdc3" stroke-width="2"/>
            </g>
            {{-- resin injector bridge --}}
            <g class="aw-injector">
                <path d="M-70 0a14 14 0 0 1 28 0M42 0a14 14 0 0 1 28 0" fill="#2d3237" stroke="#e9ebed" stroke-width="2.4"/>
                <path d="M-64-14C-64-52-30-64 0-64S64-52 64-14" fill="none" stroke="#e9ebed" stroke-width="6" stroke-linecap="round"/>
                <rect x="-13" y="-128" width="26" height="124" rx="4" fill="#2d3237" stroke="#e9ebed" stroke-width="2.4"/>
                <rect x="-8" y="-60" width="16" height="52" fill="#9fc1cf" fill-opacity=".8"/>
                <path d="M-22-128h44M0-128v-26M-14-154h28" stroke="#e9ebed" stroke-width="5" stroke-linecap="round"/>
            </g>
            {{-- polishing pad --}}
            <g class="aw-polish">
                <circle r="44" fill="#e9ebed" fill-opacity=".16" stroke="#e9ebed" stroke-width="2.4"/>
                <path d="M-30 0a30 30 0 0 1 30-30M30 0a30 30 0 0 1-30 30" fill="none" stroke="#e9ebed" stroke-width="2.4" stroke-linecap="round"/>
            </g>
        </g>
    </svg>
</x-site.anim.frame>
