# Changelog

All notable changes to this project are recorded here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/). The version is defined in `config/platform.php`.

## [1.0.0] – 2026-12-18

First release. Replaces the WordPress site; nothing depends on the old site after migration.

### Added

**Core**
- Laravel 13 and Filament 5 application for PHP 8.3, MySQL/MariaDB in production and SQLite in development.
- 66 models, enums, migrations and seeders; settings store with encrypted secrets; audit log.
- Role-based access with 9 roles and 156 permissions; reference numbers (`PG-L-2026-000001` and similar).
- Money helper for VAT and discount calculations.

**Public site and design system**
- Own design system (tokens, self-hosted Archivo font, icon sprite), no CSS or JavaScript framework.
- Home page with a five-slide hero, interactive illustrations (windshield, bumper, before/after, diagnostic) with static
  fallbacks for reduced motion.
- Service pages, insurance repairs, fleets, portfolio, gallery, before/after, blog, FAQ, contact, legal pages.
- CMS-managed banners, Romanian error pages, default social sharing image.

**Content and SEO**
- Content of the old site imported as initial content, images stored locally.
- Titles, descriptions, canonical URLs, dynamic sitemap, `robots.txt`, JSON-LD, breadcrumbs, `llms.txt`, internal links.
- 301 redirect map from the old URLs.
- Own consent banner, server-rendered and usable without JavaScript; Consent Mode v2 with default denied; no third-party
  tag before consent; tracking events without personal data; cookieless internal statistics.

**Forms and lead intake**
- The two interactive forms of the old site rebuilt with the same functionality, plus contact, appointment and quick-quote forms.
- Photo upload with preview and compression, on-device OCR (self-hosted), anti-spam, rate limiting, duplicate guard.
- Each submission creates a lead with a unique number and sends a confirmation.

**CRM**
- Dashboard, leads (table and Kanban), customers, vehicles.
- Quotes with VAT, discount, PDF, e-mail, online acceptance, versions and conversion to a work order.
- Appointments calendar (day, week, month), work orders.
- Insurance claims with duplicate detection, required documents and export.
- Tasks, notes, attachments, notification routing, global search.
- REST API v1 with hashed personal tokens.

**Client portal**
- Access by temporary token link; request view, messages, photo upload, quote PDF and acceptance.
- Staff decide per attachment whether the customer can see it.

**Growth**
- B2B prospecting: configurable sources, explained 0–100 score, run limits, scheduled runs, drafts only.
- E-mail marketing: lists, contacts, templates, campaigns with separate approval, unsubscribe, suppression list,
  SPF/DKIM/DMARC check.

**AI**
- Provider-independent manager (Anthropic or OpenAI-compatible), keys stored encrypted on the server, budgets that
  fail closed, usage log without prompt content.
- Public assistant answering only from the knowledge base; CRM assistant; operator takeover.
- Off by default; without a provider the chat answers from the knowledge base and the CRM assistant shows
  system-computed figures.

**System and GDPR**
- Settings pages, users, roles, sessions, two-factor authentication, login lockout, audit log viewer with CSV export.
- GDPR requests with identity verification, data export, anonymisation, consent register, retention rules
  (automatic deletion is off by default).

**Platform**
- Web installer at `/install`, token-protected and locked after use.
- Update packages signed with Ed25519, integrity checks, Zip Slip protection, backup before update, maintenance mode,
  migrations, automatic rollback, emergency rollback script.
- Backup and restore in pure PHP with libsodium encryption; local, FTP and S3-compatible destinations.
- Security headers, strict Content Security Policy with nonce, rate limiters, system status page, `platform:doctor`.
- Installable admin PWA that caches no sensitive data.

### Security

- Private files only on the `private` disk and served through authorised controllers.
- Tokens stored as SHA-256 hashes and compared in constant time.
- The admin panel no longer sends staff names to an external avatar service; initials are rendered locally.
- Stored redirects cannot point to external hosts.

### Known limitations

See [`docs/KNOWN_LIMITATIONS.md`](docs/KNOWN_LIMITATIONS.md). The main ones: not yet run on Apache or LiteSpeed, web push
and SFTP backup are not implemented, and several company details are still missing.
