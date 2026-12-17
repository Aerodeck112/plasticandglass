# Content strategy & initial content (internal)

Source of the seeded copy: `resources/content/` (PHP arrays, Romanian). Seeder: `php artisan db:seed --class=InitialContentSeeder`
(idempotent, create-only: never overwrites rows or settings an administrator changed).

## What is seeded

| Content | Count | Notes |
|---|---|---|
| Company settings | – | Owner-confirmed: legal name, CUI, Reg. Com., EUID, founding date, phone, email, address, Facebook URL. Unknown and left empty: schedule, postal code, WhatsApp, geo coordinates (`company.unconfirmed_fields`). |
| Services | 10 published + 2 drafts | Drafts (`climatizare-auto`, `electrica-auto`) stay unpublished until the owner confirms the workshop offers them. |
| Pages | 5 | despre-noi, reparatii-prin-asigurare, dosare-de-dauna, solutii-pentru-companii, flote-auto |
| Legal pages | 4, published | politica-de-confidentialitate, politica-cookies, termeni-si-conditii, drepturile-tale-gdpr (+ `gdpr.processing_notice` setting for forms) |
| Slides / home sections | 5 / 13 | Shapes per `HOME_SECTIONS_CONTRACT.md`; `reviews` stays hidden (no testimonials) |
| Menus | main, footer-1, footer-2, footer-legal | filled only while the menu is empty |
| FAQs | 12 general | |
| Photos | 23 | Authentic photos from the legacy site, re-encoded by `MediaManager`, Romanian alt text describing only what is visible |
| Gallery | 4 albums | created only if the photos were imported |
| Before/after | 1 pair | the single authentic pair (white van), `is_illustrative = false`; + 1 portfolio case |
| Blog | 5 categories, 10 articles | 767–854 words each, `status = draft`, `ai_generated = true` |
| Redirects | 33 | concrete rows of `URL_REDIRECT_MAP.csv` (copy in `resources/content/redirects.csv`); patterns live in `LegacyRedirector` |
| Testimonials | 0 | never seeded |

## Editorial rules (enforced by `tests/Feature/Content/ContentLintTest.php`)

- Owner-confirmed claims only: active since 2002 („din 2002” – never a hard-coded number of years), warranty for work performed
  (no duration/terms), windshield fitting at the customer's location, free consultation, certified materials.
- Direct settlement is mentioned only conditionally („în condițiile aplicabile fiecărui dosar de daună, în funcție de asigurător și de tipul poliței”).
- Banned: prices, durations, insurer names/partnership claims, guaranteed outcomes, „cel mai bun”/ranking claims, invisible-repair
  promises, Lorem Ipsum, bracketed placeholders.
- Meta titles 30–60 characters, descriptions 70–160, all unique.
- Every internal link in the copy points to a seeded slug or a known route.

## Legal pages – read this

The owner asked for complete, published legal pages. They were **drafted by the project team without a lawyer**, from the actual
behaviour of the application (forms, CRM, portal, AI assistant, e-mail marketing, B2B prospecting, cookies actually set).
They are published with `is_legal = true` and keep `needs_legal_review = true` as an internal admin badge.
**A professional legal review is recommended** before or shortly after launch. Points a reviewer should check first:

1. Retention periods in the privacy policy mirror `RetentionPolicy::DEFAULTS`, but automatic deletion only runs when
   `gdpr.retention_enabled` is on (default **off**). Either enable it or the stated periods must be enforced manually.
   "3 years after the last job" for customer data is an organisational rule, not automated.
2. Legal bases for B2B prospecting (legitimate interest) and for existing-customer e-mail (art. 12(2) Law 506/2004).
3. The 14-day withdrawal wording for quotes accepted online (O.U.G. 34/2014).
4. The EU ODR platform was closed on 20 July 2025; the terms and the footer therefore link to the Commission's consumer redress page
   instead of the old `ec.europa.eu/consumers/odr`. The three external URLs (ANPC, ANPC-SAL, EU) could not be opened from the build
   environment – check them once in a browser.
5. No DPO is claimed; contact is the company e-mail. Processor names (hosting, e-mail, AI provider) are described by category –
   add names if the reviewer asks for them.
6. When the cookie policy changes, bump `gdpr.cookie_policy_version`: every visitor is asked again.

## Blog: editorial calendar (drafts already in the CMS)

Publish one article every two weeks after human review (CMS action „Aprobă și publică”).

| When | Article (slug) | Category | Target query (volume: necunoscut – de validat în Search Console/Ahrefs) |
|---|---|---|---|
| Month 1, week 1 | parbriz-ciobit-reparatie-sau-inlocuire | Parbrize | parbriz ciobit reparație sau înlocuire |
| Month 1, week 3 | ce-faci-dupa-un-accident-usor | Asigurări și daune | ce faci după un accident ușor |
| Month 2, week 1 | dosar-de-dauna-rca-pasi-si-documente | Asigurări și daune | dosar daună RCA documente |
| Month 2, week 3 | rca-sau-casco-pe-ce-polita-repari-masina | Asigurări și daune | reparație RCA sau CASCO |
| Month 3, week 1 | bara-de-protectie-fisurata-reparatie-sau-inlocuire | Caroserie și vopsitorie | bară fisurată reparație |
| Month 3, week 3 | cum-se-vopseste-un-element-de-caroserie | Caroserie și vopsitorie | cum se vopsește un element auto |
| Month 4, week 1 | zgarieturi-pe-caroserie-polish-retus-sau-vopsire | Caroserie și vopsitorie | zgârieturi caroserie polish |
| Month 4, week 3 | martor-check-engine-aprins-ce-inseamna | Mecanică și întreținere | martor check engine aprins |
| Month 5, week 1 | cum-fotografiezi-avaria-pentru-o-oferta | Caroserie și vopsitorie | (suport conversie – formular ofertă) |
| Month 5, week 3 | reparatii-flota-auto-cum-reduci-timpul-de-stationare | Flote auto | reparații flotă auto |

Review checklist per article: facts about insurance procedures still current; no price/duration slipped in; add one authentic photo
with alt text; check the internal links (articles link to each other – publish linked articles close together, otherwise a link
to a still-unpublished article answers 404).

Next topics (not written): pregătirea mașinii pentru ITP – caroserie și parbriz; grindină: ce acoperă CASCO; când se înlocuiește
o aripă în loc să fie reparată; întreținerea vopselei iarna.

## Needs owner confirmation

- Opening hours, postal code, WhatsApp number, map coordinates / Google Maps link, Google reviews link.
- Whether air-conditioning and auto-electrical work are offered (the two unpublished service drafts).
- The Facebook page URL was taken from the legacy site (not re-verified).
- Alt texts were written from the photos themselves; correct any vehicle/job description that is inaccurate.
