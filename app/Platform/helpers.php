<?php

use App\Platform\Security\Csp;

if (! function_exists('csp_nonce')) {
    /**
     * Per-request Content-Security-Policy nonce. Use on every inline <script>/<style>:
     *   <script nonce="{{ csp_nonce() }}">…</script>
     * Vite tags (@vite) and Livewire/Filament assets receive it automatically.
     */
    function csp_nonce(): string
    {
        return app(Csp::class)->nonce();
    }
}

if (! function_exists('platform_version')) {
    function platform_version(): string
    {
        return (string) config('platform.version', '0.0.0');
    }
}
