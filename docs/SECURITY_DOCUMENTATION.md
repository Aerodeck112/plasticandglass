# Documentație de securitate (platformă)

## 1. Antete HTTP

Middleware global `App\Http\Middleware\SecurityHeaders` (toate răspunsurile aplicației):

| Antet | Valoare |
|---|---|
| `Content-Security-Policy` | vezi §2 (sau `…-Report-Only` când `security.csp_report_only` este activ) |
| `Strict-Transport-Security` | doar pe HTTPS; `max-age` 180 de zile (`PLATFORM_HSTS_MAX_AGE`) |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` public, `SAMEORIGIN` în `/admin` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | camera și geolocația doar pentru site, restul dezactivate |
| `Cross-Origin-Opener-Policy` / `-Resource-Policy` | `same-origin` |
| `Cache-Control: no-store` | pe răspunsurile autentificate și pe tot `/admin`, `/install` |

## 2. Content Security Policy

`App\Platform\Security\Csp` generează politica pentru fiecare cerere, cu un **nonce** unic.

- **Site public (strict):** `default-src 'self'`; `script-src 'self' 'nonce-…'` (fără `unsafe-inline`, fără `unsafe-eval`);
  `style-src 'self' 'nonce-…'`, atributele `style=""` permise; `object-src 'none'`; `frame-ancestors 'none'`; `form-action 'self'`.
- **Integrări (doar când ID-ul este setat și valid în Setări → Tracking):** GA4/GTM (`analytics.ga4_measurement_id`, `analytics.gtm_id`),
  Google Ads (`analytics.google_ads_id`), Meta Pixel (`analytics.meta_pixel_id`), hărți Google (`company.maps_url` sau coordonate).
  Un ID invalid nu adaugă nimic în politică.
- **Panou de administrare (`/admin`, `/livewire…`):** politică separată, compatibilă cu Filament/Livewire/Alpine:
  `script-src 'self' 'nonce-…' 'unsafe-eval'`, `style-src 'self' 'unsafe-inline'`, `img-src 'self' data: blob:` (avatars are generated locally by `App\Support\Filament\InitialsAvatarProvider`; no third-party image host).
  `unsafe-eval` este necesar pentru Alpine.js și este limitat la zona de administrare.

### Pentru dezvoltatorii celorlalte module
- Orice `<script>` sau `<style>` inline (inclusiv JSON-LD și „data islands”) are nevoie de `nonce="{{ csp_nonce() }}"`. `@vite` îl primește automat.
- Pagini care rulează WebAssembly / web workers din `blob:` (OCR cu tesseract.js pe formulare): middleware de rută **`csp.wasm`**
  (adaugă `'wasm-unsafe-eval'` la `script-src`, `blob:` la `worker-src`, `data:`/`blob:` la `connect-src`) sau, din cod,
  `app(\App\Platform\Security\Csp::class)->allowWasm()`. Alte surse punctuale: `->add('img-src', 'https://exemplu.ro')`.
- Surse globale suplimentare: `config/platform.php` → `security.csp.extra`.
- Depanare: activați „CSP doar raportare” în Setări → Securitate și urmăriți consola browserului.

## 3. Sesiuni, cookie-uri, HTTPS

- Cookie de sesiune `HttpOnly`, `SameSite=Lax`; în producție cu adresă `https://` devine `Secure` și primește prefixul `__Host-`.
- Sesiunile instalării de producție sunt pe fișiere, criptate (`SESSION_ENCRYPT=true`).
- ID-ul de sesiune este regenerat la autentificare (Filament/Laravel) și la validarea codului de instalare.
- `ForceHttpsAndCanonicalHost`: în producție redirecționează (301) către HTTPS și către gazda din `APP_URL`.
- `TRUSTED_PROXIES` / `TRUSTED_HOSTS` în `.env` pentru găzduiri în spatele unui proxy (Cloudflare). Implicit nu se are încredere în niciun proxy.
- `APP_DEBUG` este forțat `false` pentru cererile web în producție, indiferent de `.env`.

## 4. Limitarea cererilor

Limitatoare denumite (folosite cu `throttle:<nume>`), valori pe minut în `config/platform.php` → `security.rate`:
`global` (600, aplicat întregului grup web), `forms` (6), `login` (5), `api` (60), `ai` (12), `portal` (30), `tracking` (120),
`install` (240), `cron` (4). Mesajul „429” este în limba română.

## 5. Fișiere încărcate – `App\Platform\Security\UploadInspector`

