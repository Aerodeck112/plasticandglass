# Plastic and Glass – Automotive Digital Ecosystem

Website, CRM and back office for the Plastic and Glass auto body shop in Târgu Mureș. It replaces the WordPress site at
`https://www.plasticandglass.ro` and does not depend on it after migration.

Current version: **1.0.0** (`config/platform.php`, mirrored in [`CHANGELOG.md`](CHANGELOG.md)).
Honest state of every phase, including what is not finished or not verified: [`docs/PROJECT_STATUS.md`](docs/PROJECT_STATUS.md)
and [`docs/KNOWN_LIMITATIONS.md`](docs/KNOWN_LIMITATIONS.md).

## What it contains

- **Public site** in Romanian: home page with slideshow, service pages, insurance repairs, fleets, portfolio, gallery,
  before/after, blog, FAQ, contact, legal pages; own design system, no CSS/JS framework.
- **Public forms**: the two interactive quote/claim forms of the old site rebuilt, plus contact, appointment and quick quote; photo upload,
  on-device OCR for the registration certificate, anti-spam, duplicate guard.
- **CRM** (`/admin`): dashboard, leads (table + Kanban), customers, vehicles, quotes (VAT, discount, PDF, online
  acceptance, versions), appointments calendar, work orders, insurance claims (duplicate detection, required documents).
- **Client portal**: token links, messages, uploads, quote acceptance.
- **Growth**: B2B prospecting with an explained 0–100 score, e-mail marketing with approval, unsubscribe and suppression.
  Nothing commercial is ever sent automatically.
- **AI**: public assistant and CRM assistant. Off by default; the application works fully without an AI provider.
- **CMS and SEO**: pages, services, menus, media library, redirects, SEO manager, sitemap, structured data, `llms.txt`.
- **Platform**: web installer, signed ZIP updates with rollback, encrypted backup and restore, security headers and CSP,
  GDPR tooling, consent banner (Consent Mode v2), installable admin PWA.

## Stack

| Layer | Choice |
|---|---|
| Framework | Laravel 13, PHP 8.3 |
| Admin panel | Filament 5 (Livewire), path `/admin` |
| Database | MySQL / MariaDB in production, SQLite in development and tests |
| Public front end | Blade, hand-written CSS with design tokens, vanilla JavaScript, prebuilt with Vite |
| Other packages | spatie/laravel-permission, dompdf/dompdf, intervention/image (GD) |
| Queue and automation | `database` queue drained by one cron entry (`schedule:run`); no long-running workers |

Runtime target is shared cPanel hosting: no SSH, no root, no Node, no Docker. Node is needed only to build assets.

## Requirements

