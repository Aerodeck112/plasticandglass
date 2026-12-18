# GDPR – implementation notes (System administration & GDPR module)

Technical notes for the lead / other teams. The admin-facing manual is `docs/internal/ADMIN_MANUAL_SISTEM.md`.
Nothing here is legal advice; retention periods and texts must be confirmed by the controller.

## Where personal data lives – one map

`App\Services\Gdpr\PersonalDataLocator::locate(?Customer, ?string $email)` is the single map of personal data, used by
both the exporter and the anonymiser. It finds: customer, vehicles, leads, form submissions (linked, or containing the
e-mail in their payload), quotes (+items, versions), claims, work orders (+items), appointments, communications,
notes, tasks, attachments, consent logs, e-mail contacts, e-mail suppressions, AI conversations (+messages), portal
tokens, GDPR requests, prospects linked to the customer, audit rows of all the above.

**A new table that stores personal data must be added to the locator** (and to `Anonymizer::scrub()` and, if the data
belongs to the subject, to `PersonalDataExporter::collect()`). `tests/Feature/Gdpr/AnonymizerTest` string-searches the
entire database after anonymisation, so a table added to `GdprTestCase::buildSubject()` is checked automatically.

## Services (public API)

| Class | Use |
|---|---|
| `App\Services\Gdpr\ConsentRecorder::record(ConsentType $type, bool $granted, ?Model $subject, ?string $email, string $source)` | Call wherever consent is given/withdrawn. Stores the policy version in force (`gdpr.policy_version`, `gdpr.cookie_policy_version` for cookie types, `gdpr.terms_version` for terms), a keyed hash of the IP, the user agent. `latest($type, $email)` returns the most recent decision. |
| `App\Services\Gdpr\PersonalDataExporter::export($customer, $email, $actor, $request)` | ZIP with `date-personale.json`, `.html`, `.pdf` (dompdf) under `gdpr-exports/<40 hex>/` on the **private** disk + `meta.json`. Kept 7 days (`RETENTION_DAYS`), downloadable only through `gdpr.exports.download` (active user, `admin.access` + `gdpr.process`, audited). Internal notes, token hashes and IP hashes are not exported; attachments are listed, not included. |
| `App\Services\Gdpr\Anonymizer::anonymize(Customer, ?User $actor, bool $force, ?string $reason)` | Irreversible. Refused while the customer has open work orders / claims unless `$force` + actor with `gdpr.process` + reason. Throws `AnonymizationBlockedException` (`->blockers`). |
| `App\Services\Gdpr\GdprRequestService` | `create`, `sendVerification`, `verify`, `markVerifiedManually`, `complete`, `reject`. |
| `App\Services\Gdpr\RetentionPolicy::apply(bool $dryRun)` | Rule => rows deleted. |
| `App\Services\Analytics\EventRecorder::record(string $name, array $meta = [])` | First-party analytics without PII (see below). |

## What anonymisation does

- Customer: name → `Anonimizat`, every contact / identification field emptied, `marketing_consent` false, `anonymized_at` set.
- Vehicles: plate, VIN, notes emptied (make / model / year kept).
- Leads, quotes, claims, work orders, appointments, tasks, notes, communications, form submissions, GDPR requests:
  contact columns emptied; free-text columns are passed through a redactor that replaces every known identifier of the
  person (names, e-mail, phones in national / international / digits-only spellings, plates and VINs with or without
  separators, address, CUI, company name) with `[anonimizat]`; form payloads are emptied.
- Deleted outright: attachment rows **and files**, AI conversations + messages, e-mail contact + its sends, e-mail
  suppression rows, portal tokens, database notifications that mention the person.
- Audit rows of the affected records keep action / author / date but lose `old_values`, `new_values` and personal meta.
- Financial and operational facts are kept: numbers, amounts, dates, statuses, items, insurer claim number.
- One audit entry `gdpr.customer_anonymized` (counts per data set, forced? reason) is the only trace.

Known limits (deliberate, to be accepted or changed by the controller):
- Free text is redacted by matching the identifiers the system knows. Personal data of the subject written in a form
  the system cannot know (a nickname, a third phone number typed in a note) is not detected.
- The e-mail suppression row is deleted with the rest; if the same address is later imported again it could be
  e-mailed. Keeping a hashed suppression would need a schema change (core).
- `jobs` / `failed_jobs` payloads, application log files and backups made before the anonymisation are not scrubbed.
  Backups age out through the backup retention of the Platform module.
- `insurer_claim_number` and `policy_number`: the claim number is kept (needed for reconciliation with the insurer),
  the policy number is redacted.

## Requests from data subjects