`inspect($fișier, 'image'|'document'|'any')` → `UploadResult` (`ok`, `error`, `mime`, `extension`, `safeName`, dimensiuni).
Verifică: extensie permisă (jpg, jpeg, png, webp, gif, pdf), extensii duble periculoase, tip real (finfo), marcaje de cod
(`<?php`, `<script`, `#!/…`), decodare completă a imaginii cu GD, limită de 60 MP, structura PDF, dimensiune maximă
(`security.upload_max_image_kb`, `security.upload_max_document_kb`). Numele clientului nu este folosit niciodată: se generează unul aleator.
SVG și arhivele sunt respinse.

## 6. Arhive ZIP – `App\Platform\Security\SafeZip`

Respinge înainte de a scrie ceva: căi absolute, `..`, backslash, caractere de control, scheme de flux, legături simbolice și fișiere
speciale, intrări criptate, duplicate (inclusiv diferențe doar de majuscule), conflicte fișier/director, prea multe intrări, fișiere
prea mari, rată de compresie suspectă. La extragere dimensiunea reală este comparată cu cea declarată și fiecare țintă este verificată
să rămână în directorul de destinație (inclusiv prin directoare care sunt legături simbolice).

## 7. Programul de instalare

Cod din fișier în afara directorului public, comparat în timp constant, 5 încercări/minut; toți pașii sunt POST + CSRF; starea
asistentului este criptată pe disc; parola administratorului este păstrată doar ca hash; valorile scrise în `.env` sunt validate
(fără caractere de control) și citate corect; după blocare toate rutele `/install` răspund 404.

## 8. Fișiere care nu trebuie să fie accesibile din browser

- Varianta A/B: doar `public/` este în rădăcina web. Varianta C: `.htaccess` din rădăcină rescrie totul în `public/`.
- `public/.htaccess`: fără listare de directoare, fișierele ascunse și cele cu extensii sensibile sunt refuzate, nu se execută PHP sub
  `/storage`, singurele puncte de intrare PHP sunt `index.php` și `emergency-rollback.php`.
- `storage/`, `storage/app/backups`, `storage/app/private/updates`, `bootstrap/cache` primesc și ele `.htaccess` cu „deny all”.
- Descărcările (backup-uri, documente) trec prin controlere cu autorizare și sunt înregistrate în audit.

### Verificări efectuate
- Server PHP integrat, instalare reală din ZIP (producție, `APP_DEBUG=false`): `/.env`, `/.env.example`, `/storage/logs/laravel.log`,
  `/storage/app/backups/…`, `/storage/app/installed.lock`, `/composer.json`, `/artisan`, `/vendor/autoload.php`, `/config/platform.php`,
  `/../.env`, `/..%2f.env`, `/app-path.php` → toate **404**; `/install` după blocare → 404; `/emergency-rollback.php` dezactivat → 404.
- Nonce-ul CSP diferă la fiecare cerere (verificat în antetele a trei cereri consecutive).
- Fișierele `.htaccess` au fost **revizuite, dar nu executate**: în mediul de dezvoltare nu există Apache/LiteSpeed. De verificat pe
  găzduirea reală (pasul 4.5 din ghidul de instalare).
- `composer audit --locked` (18.12.2026): **„No security vulnerability advisories found.”**

## 9. Actualizări și backup

Vezi `UPDATE_SYSTEM_GUIDE.md` (semnătură Ed25519 cu cheie publică fixată, căi protejate, rollback) și `BACKUP_RESTORE_GUIDE.md`
(criptare XChaCha20-Poly1305 + Argon2id, verificare, restaurare cu confirmare).

## 10. PWA pentru panoul de administrare

- Manifest `/admin/manifest.webmanifest` (scope `/admin`), service worker `/admin/sw.js`.
- Service worker-ul păstrează în cache **doar** resurse statice versionate (build, resursele Filament, fonturi, pictograme) și pagina
  generică „Fără conexiune”. Nu păstrează niciodată pagini HTML, răspunsuri Livewire/API, documente, fotografii sau descărcări
  (listă explicită de interdicții + doar GET, aceeași origine, răspuns 200 fără `no-store`/`private`).
- Versiune nouă: apare „Versiune nouă disponibilă – Actualizează”; noul service worker preia controlul doar după confirmare.
- Pictograme: monogramă originală generată cu GD; `php artisan platform:pwa-icons cale/logo.png` le înlocuiește cu sigla firmei.
- **Limitare:** notificările push web nu sunt implementate (ar necesita o bibliotecă pentru VAPID/criptarea mesajelor, adică o
  dependență nouă). Notificările rămân în aplicație și pe e-mail.

## 11. Stare sistem

Admin → Sistem → Stare sistem (`settings.manage`) și `php artisan platform:doctor [--json]`: bază de date, mod depanare, HTTPS, cron,
coadă, sarcini eșuate (reîncercare/ștergere), copii de siguranță, spațiu pe disc, extensii, comutatoare de securitate. Jurnalul
aplicației este afișat cu parolele, token-urile, cheile, adresele de e-mail și numerele de telefon mascate.