- Development: PHP 8.3 with `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `curl`, `intl`, `sodium`, `xml`;
  Composer; Node 22 with npm.
- Production: see section 0 of [`docs/INSTALLATION_CPANEL.md`](docs/INSTALLATION_CPANEL.md).

## Quick start (development)

```sh
composer install
npm ci && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve
```

`migrate --seed` loads roles, permissions, default settings, form definitions and the initial site content. It creates
no users and no demo data. For sample CRM data with one login per role (`<role>@example.test` / `password`), run the
opt-in seeder on a development database only:

```sh
php artisan db:seed --class=DemoDataSeeder
```

The install gate (`PLATFORM_ENFORCE_INSTALL`) is on only in production, so a development checkout is not redirected to
`/install`.

## Tests

```sh
php artisan test                      # full suite, in-memory SQLite, several minutes
php artisan test tests/Feature/Crm    # one module
node --test tests/Js/Seo/*.test.js    # consent and tracking scripts
```

Browser tests (Playwright, Chromium) live in `tests/e2e/site` and `tests/e2e/forms`; each folder documents how to run
them. Results and gaps: [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md).

## Packaging and installation

```sh
php artisan platform:package          # builds dist/plasticandglass-v<version>.zip
```

The ZIP contains code, `vendor/` and built assets. Upload it to the hosting account and follow
[`docs/INSTALLATION_CPANEL.md`](docs/INSTALLATION_CPANEL.md); the web installer at `/install` is token-protected and locks
itself when finished.

Update packages are signed with an Ed25519 key. The public key is pinned in `config/platform.php`; the private key is
deliberately **not** in this repository and must be kept by the owner. Without it no further update can be signed. See
[`docs/UPDATE_SYSTEM_GUIDE.md`](docs/UPDATE_SYSTEM_GUIDE.md).

## Module map

| Module | Code | Routes |
|---|---|---|
| Core (models, enums, RBAC, settings, audit) | `app/Models`, `app/Enums`, `app/Support`, `database/` | – |
| Public site, design system, SEO | `app/Http/Controllers/Site`, `app/Services/Seo`, `app/View` | `routes/site.php` |
| Public forms and lead intake | `app/Http/Controllers/Forms`, `app/Services/Forms` | `routes/forms.php` |
| Client portal | `app/Http/Controllers/Portal`, `app/Services/Portal` | `routes/portal.php` |
| Admin CMS and system | `app/Filament/Resources/Cms`, `app/Filament/Resources/System`, `app/Filament/Pages/System` | – |
| Admin CRM | `app/Filament/Resources/Crm`, `app/Filament/Pages/Crm`, `app/Services/Crm` | `routes/crm.php`, `routes/api.php` |
| B2B prospecting and e-mail marketing | `app/Services/Prospecting`, `app/Services/EmailMarketing`, `app/Filament/Resources/Growth` | `routes/growth.php` |
| AI | `app/Services/Ai`, `app/Http/Controllers/Ai` | `routes/ai.php` |
| Platform (installer, updater, backup, security, GDPR, PWA) | `app/Platform`, `app/Http/Middleware`, `app/Filament/Pages/Platform` | `routes/install.php`, `routes/platform.php` |

Rules that apply to every change, ownership and shared extension points are in [`CLAUDE.md`](CLAUDE.md).

## Documentation

| Document | Content |
|---|---|
| [`docs/PROJECT_STATUS.md`](docs/PROJECT_STATUS.md) | Phases, what is done, open questions for the owner |
| [`docs/KNOWN_LIMITATIONS.md`](docs/KNOWN_LIMITATIONS.md) | Limitations, unverified items, data the company must supply |
| [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md) | What was tested, how, and what was not |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Modules, request flow, shared-hosting model |
| [`docs/DATABASE_SCHEMA.md`](docs/DATABASE_SCHEMA.md) | Tables, columns, relations, enums |
| [`docs/INSTALLATION_CPANEL.md`](docs/INSTALLATION_CPANEL.md) | Step-by-step installation on cPanel |
| [`docs/ADMIN_MANUAL.md`](docs/ADMIN_MANUAL.md) | Administration manual (content, SEO, system, GDPR) |
| [`docs/CRM_USER_MANUAL.md`](docs/CRM_USER_MANUAL.md) | Daily CRM work for employees |
| [`docs/SECURITY_DOCUMENTATION.md`](docs/SECURITY_DOCUMENTATION.md) | Headers, CSP, rate limits, file handling |
| [`docs/BACKUP_RESTORE_GUIDE.md`](docs/BACKUP_RESTORE_GUIDE.md) | Backup and restore |
| [`docs/UPDATE_SYSTEM_GUIDE.md`](docs/UPDATE_SYSTEM_GUIDE.md) | Signed ZIP updates and rollback |
| [`docs/B2B_AUTOMATION_GUIDE.md`](docs/B2B_AUTOMATION_GUIDE.md) | B2B prospecting |
| [`docs/EMAIL_MARKETING_GUIDE.md`](docs/EMAIL_MARKETING_GUIDE.md) | E-mail marketing |
| [`docs/API_DOCUMENTATION.md`](docs/API_DOCUMENTATION.md) | REST API v1 |
| [`docs/SEO_REPORT.md`](docs/SEO_REPORT.md) | SEO implementation and post-launch work |
| [`docs/PERFORMANCE_REPORT.md`](docs/PERFORMANCE_REPORT.md) | Lighthouse and accessibility measurements |
| [`CHANGELOG.md`](CHANGELOG.md) | Release notes |
| `migration/legacy-site/` | Audit of the old site: content, assets, forms, redirect map, migration report |
| `docs/internal/` | Working notes: design system, forms rebuild, tracking plan, AI guide, GDPR notes |

## Ownership and licence

The repository contains no licence file. `composer.json` still carries the `MIT` value of the Laravel skeleton, which
describes the skeleton and not this project; ownership and licensing terms are to be set by the company. Third-party
packages keep their own licences (`vendor/*/LICENSE`).
