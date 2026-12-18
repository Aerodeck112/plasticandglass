# Architecture

Plastic and Glass – Automotive Digital Ecosystem. Laravel 13 + Filament 5, PHP 8.3, MySQL/MariaDB (production) or SQLite
(development, tests). Target: shared cPanel hosting – no SSH, no root, no Node, no Docker, no long-running workers at runtime.
Delivered as an installable ZIP with a web installer at `/install`.

> Sections 1–2 and the Core parts of 3–5 describe what exists in the Core foundation. Behaviour attributed to other modules
> (install gate, scheduler entries, `cron_runs` recording, updater flow) is the agreed target design those modules implement.

See also: [`DATABASE_SCHEMA.md`](DATABASE_SCHEMA.md) (tables, columns, relations, enums) and `CLAUDE.md` (hard rules, ownership).

## 1. Module map

The application is a modular monolith. Each module owns a set of directories and never edits another module's files; modules
meet only through the **Core** contract (models, enums, helpers, permissions) and the shared extension points in section 2.

| Module | Responsibility | Code | Routes | Views |
|---|---|---|---|---|
| **Core** | Schema, Eloquent models, enums, RBAC catalogue, settings, audit, reference numbers, money maths, tokens, base seeders | `app/Models`, `app/Enums`, `app/Support`, `database/`, `app/Providers/Modules/CoreServiceProvider.php`, `config/platform.php` | – | – |
| **Public site + design system + SEO** | CMS-driven pages, services, blog, portfolio, gallery, sitemap, structured data, redirects | `app/Http/Controllers/Site`, `app/Services/Seo`, `app/View` | `routes/site.php` | `resources/views/site`, `resources/css`, `resources/js` |
| **Public forms + lead intake** | Dynamic multi-step forms (`form_definitions`), uploads, spam scoring, consent logging, lead/customer creation | `app/Http/Controllers/Forms`, `app/Services/Forms`, `app/Services/Crm/LeadIntake*` | `routes/forms.php` | `resources/views/forms` |
| **Client portal** | Token-based (password-less) access to quotes, claim status, documents, appointments | `app/Http/Controllers/Portal`, `app/Services/Portal` | `routes/portal.php` | `resources/views/portal` |
| **Admin CMS** | Filament resources for content + system lists (users, roles, audit log, settings) | `app/Filament/Resources/Cms/**`, `app/Filament/Pages/Cms/**`, `app/Filament/Resources/System/**` | – | `resources/views/filament/cms` |
| **Admin CRM** | Leads, customers, vehicles, quotes (PDF), appointments, work orders, claims | `app/Filament/Resources/Crm/**`, `app/Filament/Pages/Crm/**`, `app/Filament/Widgets/**`, `app/Services/Crm` | `routes/crm.php` | `resources/views/filament/crm`, `resources/views/pdf` |
| **B2B prospecting + e-mail marketing** | Prospect sources, scoring, proposal drafts, lists, campaigns, sending, tracking, unsubscribe | `app/Services/Prospecting`, `app/Services/EmailMarketing`, `app/Filament/Resources/Growth/**`, `app/Console/Commands/Growth` | `routes/growth.php` | `resources/views/filament/growth`, `resources/views/emails/marketing` |
| **AI** | Public assistant, CRM assistant, knowledge base, document extraction, usage accounting | `app/Services/Ai`, `app/Http/Controllers/Ai`, `app/Filament/**/Ai/**` | `routes/ai.php` | `resources/views/ai`, `resources/views/filament/ai` |
| **Platform** | Installer, ZIP updater, backup/restore, security headers, GDPR tooling, PWA, cron health | `app/Platform/**`, `app/Http/Middleware`, `app/Filament/Pages/Platform/**`, `app/Console/Commands/Platform` | `routes/install.php`, `routes/platform.php` | `resources/views/install`, `resources/views/filament/platform` |

### What Core provides to every module

| Area | Entry point |
|---|---|
| Models (66 + `User`, `Role`) with relations, casts, scopes, factories | `app/Models`, `database/factories` |
| Backed enums with Romanian labels / Filament colours | `app/Enums` (`label()`, `color()`, `options()`, `values()`), `lang/ro/enums.php` |
| Runtime settings (cached, optionally encrypted) | `settings('group.key', $default)`, `settings()->set(...)`, `App\Support\Settings` |
| Audit trail | trait `App\Support\Concerns\Auditable`, `audit($action, $subject, $meta)` |
| Reference numbers | `App\Support\ReferenceNumber::next('lead'\|'request'\|'quote'\|'work_order'\|'claim'\|'gdpr')` |
| Money maths | `App\Support\Money` (`lineTotal`, `totals`, `vat`, `format`, …) |
| Hashed tokens / fingerprints | `App\Support\Tokens` (`generate`, `hash`, `verify`, `fingerprint`) |
| RBAC catalogue | `App\Support\Permissions` (names, role matrix, Romanian labels in `lang/ro/permissions.php`) |
| Shared model traits | `HasSeo`, `HasNotes` (`crmNotes()`), `HasTasks`, `HasAttachments`, `HasCommunications` |
| Schema helper | `App\Support\Schema\SeoColumns::add($table)` / `$table->seoColumns()` |
| Static platform config | `config/platform.php` (version, installed lock, disks, reference formats) |

