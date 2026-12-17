@props(['service' => null, 'headingLevel' => 3])
{{-- Cracked + deformed bumper: crack → plastic weld → reshape with heat → surface prep → illustrative final. --}}
<x-site.anim.frame key="bumper" :service="$service" :heading-level="$headingLevel">
    <svg viewBox="0 0 800 500" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="ab-body" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4a5159"/><stop offset=".5" stop-color="#2d3237"/><stop offset="1" stop-color="#1a1d21"/></linearGradient>
            <radialGradient id="ab-heat"><stop offset="0" stop-color="#f2b233" stop-opacity=".75"/><stop offset=".6" stop-color="#f2b233" stop-opacity=".18"/><stop offset="1" stop-color="#f2b233" stop-opacity="0"/></radialGradient>
            <radialGradient id="ab-dent"><stop offset="0" stop-color="#000" stop-opacity=".55"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>
            <clipPath id="ab-clip"><path d="M40 170C200 140 600 140 760 170L772 300C774 340 750 366 712 370L88 370C50 366 26 340 28 300Z"/></clipPath>
        </defs>
        <rect width="800" height="500" fill="#14161a"/>
        <path d="M0 430h800" stroke="#fff" stroke-opacity=".14"/>
        {{-- headlamps + bonnet edge above the bumper --}}
        <path d="M60 150C220 118 580 118 740 150" fill="none" stroke="#454b52" stroke-width="3"/>
        <path d="M70 128l120-16 20 30-128 14zM730 128l-120-16-20 30 128 14z" fill="#212529" stroke="#b7bdc3" stroke-width="2"/>
        {{-- bumper --}}
        <path d="M40 170C200 140 600 140 760 170L772 300C774 340 750 366 712 370L88 370C50 366 26 340 28 300Z" fill="url(#ab-body)" stroke="#e9ebed" stroke-width="3" stroke-linejoin="round"/>
        <g clip-path="url(#ab-clip)">
            <path d="M0 214C240 190 560 190 800 214" fill="none" stroke="#fff" stroke-opacity=".5" stroke-width="2.4"/>
            <path d="M0 232C240 208 560 208 800 232" fill="none" stroke="#fff" stroke-opacity=".06" stroke-width="16"/>
            <path d="M250 268h300l-18 70H268z" fill="#14161a" stroke="#69717a" stroke-width="2"/>
            <path d="M262 290h276M268 312h264" stroke="#454b52" stroke-width="3"/>
            <rect x="330" y="226" width="140" height="34" rx="3" fill="#e9ebed" fill-opacity=".1" stroke="#b7bdc3" stroke-width="1.6"/>
            <path d="M86 300h96l-10 34H96zM714 300h-96l10 34h78z" fill="#14161a" stroke="#69717a" stroke-width="2"/>

            <g transform="translate(610 246)">
                {{-- dent: shaded hollow + contour rings, shrinks away while reshaping --}}
                <g class="ab-dent">
                    <ellipse rx="92" ry="60" fill="url(#ab-dent)"/>
                    <g fill="none" stroke="#f00809" stroke-width="2">
                        <ellipse rx="26" ry="16"/><ellipse rx="52" ry="33" opacity=".7"/><ellipse rx="80" ry="52" opacity=".4"/>
                    </g>
                </g>
                {{-- primer patch (surface prep) --}}
                <path class="ab-primer" d="M-104-30C-70-76 60-80 104-40C126-10 110 56 60 70C0 84-80 74-108 36C-120 14-116-12-104-30Z" fill="#b7bdc3"/>
                {{-- crack --}}
                <path class="ab-crack" d="M-58-54L-30-22L-44 4L-10 26L-22 52L12 78" fill="none" stroke="#0d0f11" stroke-width="6" stroke-linejoin="round" stroke-linecap="round"/>
                <path class="ab-crack ab-crack--edge" d="M-58-54L-30-22L-44 4L-10 26L-22 52L12 78M-30-22L-2-28M-10 26L18 18" fill="none" stroke="#f00809" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
                {{-- weld seam --}}
                <path class="ab-weld" pathLength="1" d="M-58-54L-30-22L-44 4L-10 26L-22 52L12 78" fill="none" stroke="#f2b233" stroke-width="9" stroke-linejoin="round" stroke-linecap="round"/>
                <path class="ab-weld ab-weld--bead" pathLength="1" d="M-58-54L-30-22L-44 4L-10 26L-22 52L12 78" fill="none" stroke="#8f979f" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"/>
                {{-- heat while reshaping --}}
                <circle class="ab-heat" r="130" fill="url(#ab-heat)"/>
                {{-- paint gloss sweep (final) --}}
                <path class="ab-gloss" d="M-150-90L-110-90L-30 100L-70 100Z" fill="#fff" fill-opacity=".16"/>
            </g>
        </g>
        <g class="ab-mark" transform="translate(610 246)" fill="none" stroke="#f00809" stroke-width="2.6">
            <circle r="118" stroke-dasharray="10 8"/>
        </g>
        {{-- welding tip --}}
        <g class="ab-tool" transform="translate(610 246)">
            <g class="ab-tool__tip">
                <path d="M0 0l16-44h26l8 12-34 40z" fill="#e9ebed" stroke="#14161a" stroke-width="2"/>
                <path d="M40-38l70-86" stroke="#e9ebed" stroke-width="16" stroke-linecap="round"/>
                <path d="M40-38l70-86" stroke="#2d3237" stroke-width="10" stroke-linecap="round"/>
                <circle r="9" fill="#f2b233"/>
            </g>
        </g>
    </svg>
</x-site.anim.frame>
