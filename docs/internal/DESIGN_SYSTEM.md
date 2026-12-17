# Design system – „Automotive Premium 2027”

Owner: Public Site module. Source of truth: `resources/css/tokens.css` (tokens + shared controls) and
`resources/css/site/*.css` (site components). Forms, Portal and the AI widget import `tokens.css` and reuse the
control classes below; they must not redefine tokens.

## Direction

Workshop instrument panel, not a marketing template: graphite surfaces, one signal red taken from the logo, thin
technical rules, measured typography. One typeface (Archivo variable) used at three widths: wide for headlines,
normal for text, condensed for data (numbers, meta, labels). Photos are the workshop's own; everything else is
original line illustration (SVG) and is labelled as illustration.

Rules that keep it from looking generic:
- No decorative eyebrow labels in capitals, no gradient blobs, no glass cards, no drop-shadow card grids. Lists are
  ruled rows; sections start with a 48 px red rule and a headline.
- Numbering (`01`, `02` …) only for real sequences (process steps, repair stages, slider positions).
- Red is a signal: one primary action per view, rules, current state. Never a background wash.
- Radius is 2–4 px (machined, not soft). Shadows only on overlays.

## Tokens (`--pg-*`)

| Group | Tokens |
|---|---|
| Graphite scale | `--pg-graphite-950 … -50` (#0d0f11 → #f3f4f4), `--pg-white` |
| Red | `--pg-red-500` #F00809 (brand; graphics, rules, ≥3:1 UI parts only), `--pg-red-600` #D40708 (text + solid buttons on light, 5.6:1 with white), `--pg-red-700` #AC0506 (hover), `--pg-red-300` #FF7B70 (red text on graphite, 7.3:1 on 900) |
| Support | `--pg-amber-400/700` (caution, „Ilustrație” labels), `--pg-glass-300/700` (glazing tint, info), `--pg-green-400/700` (success) |
| Semantic | `--pg-bg`, `--pg-bg-alt`, `--pg-surface`, `--pg-text`, `--pg-text-muted`, `--pg-line`, `--pg-line-strong`, `--pg-accent`, `--pg-accent-text`, `--pg-accent-solid`, `--pg-accent-solid-hover`, `--pg-on-accent`, `--pg-focus`, `--pg-success`, `--pg-warning`, `--pg-danger`, `--pg-info` |
| Type | `--pg-font`, `--pg-wdth-display` 122 %, `--pg-wdth-text` 100 %, `--pg-wdth-data` 78 %, `--pg-text-xs … -4xl` (fluid `clamp()`), `--pg-leading-tight/snug/body`, `--pg-measure` 68ch |
| Space | `--pg-space-1 … -9` (0.25 → 6 rem), `--pg-gutter`, `--pg-section`, `--pg-container` 82 rem, `--pg-container-narrow` 46 rem |
| Shape | `--pg-radius-xs/sm/md/pill`, `--pg-border`, `--pg-target` 2.75 rem (44 px minimum hit area) |
| Elevation | `--pg-shadow-1`, `--pg-shadow-2`, `--pg-shadow-focus` |
| Motion | `--pg-dur-1 … -4` (120/240/480/900 ms), `--pg-ease-out`, `--pg-ease-in-out`, `--pg-ease-linear` |
| Layers | `--pg-z-base/sticky/header/drawer/overlay/dialog/toast` |

Dark surfaces: wrap in `.pg-theme-dark` – the semantic tokens are remapped (text #f1f2f3, muted #aab1b8 = 8:1 on
graphite-900, accent text red-300, focus #8ab4ff). `prefers-contrast: more` and `forced-colors` are handled in
`tokens.css`.

Breakpoints (em, mobile first): `30em` (sm), `48em` (md), `64em` (lg), `77em` (desktop navigation), `80em` (xl),
`88em` (header shows the phone number as text), `100em` (2xl).

## Typography

Archivo variable (OFL 1.1, `public/fonts/site/OFL.txt`), self-hosted `archivo-latin.woff2` + `archivo-latin-ext.woff2`
(Romanian diacritics live in latin-ext), axes `wght` 100–900 and `wdth` 62–125, `font-display: swap`, metric-adjusted
fallback face „Archivo Fallback” to limit layout shift. No other font is loaded.

Classes: `.pg-h1 … .pg-h4` (display width, weight 750–800, tight leading), `.pg-lead`, `.pg-data` (condensed,
tabular numbers – dates, references, meta), `.pg-prose` (CMS HTML: headings, lists, tables, quotes, images).

## Shared controls (stable API for Forms / Portal / AI)

`.pg-btn` (+ `--secondary`, `--ghost`, `--quiet`, `--sm`, `--lg`, `--block`), `.pg-field`, `.pg-label`, `.pg-hint`,
`.pg-error`, `.pg-input`, `.pg-select`, `.pg-textarea`, `.pg-check`, `.pg-chips` / `.pg-chip`, `.pg-alert`
(+ `--success`, `--warning`, `--danger`), `.pg-steps`, `.pg-dropzone`, `.pg-card`, `.pg-visually-hidden`.
All have visible `:focus-visible` rings (`--pg-shadow-focus`), 44 px targets and disabled/invalid states
(`[aria-invalid="true"]`).

## Icons

Original 24 px / 1.5 px stroke sprite at `public/img/site/icons.svg`, used through `<x-site.icon name="…" />`
(`App\View\Site\Icons::NAMES`): windshield, bumper, bodywork, paint, diagnostic, polish, plastic, glass, car, van,
fleet, claim, document, camera, calendar, clock, shield, check, tools, gauge, handshake, layers, uv, drop, weld, sand,
phone, whatsapp, mail, pin, route, arrow-right, arrow-left, chevron-down, chevron-right, close, menu, play, pause,
replay, search, plus, external, expand, info, user, building, marker, facebook, instagram, youtube, tiktok.
Icons are decorative (`aria-hidden`) unless a `label` is passed. `Icons::forService()` maps a service's `icon` /
`animation` / slug to a symbol and falls back to `tools`.

## Blade components (`resources/views/components/site/`)

| Component | Purpose |
|---|---|
| `layout`, `layout-minimal` | Page shell: skip link, sticky header, desktop menu with disclosure sub-menus, `<details>` mobile drawer, footer, SEO head, consent / tracking / AI partials of the other modules |
| `logo`, `footer`, `schedule`, `nap`, `contact-actions` | Brand and company data – every value comes from `settings('company.*')` and is omitted when empty |
| `section`, `page-hero`, `breadcrumbs`, `cta`, `cta-band` | Page structure |
| `items`, `process`, `faq-list`, `service-catalog`, `work-card`, `post-card`, `gallery-grid`, `blocks` | Content lists; `blocks` renders `pages.blocks` (`text`, `image`, `cta`, `faq`, `gallery`) |
| `picture` | `<picture>` with AVIF (when variants exist) + WebP `srcset`, width/height, lazy loading; `priority` for the LCP image |
| `before-after`, `ba-art` | Comparison slider (`role="slider"`), illustrative SVG pair when no photos |
| `map` | Click-to-load map (no third-party request before the click) |
| `scene` | Hero line illustration (car elevation + detail call-out) used when a slide has no photo |
| `anim/frame` + `anim/windshield`, `anim/bumper`, `anim/bodywork`, `anim/diagnostic` | Step-by-step repair illustrations |

## JavaScript

`resources/js/site.js` (≈2 kB gzip) loads behaviour by `data-pg-module="…"`: `slider`, `tabs`, `faq-search`,
`service-search`, `map` eagerly; `stepper`, `diagnostic`, `before-after`, `lightbox` as lazy chunks when the element
approaches the viewport. Dispatch `pg:scan` on `document` after inserting markup to initialise new modules.
Every component works without JavaScript (first slide, all tab panels, native `<details>`, 50/50 before/after, static
first animation state, plain directions link).

CSP: no inline scripts, styles or `on*` attributes anywhere in the site Blade files; dynamic values are set through
CSSOM (`element.style.setProperty('--p', …)`), which a nonce-based `style-src` allows.

## Motion

- Only `transform` and `opacity` are animated; durations from the tokens; no scroll-jacking, no parallax.
- Hero auto-advance: 7 s, pauses on hover, focus, hidden tab and through the visible pause button; never starts with
  `prefers-reduced-motion: reduce`, `Save-Data`, `deviceMemory ≤ 2` or `hardwareConcurrency ≤ 2`.
- Repair animations do not autoplay; they are driven by the step list, a range input or the play button, and announce
  the current step through an `aria-live` region.
- Reduced motion: transitions collapse to instant state changes; all information stays available as text.

## Accessibility notes

- Contrast: body text ≥ 6.3:1, muted text on dark 8:1, white on red-600 5.6:1; red-500 is never used for body text.
- One `<h1>` per page; landmarks `header`, `nav[aria-label]`, `main#continut`, `footer`.
- Patterns: WAI-ARIA carousel (hero), tabs with roving tabindex, slider (before/after: ←/→, Page keys, Home/End),
  native `<dialog>` lightbox with focus return, `<details>` accordions.

## Content rules enforced by the templates

- Company facts only from settings; empty values and their labels are not rendered.
- Years of activity are computed from `company.founded_on` (`SiteData::founded()`, `yearsLabel()`, `yearsCaption()`).
- Reviews: only `Testimonial` records that are published **and** verified; the section disappears without them.
- Illustrations carry „Ilustrație” / „Imagine ilustrativă”; the windshield animation ends with a still-visible mark
  and the note „Rezultat vizual posibil”.
- Insurance wording is conditional („în condițiile aplicabile fiecărui dosar de daună”); no insurer names or logos.
- `data-track` / `data-track-location` attributes hold event identifiers only – never phone numbers or other PII.
