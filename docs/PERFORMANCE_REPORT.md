# Performance and accessibility report – public site

Measured on 2026-12-17 against the production Vite build (`npm run build`), served locally with
`php artisan serve` (PHP built-in server, SQLite, sample content from `Database\Seeders\Dev\SiteDemoSeeder`).

**Read these numbers as a lab baseline, not as production results.** The built-in server sends no gzip/brotli, no
cache headers and no HTTP/2; the target cPanel hosting has not been measured. Field data (Core Web Vitals from real
visitors) does not exist yet.

## Lighthouse 13 (headless Chrome, default throttling)

| Page | Profile | Performance | Accessibility | Best practices | SEO | LCP | CLS | TBT | FCP |
|---|---|---|---|---|---|---|---|---|---|
| `/` | mobile (slow 4G, 4× CPU) | 85 | 100 | 100 | 100 | 4.3 s | 0 | 40 ms | 1.7 s |
| `/` | desktop | 100 | 100 | 100 | 100 | 0.4 s | 0.008 | 0 ms | 0.4 s |
| `/servicii/inlocuire-parbrize` | mobile | 94 | 100 | 100 | 100 | 3.2 s | 0 | 20 ms | 1.0 s |
| `/servicii/inlocuire-parbrize` | desktop | 100 | 100 | 100 | 100 | 0.3 s | 0 | 0 ms | 0.4 s |

One run per row (no median of several runs). The first mobile run of `/` failed inside Lighthouse with
`NO_NAVSTART` and was repeated once.

What limits the mobile score:
- On both pages the mobile LCP element is the **cookie banner text** (`#pg-consent .pg-consent__text`, Consent
  module), which is inserted by JavaScript after first paint – not the hero. The hero headline itself is painted at
  FCP. Rendering the banner in the initial HTML, or making it smaller on phones, would bring LCP close to FCP.
- No compression locally: the home HTML is 181 kB raw / 25.5 kB gzip (four inline SVG repair illustrations and the
  hero scenes), `site.css` 60 kB raw / 12.2 kB gzip. With gzip on the host the transfer drops by about 190 kB.

## Page weight (home, first load, uncompressed transfer as served locally)

| Resource | Size |
|---|---|
| HTML | 181 kB (25.5 kB gzip) |
| `site.css` | 60 kB (12.2 kB gzip) |
| `site.js` + eager modules (slider, tabs, map, env) | ≈ 8 kB |
| Lazy modules, loaded near the viewport: stepper 2.2 kB, diagnostic 2.4 kB, before/after 1.1 kB, lightbox 2.7 kB + 1.1 kB CSS | on demand |
| Fonts: Archivo variable latin 88 kB + latin-ext 84 kB (woff2, already compressed) | 172 kB |
| Logo (WebP, 2× variant) 42 kB, icon sprite 13 kB | 55 kB |
| Other modules on the page: forms 27 kB, consent 8 kB, tracking 8 kB, AI widget 19 kB | 62 kB |
| **Total reported by Lighthouse** | ≈ 545 kB mobile / 520 kB desktop |

No third-party request is made by any public page before consent (checked by `tests/e2e/site/health.mjs`); the map
iframe is created only after „Încarcă harta”.

## What was built in for performance

- One self-hosted variable font (two subset files), `font-display: swap`, metric-adjusted fallback (CLS 0–0.008).
- No CSS/JS framework on the public site; behaviour is split per component and loaded with `IntersectionObserver`.
- `<x-site.picture>`: WebP `srcset` (480/768/1200/1920) with explicit width/height, lazy loading below the fold,
  `fetchpriority="high"` on the first hero photo. AVIF sources are emitted when the media record has AVIF variants –
  the GD build on the development machine cannot encode AVIF, so none were generated here.
- Animations use `transform`/`opacity` only and do not run on reduced-motion, Save-Data or low-end devices.

## Accessibility checks

| Check | Result |
|---|---|
| axe-core 4 (WCAG 2.1 A/AA + best practices), 16 page types × 390 px and 1280 px | First run: 3 rule types failed (header phone link without a name when the number is hidden, visible-label mismatch on the hero segment buttons, `role` on `<article>`, duplicate landmark label on legal pages). All fixed; re-run on 6 page types × 2 widths (home, contact, legal, service, gallery, FAQ): **0 violations**. The other 10 page types only had the header phone-link issue and were **not re-run after the fix**. |
| Keyboard walkthrough (`tests/e2e/site/interactions.mjs`) | 10/10 pass: skip link, hero slider, tabs, repair stepper, before/after slider, FAQ accordion + search, lightbox (focus return), map consent, mobile drawer, reduced motion |
| `tests/e2e/site/health.mjs` | 32/32 pass (16 pages × 320 px and 1280 px): expected status, no console errors or exceptions, no failed requests, no horizontal overflow, exactly one `h1`, images have `alt`, no inline `style`/`on*` attributes |
| Lighthouse accessibility | 100 on the four runs above |

Not done: manual screen-reader pass (NVDA / VoiceOver / TalkBack), real-device testing, Safari and Firefox runs
(all automated checks used Chromium), measurements on the production host.

## To do on the production host

1. Enable gzip or brotli and long-lived cache headers for `/build/assets/*` (hashed names) and `/fonts/site/*`.
2. Re-run Lighthouse against the live domain and replace the table above.
3. Decide with the Consent module whether the banner can be server-rendered (mobile LCP).
