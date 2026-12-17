@props(['state' => 'before', 'uid' => 'ba'])
{{-- Original illustration of a door panel (before: dent + scratches, after: refinished). Always labelled as illustrative. --}}
<svg {{ $attributes->class('pg-ba-art') }} viewBox="0 0 800 500" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="{{ $uid }}-p" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#8d1a1b"/><stop offset=".3" stop-color="#c0191a"/><stop offset=".62" stop-color="#8a1213"/><stop offset="1" stop-color="#4d0a0b"/></linearGradient>
        <radialGradient id="{{ $uid }}-d" cx=".45" cy=".4"><stop offset="0" stop-color="#000" stop-opacity=".6"/><stop offset=".7" stop-color="#000" stop-opacity=".2"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>
    </defs>
    <rect width="800" height="500" fill="url(#{{ $uid }}-p)"/>
    {{-- booth light reflections --}}
    <path d="M-20 118C240 92 560 92 820 118V150C560 124 240 124 -20 150Z" fill="#fff" fill-opacity=".3"/>
    <path d="M-20 176C240 152 560 152 820 176" fill="none" stroke="#fff" stroke-opacity=".18" stroke-width="6"/>
    {{-- panel gaps, crease, handle --}}
    <path d="M150-10C140 160 146 330 176 510M640-10C664 160 660 330 630 510" fill="none" stroke="#2b0506" stroke-width="5"/>
    <path d="M-20 300C240 284 560 284 820 300" fill="none" stroke="#fff" stroke-opacity=".25" stroke-width="2"/>
    <rect x="500" y="212" width="96" height="22" rx="11" fill="#2b0506" stroke="#fff" stroke-opacity=".35" stroke-width="2"/>
    @if ($state === 'before')
        <ellipse cx="350" cy="250" rx="150" ry="96" fill="url(#{{ $uid }}-d)"/>
        <path d="M228 226C290 196 410 196 470 232" fill="none" stroke="#fff" stroke-opacity=".35" stroke-width="3"/>
        <g fill="none" stroke="#e9ebed" stroke-linecap="round">
            <path d="M236 300L452 214" stroke-width="3" stroke-opacity=".85"/>
            <path d="M250 318L430 246" stroke-width="1.6" stroke-opacity=".7"/>
            <path d="M286 330L474 252" stroke-width="2.2" stroke-opacity=".6"/>
            <path d="M300 204L392 176" stroke-width="1.6" stroke-opacity=".6"/>
        </g>
        <path d="M318 262l26-8 14 10 30-14 10 12-22 18-34 4z" fill="#b7bdc3" fill-opacity=".8"/>
    @else
        <path d="M-20 232C240 212 560 212 820 232" fill="none" stroke="#fff" stroke-opacity=".1" stroke-width="22"/>
    @endif
</svg>
