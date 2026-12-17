# Home sections contract (Site team → SEO/Content seeder, CMS editor)

The homepage renders the hero slider (`Slide::active()->ordered()`) followed by every `HomeSection::visible()->ordered()` row
whose `key` is listed below. Unknown keys are ignored. A section whose data source is empty hides itself (never an empty frame).

Common to every section – columns on the row itself:

| Column | Use |
|---|---|
| `key` | one of the keys below (unique) |
| `title` | section heading (`<h2>`); when empty the default from `lang/ro/site.php` (`home.<key>.title`) is used |
| `subtitle` | lead paragraph under the heading (plain text); optional |
| `is_visible`, `sort_order` | admin-controlled visibility / order |
| `content` | JSON object, shape per key (all keys optional; unknown keys ignored) |

Conventions for `content`: plain text only (escaped on output; no HTML), URLs are site-relative (`/servicii`) or absolute `https://…`,
`media_id` = `media.id`, `icon` = a name from the icon sprite (see DESIGN_SYSTEM.md, e.g. `windshield`, `bumper`, `bodywork`, `paint`,
`diagnostic`, `claim`, `fleet`, `camera`, `calendar`, `check`, `shield`, `clock`, `tools`, `document`, `phone`, `pin`).
An unknown/missing icon falls back to a neutral marker. A CTA renders only when both its `…_label` and `…_url` are set.

| Key | `content` shape | Data source besides `content` |
|---|---|---|
| `services` | `{ "cta_label": "Toate serviciile", "cta_url": "/servicii" }` | `Service::published()->onHome()->ordered()` (falls back to all published when none is flagged). Hidden when no published service. |
| `insurance` | `{ "text": "…", "items": [{"title","text","icon"}], "cta_label", "cta_url", "secondary_cta_label", "secondary_cta_url", "note": "…" }` | – . Default CTA label „Trimite fotografiile” → claim form route when `cta_*` missing. The lead sentence „Ai o daună auto? Trimite-ne fotografiile și solicită o evaluare.” is the default `title`. `note` defaults to the "în condițiile aplicabile fiecărui dosar de daună" disclaimer. |
| `interactive` | `{ "items": ["windshield","bumper","bodywork","diagnostic"] }` (order + subset of the four animations; default all four) | Links each tab to the first published `Service` with that `animation`. |
| `before_after` | `{ "limit": 3, "cta_label", "cta_url" }` | `BeforeAfter::published()->ordered()` with both media. When none: one original SVG pair labelled „Imagine ilustrativă”. |
| `workshop` | `{ "text": "…", "media_ids": [1,2,3], "items": [{"title","text","icon"}], "cta_label", "cta_url" }` | `media_ids` → `Media` (authentic workshop photos, max 5 shown). Without media the section shows text + items only. |
| `process` | `{ "items": [{"title","text","icon"}] }` (ordered steps – rendered as a numbered sequence) | Hidden when `items` empty. |
| `advantages` | `{ "items": [{"title","text","icon"}] }` (unordered) | Hidden when `items` empty. Only verifiable statements – no years of experience, warranties, counts. |
| `portfolio` | `{ "limit": 4, "cta_label", "cta_url" }` | `PortfolioItem::published()` latest. Hidden when none. |
| `fleets` | `{ "text": "…", "items": [{"title","text","icon"}], "cta_label", "cta_url", "secondary_cta_label", "secondary_cta_url" }` | Default CTAs → `/flote-auto`, `/solutii-pentru-companii`. |
| `reviews` | `{ "limit": 6 }` | `Testimonial::published()->where('is_verified', true)`. **Hidden entirely when none.** A "Recenzii Google" link is shown only if `settings('company.google_reviews_url')` is set. No aggregate rating is computed or displayed. |
| `faq` | `{ "limit": 6, "category": null, "cta_label", "cta_url" }` | `Faq::published()->whereNull('service_id')->ordered()` (optionally one `category`). Hidden when none. |
| `quick_quote` | `{ "text": "…", "items": [{"title","text","icon"}] }` (short reassurance bullets beside the form) | `@includeIf('forms.partials.quick-quote')` (Forms team). If the partial does not exist: CTA buttons to `forms.quote` / `site.contact`. |
| `contact_map` | `{ "text": "…" }` | `settings('company.*')`: address, city, county, postal_code, phone, phone_alt, whatsapp, email, schedule, `maps_embed_url` (iframe src, loaded only after the visitor presses „Încarcă harta”), `maps_url` (plain directions link). Empty values are hidden. |

