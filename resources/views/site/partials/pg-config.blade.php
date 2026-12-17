{{-- JSON data island shared by consent.js and tracking.js (public identifiers only; not executable). Printed once. --}}
@once
@php
    $pgConfigNonce = function_exists('csp_nonce') ? rescue(fn () => csp_nonce(), null, false) : null;
    $pgConfigJson = \App\Services\Seo\Schema\JsonLd::encode(app(\App\Services\Seo\Tracking\TrackingConfig::class)->forBrowser());
@endphp
<script type="application/json" id="pg-config"@if ($pgConfigNonce) nonce="{{ $pgConfigNonce }}"@endif>{!! $pgConfigJson !!}</script>
@endonce
