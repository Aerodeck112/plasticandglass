# Forms & client portal – rebuild notes

Owner: Forms & Client Portal module. Legacy analysis: `migration/legacy-site/FORMS_ANALYSIS.md`.
Code: `app/Services/Forms`, `app/Services/Crm/LeadIntake*`, `app/Http/Controllers/{Forms,Portal}`, `app/Services/Portal`,
`resources/views/{forms,portal}`, `resources/js/entries/{forms,portal}.js`, `resources/js/forms/*`.

## 1. How it works

- Definitions live in `form_definitions` (seeded by `FormDefinitionsSeeder` from `App\Services\Forms\FormCatalog`, never overwritten once
  edited in admin). `FormRepository` → `FormSchema` → one generic Blade renderer (`forms.partials.form`) and one validator
  (`FormValidator`, used by `SubmitFormRequest`). The browser script only enhances the same HTML.
- Include anywhere: `@include('forms.partials.form', ['form' => 'cerere-oferta', 'service' => $slug])`, or the ready partials
  `forms.partials.contact`, `forms.partials.quick-quote`, `forms.partials.service-short`.
- Pages: `/cerere-oferta` (`forms.quote`), `/reparatii-prin-asigurare/solicitare` (`forms.claim`), `/programari` (`forms.appointment`),
  `/solicitare-trimisa` (`forms.thanks`). **Pages that embed a form must not be full-page cached** (CSRF, time-trap and draft tokens are per visitor).
- Submission → `LeadIntakeService::handle()` in one transaction: FormSubmission (`PG-C-…`) → Customer (dedupe) → Vehicle → Lead (`PG-L-…`)
  → Attachments (private disk) → ConsentLogs (+ EmailContact only for ticked marketing) → [Appointment `requested` for `programare`]
  → after commit: `LeadCreated` event, queued confirmation e-mail (customer) and staff e-mail → redirect to the thank-you page.

## 2. Parity – form A „Solicitare deviz – Service Auto” → `cerere-oferta`

| Legacy field (name) | New field | Status |
|---|---|---|
| Ce serviciu solicitați? (`services[]`, 7 chips) | `services[]` – same 7 options, same labels | identical, required |
| Încarcă talon / carte auto (`car_doc`) | `car_doc` – 1 file, JPG/PNG/WebP/PDF, 10 MB | identical, required (to confirm, §6) |
| OCR talon (beta) info box + status | `ocr` box, same texts and status messages | identical texts; self-hosted engine |
| Nr. înmatriculare (`car_plate`) | `car_plate` | identical, required; normalised (upper-case, no spaces) |
| VIN (`vin`) | `vin` | optional; now validated when filled (17 chars, no I/O/Q) |
| Descriere solicitare deviz (`request_desc`) | `request_desc` | identical, required |
| Atașează poze (`photos[]`, max 6) | `photos[]` max 6, 10 MB each | identical, optional |
| Nume / Prenume (`last_name`, `first_name`) | same | identical, required |
| Email (`email`) | same | identical, required |
| Telefon (`phone`) | same | optional as in legacy; **required only if** the visitor chooses to be contacted by phone / WhatsApp |
| Acord GDPR (`gdpr`) | `gdpr` | required; text reworded as a processing notice with a link to the privacy policy |
| – | `car_make`, `car_model`, `car_year` | NEW, optional |
| – | `insurance_repair` (Nu / Da / Nu știu încă) | NEW, optional; „Da” sets `via_insurance` on the lead |
| – | `contact_method`, `contact_time` | NEW, optional |
| – | `marketing` | NEW, optional, never pre-ticked, logged separately |

Layout: the legacy single page became 4 steps (Serviciu → Autovehicul → Detalii & fotografii → Contact & confirmare) with a progress bar.

## 3. Parity – form B „Daune auto – solicită programare” → `dauna-auto`

Same 3 steps as the legacy form.