Public: `GET /gdpr/cerere` (`gdpr.request`, minimal standalone page), `POST /gdpr/cerere` (`gdpr.request.store`),
`GET /gdpr/verificare/{reference}/{token}` (`gdpr.verify`). Registered in `SystemServiceProvider::boot()` with the
`web` middleware. The Site team can embed the form in its own layout with
`@include('filament.system.gdpr.public-form')` (posts to the same route; errors are in the `gdpr` error bag, the
success flag is `session('gdpr_status') === 'sent'`).

- Honeypot field `website`; throttle 3/minute and 10/hour per IP (`gdpr-request`), 10/minute for verification links.
- Same answer for known and unknown addresses (no enumeration).
- The verification token is random (256 bit), only its sha256 is stored, compared with `hash_equals`, single use,
  valid 7 days, replaced when the link is re-sent.
- Statuses: `new` → `verifying` → `in_progress` → `completed` / `rejected`. `due_at` comes from the core model
  (30 days). After verification the users configured for the `gdpr.request` notification event (default: role
  `admin`) get a database notification and an e-mail that contains only the reference.
- Export and anonymisation are only offered after the identity is verified (link or documented manual check).

## Retention (`gdpr:apply-retention`)

Settings `gdpr.retention_<rule>_months` (0 / empty = keep forever). Defaults: spam submissions 1, submissions that
never became a lead/customer 12, AI conversations 6, expired/revoked portal tokens 1, analytics events 14, audit log
24 months. **The scheduled run deletes nothing until `gdpr.retention_enabled` is switched on** (opt-in, so an
installation never loses data because of defaults nobody reviewed). `--dry-run` only counts, `--force` runs regardless
of the switch (used by the "Aplică retenția acum" button). Each run writes a `cron_runs` row; real runs also an audit
entry `gdpr.retention_applied`. `gdpr:purge-exports` (daily, always on) removes export archives older than 7 days.

Not covered by retention rules: customers / leads / quotes / claims / work orders (accounting and warranty
obligations – erased only on request, through anonymisation), e-mail marketing statistics (Growth module).

### Privacy policy vs. what the application really does (integration review, 2026-12-18)

The public privacy policy (`resources/content/legal.php`, section 6) lists maximum retention periods. Its closing
paragraph was reworded so it is true whether or not `gdpr.retention_enabled` is on: data is removed *periodically, by
automated processes or at the staff's periodic review*, and may stay a short time past the term. It no longer reads
as a promise of automatic deletion. What that means operationally:

| Policy row | Automated? | What is still manual |
|---|---|---|
| Unconverted form submissions (12 mo), spam (1 mo), AI conversations (6 mo), portal tokens (+1 mo), own statistics (14 mo), audit log (24 mo) | Only when **`gdpr.retention_enabled` = on** (daily `gdpr:apply-retention`). Default is **off** – owner decision pending. | While the switch is off somebody must run Sistem → Setări → GDPR → „Aplică retenția acum” periodically (e.g. monthly), otherwise the stated periods are not kept. |
| Customers, quotes, work orders, claims, correspondence ("collaboration + 3 years") | **No rule exists.** | Periodic review by staff; erase through GDPR → anonymise customer. |
| Invoices / accounting documents | Not stored by this application beyond quote PDFs. | Kept in the accounting system under its own rules. |
| Newsletter subscribers, B2B contacts | Unsubscribe / opposition put the address on the suppression list automatically. | Removing stale B2B prospects "without current commercial interest" is a manual review in Creștere. |
| Consent proofs and GDPR requests (3 years) | **No rule exists** (`consent_logs`, `gdpr_requests` are append-only). | Manual clean-up after 3 years, if the controller wants it enforced. |
| Backups | Aged out by the Platform backup retention. | – |

If the admin changes a `gdpr.retention_*_months` value, the table in the published privacy page (CMS → Pagini) must be
edited to match – the page text is not generated from settings.

## Internal analytics

`EventRecorder` stores: event name, path without query string (token-like or personal-looking segments replaced by
`…`), utm source / medium / campaign, a sanitised meta array, and a visitor hash = HMAC(app key, IP + user agent +
date) – not reversible, rotates daily, no cookie. Meta keys that look personal (name, email, phone, plate, VIN,
address, message, …) are dropped, as are values that look like an e-mail address, phone number, Romanian plate, VIN
or CNP; nested arrays are dropped. Bots are ignored. Switch: `analytics.internal_enabled`.

## Secrets and logs

SMTP passwords and the Meta Conversions API token are stored encrypted (`Setting` encrypted flag), are never loaded
into the Livewire state of the settings pages, and the audit entry of a settings change lists field names only.
Failed logins are audited with the e-mail that was typed (needed to investigate attacks) but never the password.