## 2. Extension points (how modules plug in without touching shared files)

| Need | Mechanism |
|---|---|
| HTTP routes | `routes/<module>.php` – loaded with the `web` middleware group from `bootstrap/app.php` in the order `install, platform, forms, portal, crm, growth, ai, site` (`site.php` last: it holds the CMS catch-all). `routes/api.php` = REST API under `/api/v1`. |
| Scheduled tasks | `routes/schedule/<module>.php` – every file is included from `routes/console.php`. |
| Container bindings, event listeners, policies, view composers | `app/Providers/Modules/<Module>ServiceProvider.php` – auto-registered by the glob in `bootstrap/providers.php`. |
| Admin screens | Filament resources / pages / widgets auto-discovered under `app/Filament/{Resources,Pages,Widgets}/**`. Use one of the fixed navigation groups `AdminPanelProvider::NAVIGATION_GROUPS`: `CRM`, `Daune`, `Conținut`, `Creștere`, `Asistent AI`, `SEO`, `Sistem`. |
| Translations | `lang/ro/<module>.php` (Core owns `enums.php`, `permissions.php`). |
| New tables / columns | A new migration in `database/migrations` (Core review); never edit an existing migration after release – the ZIP updater runs `migrate`. |
| New permissions | Add to `App\Support\Permissions` (`MODULES` / `SPECIAL` / `roleMatrix()`); the seeder is idempotent and gives *new* permissions to existing roles without overriding manual changes. |
| New settings | `settings()->setDefault('group.key', $default)` from a module seeder, or add the key to `DefaultSettingsSeeder::DEFAULTS`. |
| New polymorphic targets | Any class in `app/Models` is added to the morph map automatically (alias = snake_case class name). |
| Module seeders | Append idempotent, fact-free seeders to `DatabaseSeeder` after `BaseDataSeeder`. |
| Tests | `tests/Feature/<Module>`, `tests/Unit/<Module>`; in-memory SQLite (`phpunit.xml`). |

## 3. Request lifecycle

```
public/index.php
  └─ bootstrap/app.php            routing (web.php, api.php → /api/v1, module route files, /up health), middleware, exceptions
      └─ bootstrap/providers.php   AppServiceProvider, Filament AdminPanelProvider, app/Providers/Modules/*ServiceProvider
          └─ CoreServiceProvider   Settings singleton · Gate::before(super-admin) · morph map · Blueprint::seoColumns · Login listener
```

1. **Install gate** (Platform middleware): while `config('platform.installed_lock')` (`storage/app/installed.lock`) is missing, every
   request is redirected to `/install`. The installer checks requirements, writes `.env`, runs `migrate --force`, runs
   `BaseDataSeeder`, creates the first `super-admin` user and writes the lock. `settings()` is safe to call before the tables
   exist (returns defaults, never throws).
2. **Public site** (`routes/site.php`): redirect lookup (`Redirect::findForPath()`), CMS resolution by slug
   (`Page`, `Service`, `Post`, `PortfolioItem` → `published()` scopes), SEO via `HasSeo` + `settings('seo.*')`, company data only
   from `settings('company.*')` – empty values are hidden, never invented.
3. **Forms** (`routes/forms.php`): `FormDefinition` schema → validation → `FormSubmission` (reference `PG-C-…`, hashed IP, UTM,
   consent timestamps, `ConsentLog`) → lead intake creates/matches `Customer` (`Customer::findByContact()`), `Vehicle`, `Lead`
   (reference `PG-L-…`, default pipeline stage) and private `Attachment`s → notifications are queued.
4. **Client portal** (`routes/portal.php`): the customer opens a link containing a plain token; `PortalToken::findValid()` /
   `Quote::findByPublicToken()` resolve it by sha256 hash with constant-time comparison. No customer passwords exist.
5. **Admin** (`/admin`, Filament panel `admin`): session auth → optional TOTP challenge (Filament multi-factor authentication,
   mandatory when `settings('security.mfa_required')`) → `User::canAccessPanel()` (active + `admin.access`) → each
   resource/page/action checks `module.action` permissions. Database notifications and global search are enabled.
6. **API** (`/api/v1`, `routes/api.php`): JSON error rendering is forced for `api/*`.

Model side effects that run on every write path (regardless of the module that triggers them):

- reference numbers and defaults in `creating` hooks (`Lead`, `FormSubmission`, `Quote`, `WorkOrder`, `Claim`, `GdprRequest`,
  `EmailContact`, `EmailSend`, `AiConversation`, `Prospect`);
- `QuoteItem.line_total` recomputed in `saving`;
- audit entries for models using `Auditable`;
- status/stage history through `Lead::moveToStage()`, `Claim::transitionTo()`, `WorkOrder::transitionTo()` (always use these
  instead of updating the column directly).

## 4. Cron & queue model for shared hosting

There are no daemons. One cPanel cron entry drives everything:

