# Plastic and Glass – Automotive Digital Ecosystem 2027

Laravel 13 + Filament 5 application (PHP 8.3, MySQL/MariaDB in production, SQLite in dev/tests) that replaces
https://www.plasticandglass.ro. Target hosting: shared cPanel, no SSH/root/Node/Docker at runtime.
Delivered as an installable ZIP (`plasticandglass-v1.0.0.zip`) with web installer at `/install`.

## Hard rules (apply to every change)

- UI language is Romanian (with diacritics) everywhere: public site, admin, emails, validation. Code, comments, commits in English.
  All user-facing strings go through `__()` / lang files (`lang/ro/*.php`) or are Filament labels, so later translation is possible.
- NEVER invent company facts (address, phone, schedule, CUI, reviews, certifications, insurer partnerships, prices, fleet sizes).
  Company data comes only from `settings` (group `company`). Unknown values stay empty and the UI must hide empty values gracefully.
  No Lorem Ipsum. No fake reviews/ratings. No insurer logos. No "guaranteed" claims (insurance acceptance, invisible windshield repair, Google #1).
- No dead buttons, no demo-only modules: every screen must do real work against the database and be covered by at least one test.
- No new Composer/NPM dependencies without need; installed: filament/filament 5, spatie/laravel-permission, dompdf/dompdf,
  intervention/image (GD), pragmarx/google2fa is NOT used (Filament MFA is). Runtime must not need Node; assets are prebuilt with Vite.
- Must run on shared hosting: no long-running workers. Queue = `database` driver drained by cron (`schedule:run` → `queue:work --stop-when-empty --max-time=50`).
  No `exec`/`proc_open` dependencies in runtime code paths (mysqldump may be absent → PHP-based dumper).
- Security: Eloquent/query builder only (no raw interpolated SQL), FormRequest/validator on every input, policies/permissions on every
  admin action, private files only on the `private` disk (storage/app/private, never under public/), downloads through authorised
  controllers, tokens stored hashed (sha256) and compared with `hash_equals`, secrets (SMTP password, AI keys) stored encrypted via `Setting` (encrypted flag).
- AI output and anything B2B/commercial is always saved as draft; sending email campaigns/prospect emails requires explicit admin approval.
- Never send analytics platforms any PII (names, emails, phones, plates, VIN, photos, documents).
- Do not commit; the lead session commits. Do not edit files owned by another module (see ownership) – if you need a change there, report it.

## Layout / module ownership

| Module | Code | Routes file | Views |
|---|---|---|---|
| Core (models, enums, RBAC, settings, audit) | `app/Models`, `app/Enums`, `app/Support`, `database/` | – | – |
| Public site + design system + SEO | `app/Http/Controllers/Site`, `app/Services/Seo`, `app/View` | `routes/site.php` | `resources/views/site`, `resources/css`, `resources/js` |
| Public forms + lead intake | `app/Http/Controllers/Forms`, `app/Services/Forms`, `app/Services/Crm/LeadIntake*` | `routes/forms.php` | `resources/views/forms` |
| Client portal | `app/Http/Controllers/Portal`, `app/Services/Portal` | `routes/portal.php` | `resources/views/portal` |
| Admin CMS | `app/Filament/Resources/Cms/**`, `app/Filament/Pages/Cms/**`, `app/Filament/Resources/System/**` | – | `resources/views/filament/cms` |
| Admin CRM (leads, customers, vehicles, quotes, appointments, work orders, claims) | `app/Filament/Resources/Crm/**`, `app/Filament/Pages/Crm/**`, `app/Filament/Widgets/**`, `app/Services/Crm` | `routes/crm.php` | `resources/views/filament/crm`, `resources/views/pdf` |
| B2B prospecting + Email marketing | `app/Services/Prospecting`, `app/Services/EmailMarketing`, `app/Filament/Resources/Growth/**`, `app/Console/Commands/Growth` | `routes/growth.php` | `resources/views/filament/growth`, `resources/views/emails/marketing` |
| AI (public assistant, CRM assistant, knowledge base) | `app/Services/Ai`, `app/Http/Controllers/Ai`, `app/Filament/**/Ai/**` | `routes/ai.php` | `resources/views/ai`, `resources/views/filament/ai` |
| Platform (installer, ZIP updater, backup/restore, security headers, GDPR tooling, PWA) | `app/Platform/**`, `app/Http/Middleware`, `app/Filament/Pages/Platform/**`, `app/Console/Commands/Platform` | `routes/install.php`, `routes/platform.php` | `resources/views/install`, `resources/views/filament/platform` |

Shared extension points (so modules never edit the same file):
- `routes/*.php` module files are loaded from `bootstrap/app.php` (web middleware). `routes/api.php` = REST API (`/api/v1`).
- `routes/schedule/*.php` – each module registers its own scheduled tasks; all are included from `routes/console.php`.
- `app/Providers/Modules/*ServiceProvider.php` – auto-registered (glob in `bootstrap/providers.php`); put bindings/listeners there.
- Filament: resources/pages/widgets are auto-discovered under `app/Filament/**`. Navigation groups (Romanian) are fixed in `AdminPanelProvider`:
  `CRM`, `Daune`, `Conținut`, `Creștere` (B2B + email), `Asistent AI`, `SEO`, `Sistem`. Panel path `/admin`.
- `lang/ro/<module>.php` – one lang file per module.
- Tests: `tests/Feature/<Module>/…`, `tests/Unit/<Module>/…`. Run only your own module's tests while working
  (`php artisan test tests/Feature/<Module>`); tests use in-memory SQLite. For manual browsing use your own DB file:
  `DB_DATABASE=/tmp/<module>.sqlite php artisan migrate --seed` + `php artisan serve --port=<own port>`.

## Core conventions

- Settings: `App\Support\Settings` → `settings('company.phone')`, `Settings::set()`, groups: company, site, seo, mail, ai, analytics, gdpr, b2b, backup, security.
- Permissions: spatie/laravel-permission. Permission names `module.action` (e.g. `leads.view`, `leads.update`, `claims.export`, `settings.manage`).
  Roles are seeded in `database/seeders/RolesAndPermissionsSeeder.php`; `super-admin` bypasses via Gate::before.
  Every Filament resource/page must check permissions (`canViewAny` etc. or policy).
- Audit: models using `App\Support\Concerns\Auditable` log create/update/delete into `audit_logs`; sensitive manual actions call `audit('action', $subject, [...])`.
- Reference numbers: `App\Support\ReferenceNumber::next('lead'|'quote'|'work_order'|'claim'|'request')` → e.g. `PG-L-2027-000123`.
- Files: `App\Models\Attachment` (morph) on disk `private`; public media via `App\Models\Media` on disk `public` with responsive WebP variants.
- Money: integers in bani are NOT used; decimals(12,2) with `App\Support\Money` helper for VAT/discount maths (bcmath-free, round half up, 2 decimals).
- Dates displayed `d.m.Y H:i`, timezone Europe/Bucharest.
- Versioning: semantic, `config/platform.php` `version` (initial `1.0.0`), mirrored in `CHANGELOG.md`.

## Commands

```sh
composer install && npm ci && npm run build
php artisan migrate --seed          # dev DB (SQLite)
php artisan test                    # full suite
php artisan serve
php artisan platform:package        # builds dist/plasticandglass-v<version>.zip
```

## Docs

All deliverable docs live in `docs/` (README.md and CLAUDE.md at root). Project progress: `docs/PROJECT_STATUS.md`.
Legacy-site audit artefacts: `migration/legacy-site/`.
