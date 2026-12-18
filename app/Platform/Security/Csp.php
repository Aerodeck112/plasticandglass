<?php

namespace App\Platform\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;

/**
 * Content-Security-Policy builder (one instance per request).
 *
 * Two policies:
 *  - PUBLIC (site, forms, portal, installer): scripts only from 'self' + per-request nonce, no
 *    'unsafe-inline' / 'unsafe-eval'. Third-party hosts are added only for integrations that are
 *    actually configured in settings (`analytics.ga4_measurement_id`, `analytics.gtm_id`,
 *    `analytics.meta_pixel_id`, Google Maps when `company.maps_url` or geo coordinates are set).
 *  - ADMIN (/admin, Livewire endpoints): Filament 5 / Livewire 4 run on the standard Alpine.js build
 *    which evaluates expressions with `new AsyncFunction(...)` → needs 'unsafe-eval'; Filament
 *    also prints inline <style> blocks and style attributes → style-src 'unsafe-inline'. All inline
 *    <script> tags emitted by Filament/Livewire carry the nonce (Vite::cspNonce()), so scripts stay
 *    nonce-based and 'unsafe-inline' is NOT granted for scripts.
 *
 * settings('security.csp_report_only') switches the header to Content-Security-Policy-Report-Only.
 */
class Csp
{
    protected ?string $nonce = null;

    protected bool $wasm = false;

    /** @var array<string, list<string>> */
    protected array $extra = [];

    /**
     * Allow WebAssembly compilation + blob: workers for THIS response only (self-hosted
     * tesseract.js OCR on the public quote form). Attach the `csp.wasm` route middleware to the
     * pages that need it, or call app(Csp::class)->allowWasm() in the controller.
     * Adds `'wasm-unsafe-eval'` to script-src and `blob:` to worker-src; nothing else is relaxed.
     */
    public function allowWasm(): static
    {
        $this->wasm = true;

        return $this;
    }

    /**
     * Add sources to a directive for THIS response only, e.g. ->add('img-src', 'https://i.ytimg.com').
     */
    public function add(string $directive, string ...$sources): static
    {
        $this->extra[$directive] = array_merge($this->extra[$directive] ?? [], $sources);

        return $this;
    }

    public function nonce(): string
    {
        if ($this->nonce === null) {
            $this->nonce = Vite::cspNonce() ?: Vite::useCspNonce();
        }

        return $this->nonce;
    }

    public function isAdminRequest(Request $request): bool
    {
        return $request->is('admin', 'admin/*', 'livewire/*', 'livewire-*', 'livewire-*/*', 'filament/*');
    }

    public function headerName(): string
    {
        return settings('security.csp_report_only', false) ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
    }

    public function headerValue(Request $request): string
    {
        $directives = $this->isAdminRequest($request) ? $this->adminPolicy($request) : $this->publicPolicy($request);

        if ($this->wasm) {
            $directives['script-src'][] = "'wasm-unsafe-eval'";
            $directives['worker-src'][] = 'blob:';
            $directives['connect-src'][] = 'data:'; // tesseract.js loads its wasm core through a data:/blob: fetch
            $directives['connect-src'][] = 'blob:';
        }

        foreach ($this->extra as $name => $sources) {
            $directives[$name] = array_merge($directives[$name] ?? [], $sources);
        }

        $parts = [];

        foreach ($directives as $name => $sources) {
            $sources = array_values(array_unique(array_filter($sources, fn ($s) => $s !== null && $s !== '')));
            $parts[] = $sources === [] ? $name : $name.' '.implode(' ', $sources);
        }

        return implode('; ', $parts);
    }

    /**
     * @return array<string, list<string>>
     */
    public function publicPolicy(Request $request): array
    {
        $nonce = "'nonce-".$this->nonce()."'";

        $policy = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'none'"],
            'form-action' => ["'self'"],
            'script-src' => ["'self'", $nonce],
            'script-src-attr' => ["'none'"],
            'style-src' => ["'self'", $nonce],
            // Inline style="" attributes (animations, CMS rich text) are allowed; inline <style> needs the nonce.
            'style-src-attr' => ["'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'"],
            'media-src' => ["'self'"],
            'frame-src' => ["'self'"],
            'worker-src' => ["'self'"],
            'manifest-src' => ["'self'"],
        ];

        foreach ($this->integrationSources() as $directive => $sources) {
            $policy[$directive] = array_merge($policy[$directive] ?? [], $sources);
        }

        foreach ((array) config('platform.security.csp.extra', []) as $directive => $sources) {
            $policy[$directive] = array_merge($policy[$directive] ?? [], (array) $sources);
        }

        if ($request->isSecure()) {
            $policy['upgrade-insecure-requests'] = [];
        }

        return $policy;
    }

    /**
     * @return array<string, list<string>>
     */
    public function adminPolicy(Request $request): array
    {
        $nonce = "'nonce-".$this->nonce()."'";

        $policy = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'"],
            // 'unsafe-eval': Alpine.js expression evaluation (Filament/Livewire). Scoped to the admin area only.
            'script-src' => ["'self'", $nonce, "'unsafe-eval'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:', 'https://ui-avatars.com'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'"],
            'media-src' => ["'self'", 'blob:'],
            'frame-src' => ["'self'", 'blob:'],
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
        ];

        if ($request->isSecure()) {
            $policy['upgrade-insecure-requests'] = [];
        }

        return $policy;
    }

    /**
     * Third-party sources derived from the integrations configured in settings.
     *
     * @return array<string, list<string>>
     */
    public function integrationSources(): array
    {
        $out = [];
        $add = function (string $directive, string ...$sources) use (&$out): void {
            $out[$directive] = array_merge($out[$directive] ?? [], $sources);
        };

        $ga4 = $this->validId(settings('analytics.ga4_measurement_id'), '/^G-[A-Z0-9]{4,20}$/');
        $gtm = $this->validId(settings('analytics.gtm_id'), '/^GTM-[A-Z0-9]{4,12}$/');
        $pixel = $this->validId(settings('analytics.meta_pixel_id'), '/^\d{5,20}$/');

        if ($ga4 || $gtm) {
            $add('script-src', 'https://www.googletagmanager.com');
            $add('img-src', 'https://www.googletagmanager.com', 'https://www.google-analytics.com', 'https://*.google-analytics.com');
            $add('connect-src', 'https://www.googletagmanager.com', 'https://www.google-analytics.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com');
        }

        if ($gtm) {
            $add('frame-src', 'https://www.googletagmanager.com');
        }

        // Google Ads (docs/internal/TRACKING_PLAN.md §6).
        if ($this->validId(settings('analytics.google_ads_id'), '/^AW-\d{6,15}$/')) {
            $add('script-src', 'https://www.googletagmanager.com');
            $add('img-src', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://www.google.com', 'https://www.google.ro');
            $add('connect-src', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://www.google.com', 'https://pagead2.googlesyndication.com');
            $add('frame-src', 'https://td.doubleclick.net', 'https://www.googletagmanager.com');
        }

        if ($pixel) {
            $add('script-src', 'https://connect.facebook.net');
            $add('img-src', 'https://www.facebook.com');
            $add('connect-src', 'https://www.facebook.com', 'https://connect.facebook.net');
        }

        if (filled(settings('company.maps_url')) || (filled(settings('company.geo_lat')) && filled(settings('company.geo_lng')))) {
            $add('frame-src', 'https://www.google.com', 'https://maps.google.com');
        }

        return $out;
    }

    protected function validId(mixed $value, string $pattern): bool
    {
        return is_string($value) && preg_match($pattern, trim($value)) === 1;
    }
}
