# Test report – version 1.0.0

State on 2026-12-18. Everything below was run in the development sandbox (PHP 8.3.6, SQLite, and a local MariaDB
10.11 where stated). **Nothing has been run on the target cPanel hosting yet.** The section
[Not tested / not verified](#not-tested--not-verified) is as important as the results.

> The counts in section 1 are from the last full run, made after module integration. A few fixes were applied
> afterwards; the count is refreshed after the final run before packaging.

## 1. Automated suite

| Run | Result |
|---|---|
| `php artisan test` (PHPUnit, in-memory SQLite), whole tree, no other process testing | **1208 tests passed, 13 603 assertions, 0 failures**, 269 s |
| `node --test tests/Js/Seo/*.test.js` (consent and tracking scripts) | 18 passed, 0 failed |
| `npm run build` (Vite production build) | succeeds |
| `composer audit --locked` | no known advisories |

Tests live in `tests/Feature/<Module>` and `tests/Unit/<Module>`. Number of tests each module team reported for its own
area when it finished (later integration work added more, so these do not add up to 1208):

| Module | Own tests at hand-over |
|---|---|
| Core (schema, seeders, RBAC, settings, audit, reference numbers, money) | 205 |
| Growth (prospecting, e-mail marketing) | 191 |
| CMS (content resources, media, sanitizers, SEO manager) | 159 |
| Platform (installer, updater, backup, security headers, PWA) | 140 |
| System and GDPR | 130 |
| CRM (leads, quotes, appointments, work orders, claims, API) | 118 |
| AI | 68 |
| SEO and content | 60 PHP + 18 JavaScript |
| Public site | 52 |
| Forms and portal | 48 |

During parallel development some full runs failed because of files being edited at that moment or because concurrent
PHPUnit processes shared the fake storage folders. The second cause was removed (each test process now gets its own
fake disk root, `tests/TestCase.php`); the result in the table above is from a quiet tree.

## 2. MariaDB 10.11

| Check | Result |
|---|---|
| Core suite on MariaDB | 205/205 |
| `migrate:fresh --seed`, re-seed, full rollback | pass |
| Reference numbers under concurrency | 400 numbers generated in parallel, all unique (a deadlock found here was fixed) |
| Fresh install from the packaged ZIP, driven in a browser (Playwright) | pass: token gate, wrong token and wrong database password rejected with Romanian messages, content import, installer locks itself, `/install*` returns 404 afterwards, admin login works |
| Exposure probes on the installed copy (`.env`, logs, backups, `vendor/`, `config/`, `storage/`) | all 404 |
| Encrypted backup, then deliberate damage (rows deleted, a table dropped, images deleted), then restore | table checksums and file hashes identical to the state before damage; a wrong password fails without changing anything |
| Signed update 1.0.0 → 1.0.1 | installed, data intact |
| Update with a failing migration (1.0.1 → 1.0.2) | rolled back automatically, files and database as before |
| Emergency rollback script | works |

The install test used an earlier build of the ZIP. The final package is rebuilt after the last fixes and must be
installed once more before delivery.

## 3. Browser tests (Playwright, Chromium)

**Public site** (`tests/e2e/site`)

| Script | Result |
|---|---|
| `health.mjs` – 16 page types at 320 px and 1280 px: status, console errors, failed requests, horizontal overflow, one `h1`, `alt` on images, no inline `style`/`on*` | 32/32 |
| `interactions.mjs` – keyboard walkthrough: skip link, hero slider, tabs, repair stepper, before/after, FAQ, lightbox, map consent, mobile drawer, reduced motion | 10/10 |
| `a11y.mjs` – axe-core 4, WCAG 2.1 A/AA, 16 page types at 390 px and 1280 px | 0 violations (four rule types failed on the first run and were fixed) |
| Cookie banner without JavaScript | consent stored by a plain form POST, redirect back to the page |

**Forms** (`tests/e2e/forms`): 5 passed, 1 skipped by design. Covers both rebuilt forms at 390 px and desktop width, OCR
of a synthetic registration-certificate image under the real Content Security Policy, and submission without JavaScript.

**Admin panel** (manual scripted pass during integration; screenshots in `docs/internal/screens/admin`)

- All 60 sidebar links at 1440 px and 390 px (120 visits): HTTP 200, no console or page errors, no CSP violations, no
  error dialog, no horizontal overflow.
- CRM flows: lead moved on the Kanban board by drag and by menu; calendar in day, week and month views with an
  appointment created from a slot; quote with two lines saved and its PDF rendered and inspected (totals and
  diacritics correct); work order created; claim with a duplicate insurer file number stopped, then saved after
  explicit confirmation.
- Other: media upload, company settings saved and reloaded, CRM assistant quick action in no-AI mode, global search,
  e-mail list created, prospecting settings saved, a full backup run to completion, system status page.
- Update page: a real update and a rollback in a throwaway copy; the page now refreshes after either.

**Client portal** (screenshots in `docs/internal/screens/portal`): quote sent from the admin panel → access link issued →
opened in a clean 390 px browser → request viewed → photo uploaded → message sent → quote PDF downloaded → quote
accepted → admin shows the quote as accepted and the upload on the lead → logout. All portal pages also checked at
1280 px.

**Public AI widget** in no-AI mode: answers from the knowledge base at 1280 px and 390 px.

## 4. Performance and accessibility (lab)

Figures from [`PERFORMANCE_REPORT.md`](PERFORMANCE_REPORT.md), re-measured on 2026-12-18 with Lighthouse 13.9 against
the PHP built-in server (no compression, no HTTP/2, loopback), median of three runs per row:

| Page | Profile | Performance | Accessibility | Best practices | SEO | LCP | CLS |
|---|---|---|---|---|---|---|---|
| `/` | mobile | 98 | 100 | 100 | 100 | 1.79 s | 0.041 |
| `/` | desktop | 100 | 100 | 100 | 100 | 0.41 s | 0.033 |
| `/servicii/inlocuire-parbrize` | mobile | 100 | 100 | 100 | 100 | 1.01 s | 0.024 |
| `/servicii/inlocuire-parbrize` | desktop | 100 | 100 | 100 | 100 | 0.27 s | 0.001 |

The previous run (2026-12-17) gave mobile 85 / LCP 4.3 s on the home page because the cookie banner was inserted by
JavaScript; it is now rendered on the server. The banner causes a small layout shift (CLS 0.02-0.04, within "good").
No measurement exists for the production host and there is no field data.

## Not tested / not verified

**Hosting**
- Apache and LiteSpeed: neither exists in the sandbox, so the `.htaccess` rules (root and `public/`) were reviewed but
  never executed. This is the main risk to check on the real host.
- Installation layouts B and C (fixed `public_html`); only the layout with the document root on `public/` was installed.
- Cron on cPanel, including the web-cron fallback, in real conditions.
- Gzip/brotli, cache headers, HTTP/2 and Lighthouse on the live domain.
- The final rebuilt ZIP: re-installation is pending.

**External services**
- No real AI provider call was ever made; drivers are tested against faked HTTP responses.
- No real e-mail was sent through an SMTP server; the installer's SMTP test and the SPF/DKIM/DMARC check were not run
  against a real domain.
- IMAP bounce processing.
- Remote backup destinations (FTP, S3-compatible) against real servers.
- GA4, Tag Manager, Google Ads and Meta Pixel with real IDs.

**Updater**
- An update that changes libraries in `vendor/`.
- A "showModal" JavaScript error once seen on the Updates page could not be reproduced in three runs; neither confirmed
  nor fixed.

**Interface**
- Dark mode of the admin panel.
- Browsers other than Chromium (Safari, Firefox), real phones, screen readers (NVDA, VoiceOver, TalkBack).
- AVIF images: the sandbox GD build cannot encode AVIF, so none were generated.
- `company.schedule_note` on the public site is covered by a test only, not seen in a browser.
- Selecting the client on the quote form failed in the scripted run (the PDF showed "–" for the client); the same
  select component worked on the appointment and claim forms. Not re-checked by hand.
- Staff notifications after portal actions were confirmed in the database, not in the notification bell.

**Load and security testing**
- No load test and no external penetration test. Security checks are the automated tests, the exposure probes above
  and code review.
