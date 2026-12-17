# Tracking, consimțământ și atribuire

## 1. Principii

- Nimic de la Google sau Meta nu este cerut de browser înainte de consimțământ. HTML-ul paginii nu conține niciodată scripturile lor;
  `tracking.js` le injectează abia după acordul pe categoria potrivită.
- Google Consent Mode v2: toate semnalele pornesc `denied`. „Advanced consent mode” (ping-uri fără cookie înainte de acord) există doar
  ca opțiune explicită (`analytics.advanced_consent_mode`, implicit oprit) – activați-o numai după o decizie asumată.
- Nicio dată personală nu ajunge în platformele de analiză: evenimentele trec printr-o listă de nume permise, o listă de parametri
  permiși și un filtru care elimină e-mailuri, telefoane, numere de înmatriculare și serii VIN (în browser și din nou pe server).
- Statistica proprie (`analytics_events`) nu folosește cookie-uri și funcționează fără consimțământ; nu conține date personale.

## 2. Bannerul de cookie-uri (CMP)

- Categorii: necesare (mereu active), preferințe, analiză, marketing. Butoane cu aceeași pondere vizuală: „Respinge toate”, „Personalizează”, „Acceptă toate”.
- Cookie propriu `pg_consent` (≈6 luni): versiunea politicii, momentul alegerii, opțiunile. Fără identificator de utilizator.
- Dovada: `POST /pg/consent` (limitat la 12/minut) scrie trei rânduri în `consent_logs` prin `App\Services\Gdpr\ConsentRecorder`
  (categoria, acordat/refuzat, versiunea politicii, amprenta IP, user-agent, sursa `cookie-banner:<acțiune>`).
- Reafișare: la expirare sau când se schimbă `gdpr.cookie_policy_version` (serverul refuză cu 409 o alegere făcută pe o versiune veche).
- Redeschidere: orice element cu `data-consent-open` sau link către `#setari-cookie` (există în meniul `footer-legal`: „Setări cookie”).
- Oprire completă a bannerului: `gdpr.cookie_banner_enabled` (nu o opriți dacă folosiți vreo integrare de mai jos).

## 3. Configurare (Setări → Analiză)

| Setare | Exemplu | Efect |
|---|---|---|
| `analytics.ga4_measurement_id` | `G-XXXXXXXXXX` | Google Analytics 4, după acordul „analiză” |
| `analytics.gtm_id` | `GTM-XXXXXXX` | Google Tag Manager, după „analiză” sau „marketing”. Folosiți GTM **sau** GA4 direct, nu ambele pentru aceeași proprietate. |
| `analytics.google_ads_id` | `AW-123456789` | Google Ads, după „marketing” |
| `analytics.google_ads_conversion_labels` | `{"generate_lead":"AbCdEf"}` | eticheta de conversie pe eveniment |
| `analytics.meta_pixel_id` | `1234567890123` | Meta Pixel, după „marketing” |
| `analytics.meta_capi_enabled` + `analytics.meta_capi_token` (criptat) | – | Meta Conversions API, de pe server |
| `analytics.meta_capi_test_code` | `TEST12345` | doar pe durata testării în Events Manager |
| `analytics.advanced_consent_mode` | `false` | vezi principiile |
| `analytics.internal_enabled` | `true` | statistica proprie |

Identificatorii sunt validați ca format; o valoare greșită este ignorată.

### Pași GA4

1. Creați proprietatea GA4 și fluxul web; copiați ID-ul `G-…` în setare.
2. În GA4 → Administrare → Evenimente: marcați `generate_lead` (și, după caz, `appointment_request`, `claim_request`, `quote_accepted`) ca evenimente-cheie.
3. Verificați cu DebugView: fără acord nu apare nimic; după „Acceptă toate” apar `page_view` și evenimentele de mai jos.

### Pași Google Ads

1. Creați acțiunea de conversie „Trimitere formular”; copiați `AW-…` și eticheta conversiei în setări.
2. **Platforma trebuie să adauge domeniile Google Ads în CSP** (vezi §6) – în prezent lipsesc.

### Pași Meta

1. Pixel ID în `analytics.meta_pixel_id`.
2. Conversions API: generați un token în Events Manager, salvați-l în `analytics.meta_capi_token` (se stochează criptat), activați `analytics.meta_capi_enabled`.
3. Deduplicare: evenimentul din browser și cel de pe server trebuie să poarte același `event_id` (vezi §5).

## 4. Evenimente