| Legacy field | New field | Status |
|---|---|---|
| Step 1: Nume, Prenume, Email, Telefon | same names | identical, all required |
| Marcă auto, Model | `car_make`, `car_model` | identical, required |
| An fabricație | `car_year` | optional, range checked |
| Nr. înmatriculare | `car_plate` | identical, required |
| VIN / Serie șasiu (opțional) | `vin` | optional, validated when filled |
| Step 2: Zona afectată (6 chips) | `damage_area[]` | identical options, required |
| Mașina se poate deplasa? | `drivable` | identical |
| Ai dosar de daună deschis? | `claim_open` | identical |
| Asigurator / Număr dosar (only when „Da”) | `insurer`, `claim_number` | conditional as before; **insurer is free text, no insurer names or examples are suggested** |
| Descriere daună | `damage_desc` | identical, required |
| Step 3: Tip solicitare (3 options) | `request_type` | identical |
| Interval preferat | `time_window` | identical options |
| Urgent? | `urgent` | identical |
| Poze (3–8) | `photos[]` | 3–8 enforced **on the server** too (minimum editable in the definition) |
| Acord GDPR | `gdpr` | as in form A |
| – | `insurance_type` (RCA / CASCO / Nu știu), `event_date` | NEW, optional |
| – | `marketing` | NEW, optional |

Result: Lead of type `claim`; `via_insurance = true` when `claim_open = Da` or an insurance type RCA/CASCO is chosen. **No `Claim` record is
created** – the structured answers stay in the submission payload and the lead description, staff open the claim file in CRM.

Hidden conditional fields: in the browser they are disabled and emptied when their condition stops holding; on the server
`FormValidator::clean()` drops the value of any field whose condition does not hold, so a hidden field can never be submitted.

## 4. Intentional differences from the legacy forms

1. **No WordPress / Fluent Forms, no CDN.** OCR runs with tesseract.js served from this site (`public/vendor/tesseract/`, copied by
   `npm run build`), loaded only after a document photo is chosen and only on capable devices (WebAssembly + Worker, ≥ 2 GB / 2 cores,
   no data-saver). It never blocks sending. CSP: the quote page alone gets `'wasm-unsafe-eval'` (+ `worker-src blob:`) through the
   Platform's `Csp::allowWasm()`.
2. OCR extraction keeps the legacy rules (first 17-character VIN token; first 1–3 words forming `^[A-Z]{1,2}[0-9]{2,3}[A-Z]{3}$`; only
   empty fields are filled) with one improvement: in a 17-character token the look-alikes O/Q → 0 and I → 1 are corrected, because a VIN
   cannot contain those letters. Filled fields get the hint „Completat automat din document – verifică datele.”
3. **Duplicate plate rule** – see §5.
4. Uploads: compressed in the browser (max 2000 px, JPEG q 0.8), sent one by one to a temporary session-bound folder
   (`storage/app/private/tmp-uploads/<random>/`), re-encoded on the server (EXIF/GPS removed), PDFs with active content refused,
   purged after 24 h (`forms:purge-temp-uploads`, hourly). HEIC is converted by the browser when it can decode it; a raw HEIC file is refused by the server.
5. Anti-spam without captcha: honeypot, signed time-trap, per-IP and per-contact limits, content heuristics → `spam_score`.
   Spam is stored (`status = spam`) with no lead and gets the same thank-you page. Optional captcha hook:
   `App\Services\Forms\Spam\CaptchaVerifier` + setting `forms.captcha_provider` (off, nothing bundled).
6. Draft autosave in `sessionStorage` only (ends with the tab; consent boxes are never restored; cleared on submit).
7. Works without JavaScript: all steps stacked, native file inputs, full server validation.
8. Customer matching (security): by e-mail first, then by phone. Existing customer data is **never overwritten**; differences are
   written as a system communication on the customer. A phone-only match never receives a portal link and the e-mail on file is never
   replaced by a form value (prevents account takeover by someone who knows a phone number).
