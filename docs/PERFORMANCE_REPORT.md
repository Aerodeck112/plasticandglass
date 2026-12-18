# Performance and accessibility report – public site

Lighthouse numbers were re-measured on 2026-12-18 against the production Vite build (`npm run build`); the page-weight
table and the accessibility checks below are from 2026-12-17. Sample content comes from `Database\Seeders\Dev\SiteDemoSeeder`.

**Read these numbers as a lab baseline, not as production results.** The PHP built-in server sends no gzip/brotli, no
cache headers and no HTTP/2, and everything runs on one machine over loopback (Lighthouse simulates the network on top
of that). The target cPanel hosting has not been measured. Field data (Core Web Vitals from real visitors) does not exist yet.

## Lighthouse 13.9 (headless Chrome, default simulated throttling) – 2026-12-18

Method: own seeded SQLite file, `APP_ENV=production APP_DEBUG=false`, file cache and sessions, served from `public/` with

```sh
PLATFORM_ENFORCE_INSTALL=false PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8137 -t . \
  ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
npx lighthouse@13 http://127.0.0.1:8137/ [--preset=desktop] --chrome-flags="--headless --no-sandbox --disable-gpu"
```

Three runs per row, **median** shown (first visit, cookie banner visible).

| Page | Profile | Performance | Accessibility | Best practices | SEO | LCP | CLS | TBT | FCP |
|---|---|---|---|---|---|---|---|---|---|
| `/` | mobile (slow 4G, 4× CPU) | 98 (98–99) | 100 | 100 | 100 | 1.8 s | 0.041 | 0 ms | 1.8 s |
| `/` | desktop | 100 | 100 | 100 | 100 | 0.4 s | 0.033 | 0 ms | 0.4 s |
| `/servicii/inlocuire-parbrize` | mobile | 100 | 100 | 100 | 100 | 1.0 s | 0.024 | 4 ms | 1.0 s |
| `/servicii/inlocuire-parbrize` | desktop | 100 | 100 | 100 | 100 | 0.3 s | 0.001 | 0 ms | 0.3 s |

Run-to-run spread was small (home mobile LCP 1.78–1.80 s, service mobile 1.00–1.05 s). Two of the twelve runs (one
mobile run of each page) failed inside Lighthouse with `NO_NAVSTART` and were repeated; the same error also appeared on
2026-12-17, so it is a property of this headless setup, not of a particular page.

Compared with the first measurement (2026-12-17, one run per row: home mobile 85 / LCP 4.3 s, service mobile 94 / LCP 3.2 s):
- The cookie banner is now part of the initial HTML instead of being inserted by JavaScript after first paint, so it no
  longer delays LCP. On the home page the mobile and desktop LCP element is the hero headline (`h1.pg-slide__title`);
  on the service page the mobile LCP element is still the banner text (`#pg-consent .pg-consent__text`), but it is
  painted together with the first paint (LCP = FCP). Mobile LCP is under the 2.5 s "good" threshold on both pages, so
  no further LCP change (hero preload, critical CSS) was made.
- CLS is no longer 0: the banner section itself shifts once after first paint (0.02–0.04 on mobile, attributed by
  Lighthouse to `section.pg-consent__banner`). It is inside the "good" range (< 0.1) but is a small regression that
  belongs to the Consent module; it was not changed here.
- The home page is heavier than in the first measurement: Lighthouse reports ≈ 930 kB on mobile and ≈ 1.08 MB on
  desktop (25 requests) against ≈ 545 / 520 kB before. The largest items on mobile are the HTML document (210 kB
  uncompressed), four sample photos from the demo seeder (52–115 kB each, 768 px WebP), the two font files (176 kB)
  and the SVG logo (60 kB). The service page is ≈ 430 kB. The page-weight table below was **not** re-measured and
  predates these changes.
- No compression locally: with gzip on the host the HTML and CSS transfer drops substantially (measured on
  2026-12-17: home HTML 181 kB raw / 25.5 kB gzip, `site.css` 60 kB raw / 12.2 kB gzip).

## Page weight (home, first load, uncompressed transfer as served locally) – measured 2026-12-17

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
| axe-core 4 (WCAG 2.1 A/AA + best practices), 16 page types × 390 px and 1280 px | First run: 4 rule types failed (header phone link without a name when the number is hidden, visible-label mismatch on the hero segment buttons, `role` on `<article>`, duplicate landmark label on legal pages). All fixed; full re-run on the 16 page types × 2 widths: **0 violations**. |
| Keyboard walkthrough (`tests/e2e/site/interactions.mjs`) | 10/10 pass: skip link, hero slider, tabs, repair stepper, before/after slider, FAQ accordion + search, lightbox (focus return), map consent, mobile drawer, reduced motion |
| `tests/e2e/site/health.mjs` | 32/32 pass (16 pages × 320 px and 1280 px): expected status, no console errors or exceptions, no failed requests, no horizontal overflow, exactly one `h1`, images have `alt`, no inline `style`/`on*` attributes |
| Lighthouse accessibility | 100 on all twelve runs of 2026-12-18 |

Not done: manual screen-reader pass (NVDA / VoiceOver / TalkBack), real-device testing, Safari and Firefox runs
(all automated checks used Chromium), measurements on the production host.

## To do on the production host

1. Enable gzip or brotli and long-lived cache headers for `/build/assets/*` (hashed names) and `/fonts/site/*`.
2. Re-run Lighthouse against the live domain and replace the table above.
3. Consent module: remove the small layout shift of the server-rendered cookie banner (CLS 0.02–0.04 on mobile).
4. Consider optimising `/img/brand/logo.svg` (60 kB) and re-check the page-weight table after real content is loaded.