Declanșare: atribut `data-track="<eveniment>"` + `data-track-*` pentru parametri, sau
`window.dispatchEvent(new CustomEvent('pg:track', { detail: { name, params } }))`, sau `window.PG.track(name, params)`.
Linkurile `tel:`, `wa.me`, `mailto:` sunt urmărite automat.

| Eveniment | Când | Parametri permiși |
|---|---|---|
| `form_start` | prima interacțiune cu un formular | `form_key` |
| `form_step` | trecerea la un pas | `form_key`, `step`, `step_name` |
| `form_submit` | trimitere reușită | `form_key`, `has_photos`, `photo_count`, `event_id` |
| `form_error` | validare eșuată | `form_key`, `step` |
| `generate_lead` | solicitare înregistrată | `form_key`, `lead_type`, `service_slug`, `event_id` |
| `appointment_request`, `claim_request`, `b2b_lead` | tipuri specifice de solicitare | idem |
| `quote_accepted`, `quote_rejected` | decizie pe oferta online | `status`, `event_id` |
| `phone_click`, `whatsapp_click`, `email_click`, `directions_click`, `social_click`, `cta_click` | clic | `location`, `link_type`, `network` |
| `service_interaction` | animațiile interactive | `interaction`, `animation`, `item`, `position` |

Lista completă de parametri: `EventPolicy::PARAM_KEYS`. Orice alt parametru este eliminat. Nu trimiteți niciodată nume, e-mail,
telefon, număr de înmatriculare, VIN, text liber din formulare.

## 5. Atribuire (UTM, prima și ultima sursă)

- Server: middleware-ul `CaptureAttribution` reține în sesiune sursa vizitei (UTM, prezența `gclid`/`fbclid` – nu valoarea lor, domeniul
  de proveniență, pagina de intrare). Nu se stochează nimic pe dispozitiv fără acord.
- Browser: cu acordul „analiză”, cookie-ul `pg_attr` (90 de zile) păstrează prima și ultima sursă între vizite.
- `window.PG.attribution.get()` → `{ first, last }`; formularele cu atributul `data-pg-attribution` primesc automat câmpuri ascunse `attribution[...]`.
- PHP: `App\Services\Seo\Attribution::fromRequest($request): array` → `utm_source, utm_medium, utm_campaign, utm_term, utm_content, has_gclid, has_fbclid, referrer_host, landing_page, first_touch[...]` (validat, fără date personale).

### Contract pentru echipa de formulare / portal (nu este încă legat – vezi „Nefăcut”)

```php
$attribution = \App\Services\Seo\Attribution::fromRequest($request);            // de salvat pe lead
app(\App\Services\Seo\Tracking\MetaConversionsApi::class)->send(
    'Lead', $eventId, $marketingConsent,                                         // același $eventId ca în browser
    ['email' => $email, 'phone' => $phone, 'user_agent' => $request->userAgent()],
    url()->current(), ['form_key' => 'quote'],
);                                                                               // întoarce false și nu face nimic dacă nu e configurat / fără acord
```

În pagina de confirmare: `pg:track` cu `generate_lead` și același `event_id`.

## 6. CSP – domenii necesare

`App\Platform\Security\Csp` adaugă deja domeniile pentru GA4/GTM (`www.googletagmanager.com`, `*.google-analytics.com`,
`*.analytics.google.com`) și Meta (`connect.facebook.net`, `www.facebook.com`) când ID-urile sunt setate.

**Lipsesc (de adăugat de Platformă când `analytics.google_ads_id` este setat):**
`script-src https://www.googletagmanager.com`; `img-src https://www.googleadservices.com https://googleads.g.doubleclick.net https://www.google.com https://www.google.ro`;
`connect-src https://www.googleadservices.com https://googleads.g.doubleclick.net https://www.google.com https://pagead2.googlesyndication.com`;
`frame-src https://td.doubleclick.net https://www.googletagmanager.com`.
Conversions API pleacă de pe server (`graph.facebook.com`) și nu are nevoie de CSP.

## 7. Verificare

- PHP: `php artisan test tests/Feature/Seo tests/Unit/Seo` (consimțământ, versiune politică, evenimente, atribuire, CAPI cu `Http::fake`).
- JS: `node --test tests/Js/Seo/*.test.js` (stare Consent Mode, ce taguri se încarcă, filtru PII, atribuire).
- Nefăcut: test într-un browser real cu ID-uri reale GA4/Ads/Meta (nu există conturi) – de făcut la configurare, cu DebugView / Tag Assistant / Events Manager.