9. Confirmation e-mail: request number, non-sensitive summary (no VIN, no free text, no files), no promised response time, portal link
   only when the address equals the one stored on the customer record.
10. The thank-you page shows the request number and fires `pg:track` (`generate_lead`, `form_key`, `lead_type`, `event_id`) – no personal data.

## 5. Duplicate plate rule (exact semantics)

Owner decision relayed by the project lead: asked whether to keep the legacy rule, the owner answered „da”. **The lead interpreted this
one-word answer as "enable the rule"** – please confirm (§6).

- Setting `forms.block_duplicate_plate` = **true** by default (admin switch). Applies only to forms whose definition has
  `duplicate_check` (the quote form, like the legacy rule).
- A new quote request is refused only when a lead for the same normalised plate exists that is **open** (not closed, stage neither won
  nor lost) and was created in the last `forms.duplicate_window_days` (default **30**) days. A closed / won / lost or older request never
  blocks a returning customer.
- The visitor sees a friendly notice: we already have a request for this number, we will contact you – or call us at the company phone
  (from settings, hidden when empty) – plus the link „trimite-mi un link de acces” to the portal.
- The refused attempt is stored as a FormSubmission with status `archived`, linked to the existing lead, with a note on that lead.
- Early check: after the plate field the browser asks a throttled endpoint (10/min/IP) that answers only `{"duplicate": true|false}`.
  Note: this confirms to anyone that *some* open request exists for a plate (the legacy form disclosed the same on submit).
- Independently of the switch, every new lead whose plate, VIN or e-mail matches a recent lead gets a pinned note „Posibil duplicat”.

## 6. To be confirmed by the company

1. Duplicate rule: is "enabled, open requests only, 30 days" what was meant by „da”?
2. Quote form: is the registration document really mandatory (as on the old site)? It stops visitors who do not have it at hand.
3. Quote form: phone stays optional (legacy) – or should it be required?
4. Appointment form: working days Monday–Friday and the time windows offered (taken from the legacy claim form); max 90 days ahead.
5. Contact form keeps a single „Nume Prenume” field (as on the old site).
6. OCR was verified only with synthetic images – it must be tried with a few real registration documents before being advertised.
7. Texts of the processing notice (`gdpr.processing_notice`) and of the marketing consent.
8. Who receives the "new request" e-mail (notification routing / `mail.notifications_to`).

## 7. Client portal

- `/portal/acces/{token}` exchanges a hashed, expiring, revocable `PortalToken` for a 30-minute idle session (`portal.session_minutes`)
  and redirects to clean URLs. `/portal/autentificare` sends a new 48 h link; the answer is identical for known and unknown addresses.
- Sections: requests + timeline, quotes (view, PDF, accept / refuse through `QuoteService`), extra documents upload, work orders
  (status, estimate, customer-visible notes and flagged photos only), appointments (reschedule request = message), messages, documents,
  „Datele mele” (GDPR export / erasure requests through `GdprRequestService`).
- New column `attachments.is_customer_visible` (default false). Files sent through public forms are **not** shown in the portal by
  default; files uploaded in the portal are. Staff need a toggle in CRM to publish a file to the customer.
- Staff → customer message: `App\Services\Portal\PortalMessenger::sendToCustomer($customer, $body, $related, $by)`; the e-mail contains
  only a link, never the message text.
- Headers: `X-Robots-Tag: noindex`, `Cache-Control: no-store`, `<meta name="referrer" content="no-referrer">`. The global
  `SecurityHeaders` middleware currently overwrites the `Referrer-Policy` *header* set by the portal with
  `strict-origin-when-cross-origin`; the meta tag still makes the document policy `no-referrer`, but file downloads rely on the header.

## 8. Tests

- `php artisan test tests/Feature/Forms tests/Unit/Forms tests/Feature/Portal`
- Browser: `tests/e2e/forms/run.sh` (own SQLite file, own port 8419, Playwright Chromium, mobile 390 px + desktop). Screenshots:
  `docs/internal/screens/forms/`.