`items[]` entries: `title` (required for the item to render), `text` (optional), `icon` (optional).

## Related JSON shapes read by the site templates

| Column | Shape |
|---|---|
| `services.process_steps` | `[{"title": "…", "text": "…"}]` (ordered) |
| `services.benefits` | `[{"title": "…", "text": "…", "icon": "…"}]` or a plain list of strings |
| `services.faqs` | `[{"question": "…", "answer": "…"}]` (in addition, `Faq` rows with `service_id` are appended) |
| `services.icon` | icon sprite name; fallback derived from `animation`, then a neutral marker |
| `services.body`, `pages.body`, `posts.body`, `portfolio_items.body` | trusted admin HTML (rendered inside `.pg-prose`; `<script>`, `<style>`, `<iframe>`, event-handler and `style` attributes are stripped on output because of the CSP) |
| `pages.blocks` | As stored by the CMS builder (`PageResource::blocksBuilder()`): `[{"type": "…", "data": {…}}]` with `text` (`heading`, `html`), `image` (`media_id`, `caption`), `cta` (`heading`, `text`, `button_label`, `button_url`), `faq` (`heading`, `items[{question, answer}]`), `gallery` (`heading`, `media_ids[]`). Rendered after `body` by every page template (`<x-site.blocks>`); unknown types are skipped; HTML is sanitised. |
| `company.schedule` | As saved by the Company settings page: `{"monday": {"label": "Luni", "open": "08:00", "close": "17:00", "closed": false}, …}` (consecutive days with equal hours are merged for display: „Luni–Vineri 08:00–17:00”). Also accepted: a free-text string, `[{"days","hours"}]`, `{"Luni–Vineri": "08:00–17:00"}`. `company.schedule_note` is not displayed yet. |

## Page slugs with dedicated templates

`despre-noi`, `reparatii-prin-asigurare`, `dosare-de-dauna`, `solutii-pentru-companii`, `flote-auto` (CMS `Page` rows; when the row is missing
or unpublished the route answers 404). Any other published `Page` is served by the catch-all `/{slug}` with the `default` template, or the
`legal` template when `is_legal`.

## Settings keys read by the site (all optional, hidden when empty)

`company.name, legal_name, cui, reg_com, phone, phone_alt, whatsapp, email, address, city, county, postal_code, schedule, maps_url,
maps_embed_url, google_reviews_url, facebook_url, instagram_url, youtube_url, tiktok_url`, `site.tagline`.
`maps_embed_url` and `google_reviews_url` are not in `DefaultSettingsSeeder::DEFAULTS` yet – `settings()` simply returns null for them.

## Addendum (matches the CMS as built)

- Item lists (`services.process_steps`, `services.benefits`, home-section `content.items`) accept
  `{title, description}` (CMS shape) as well as `{title, text}`; `services.faqs` is `[{question, answer}]`.
- `company.founded_on` (`YYYY-MM-DD`) drives the „Din 2002 / 24 de ani de activitate” figures (hero rail, workshop
  section, About page). Nothing is shown when it is empty or in the future; the number is computed on every request.
- Home portfolio grid shows 5 items (1 large + 4), or 3 (1 large + 2) when fewer than 5 are published, so the grid
  never has holes; `content.limit` still caps the query (max 8).
- The five fixed-URL pages (`despre-noi`, `reparatii-prin-asigurare`, `dosare-de-dauna`, `solutii-pentru-companii`,
  `flote-auto`) return 404 until a **published** `Page` with that slug exists; their text comes from the CMS record.
- Footer bottom line renders menu `footer-legal` when it has items (external links get `target="_blank"
  rel="noopener"`), otherwise the published legal pages.
- Preview of unpublished records: append `?preview=1` while signed in with `admin.access`, or use a signed URL.
  The legal „Document în curs de validare” notice appears only in that preview.