```
* * * * * /usr/local/bin/php /home/<account>/<app>/artisan schedule:run >> /dev/null 2>&1
```

- `schedule:run` executes the tasks registered in `routes/schedule/*.php`.
- The **queue** uses the `database` driver (`QUEUE_CONNECTION=database`, tables `jobs`, `job_batches`, `failed_jobs`). The
  Platform module schedules `queue:work --stop-when-empty --max-time=50` every minute (`config('platform.queue.max_time')`), so a
  worker never outlives the cron slot and never overlaps (`withoutOverlapping`).
- Jobs must therefore be **short and resumable**: e-mail campaigns are sent in small batches (`email_sends` rows, unique per
  campaign + contact, so a retry can never deliver twice); prospecting runs are chunked and log to `prospecting_runs`; backups
  are written in steps.
- Every scheduled task run is recorded exactly once in `cron_runs` (command, status, duration, output) by the Platform
  `CronRecorder`, so the admin can see whether cron is alive – the usual failure mode on shared hosting. Commands that write their
  own summary (CRM, GDPR, Growth) attach it to that row via `CronRecorder::open()`; run manually they create their own row.
  Successful runs of every-minute tasks are kept 48 h, everything else 30 days (`config('platform.cron')`).
- **Cache** and **sessions**: `file` (what the installer and `.env.example` write) or `database`, selected by `CACHE_STORE` / `SESSION_DRIVER`. Settings are cached
  forever under `config('platform.settings_cache_key')` and busted on every write.
- No `exec` / `proc_open` in runtime code paths (database dumps are produced in PHP; PDFs with dompdf; images with GD).
- If the host only allows a web cron, the Platform module may expose a signed URL that runs the same scheduler tick.

## 5. Security model

**Authentication & authorisation**

- Staff accounts only (`users`). `is_active = false` blocks panel access immediately.
- Filament built-in multi-factor authentication with authenticator apps (TOTP) and recovery codes; secrets are stored encrypted
  (`app_authentication_secret`, `app_authentication_recovery_codes`) and hidden from serialisation.
- RBAC with spatie/laravel-permission. Permission names are `module.action`; the catalogue and the default least-privilege role
  matrix live in `App\Support\Permissions`. Roles: `super-admin`, `admin`, `service-manager`, `reception`, `claims-consultant`,
  `workshop-lead`, `marketing`, `b2b-agent`, `limited`. `super-admin` bypasses all checks through `Gate::before`; `admin` has
  everything except `updates.install` and `backups.restore`.
- Every Filament resource/page/action and every controller action must check a permission (policy or `can()`); the panel itself
  requires `admin.access`.

**Data protection**

- Input is validated with FormRequests / validators; database access goes through Eloquent / the query builder only.
- Private files (`attachments`, claim documents, quote PDFs, backups, update packages) live on the `private` disk
  (`storage/app/private`), never under `public/`, and are streamed by authorised controllers. Public media uses the `public` disk.
- Tokens are stored as sha256 hashes and compared with `hash_equals` (`App\Support\Tokens`); visitor IPs and session ids are
  stored only as keyed HMAC fingerprints.
- Secrets in settings (SMTP password, AI API key, backup password) are stored encrypted (`Settings::setEncrypted()`); encrypted
  values stay encrypted in the cache and are excluded from `Settings::group()` unless explicitly requested.
- The audit trail (`audit_logs`) never contains passwords, tokens, secrets or recovery codes (`Audit::isSensitive()` is applied
  to model changes and to manual `audit()` metadata).

**Business safeguards**

- AI output and everything B2B / commercial is stored as a draft: `posts.ai_generated` + `reviewed_by`,
  `prospects.proposal_draft` + `status` / `contact_eligibility`, `document_extractions` (`extracted` vs. `validated`).
- E-mail campaigns can only be dispatched when `EmailCampaign::canBeSent()` (explicit `approved_by` / `approved_at`), recipients
  must pass `EmailContact::isMailable()` / `scopeMailable()` (subscribed + legal basis + not in `email_suppressions`).
- GDPR: consent proof in `consent_logs`, data subject requests in `gdpr_requests` (reference `PG-G-…`, due date), customer
  erasure through anonymisation (`customers.anonymized_at`), soft deletes on personal-data tables.
- Analytics (`analytics_events`) is first-party and must never contain PII; third-party analytics receive no personal data.
- No invented company facts: company data exists only in `settings('company.*')` and starts empty; `testimonials` and `insurers`
  start empty and are never seeded.

## 6. Versioning & updates

- `config('platform.version')` (semantic, initial `1.0.0`) is mirrored in `CHANGELOG.md`.
- The ZIP updater (Platform) verifies the package hash, creates a `pre_update` backup (`backups`), replaces files, runs
  `migrate --force` and `BaseDataSeeder` (idempotent) and records everything in `update_logs`; a failed update can be rolled back
  from the backup.
- Migrations are forward-only after release and must stay MySQL/MariaDB + SQLite compatible (schema builder only, explicit names
  for long composite indexes, `json` columns, real foreign keys).
