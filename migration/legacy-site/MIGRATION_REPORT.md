# MIGRATION_REPORT – plasticandglass.ro → aplicația nouă

Data auditului: 2026-12-17. Tot ce urmează provine din partea publică a site-ului; nimic nu a fost inventat. Necunoscutele sunt marcate „DE VERIFICAT MANUAL”.

## 1. Ce a fost recuperat

| Element | Cantitate | Unde |
|---|---|---|
| URL-uri descoperite și verificate (cu lanțuri de redirect) | 49 crawl-ate + tipare | `raw/crawl_index.json`, `URL_REDIRECT_MAP.csv` (63 rânduri) |
| HTML brut | 40 documente (+ antete HTTP) | `raw/html/` |
| JSON REST public | index, types, taxonomies, pages (14), posts (0), media (186 listate; 113 redactate), categories, tags, users, comments, search | `raw/api/` |
| Sitemap-uri + robots.txt | 4 fișiere | `raw/sitemaps/` |
| CSS pentru analiză | 27 fișiere | `raw/css/` |
| Pagini cu conținut | **14** (13 publice + `/crm/`) – text integral verbatim | `CONTENT_INVENTORY.md`, `data/pages.json` |
| Servicii reale | **10** (6 cu pagină proprie, 4 doar menționate) | `data/services.json` |
| Slide-uri hero | 4 | `data/slides.json` |
| Meniu | 4 intrări principale + 9 subintrări | `data/menu.json` |
| Date firmă | denumire, adresă, 1 telefon, 1 e-mail, Facebook, hartă | `data/company.json` |
| Imagini la rezoluție originală | **74 fișiere, 50.3 MB** (terț (stock, cu logo suprapus): 23, autentic: 21, terț (temă demo): 8, proprietar: 7, terț (stock): 5, terț (Canva/stock): 5, probabil autentic: 2, proprietar (grafică cu afirmație): 1, mixt/incert: 1, terț: 1) | `assets/uploads/`, `assets/manifest.json`, `data/images.json` |
| Capturi de ecran | 36 pagini întregi (18 × desktop 1440 + 18 × mobil 390) + 2 cu bannerul cookie + 36 stări de formular/slider/meniu | `screenshots/`, `screenshots/forms/` |
| Formulare documentate | 5 (2 de solicitare + contact + contact scurt + newsletter) | `FORMS_ANALYSIS.md`, `forms/*.json` |
| Cod sursă formulare (HTML/JS/CSS inline) | 8 fișiere | `forms/*.source.html`, `forms/src__*` |

Fișiere pentru seeder: `data/company.json`, `data/pages.json` (slug, titluri, meta, `body_html` curățat cu marcaje `[[FORMULAR:cheie]]`, text, imagini cu cale locală), `data/services.json`, `data/menu.json`, `data/images.json`, `data/slides.json`.

## 2. Ce lipsește de pe site (nu poate fi migrat, trebuie furnizat)

| Element | Stare |
|---|---|
| CUI, nr. Registrul Comerțului | absent – DE VERIFICAT MANUAL |
| Program de lucru | absent – DE VERIFICAT MANUAL |
| Cod poștal, coordonate GPS / Place ID Google | absent – DE VERIFICAT MANUAL |
| WhatsApp, alte rețele în afară de Facebook | absent – DE VERIFICAT MANUAL |
| Politică de confidențialitate, politică cookies, termeni și condiții | inexistente – de redactat |
| Testimoniale / recenzii | inexistente |
| Prețuri | inexistente |
| Parteneriate cu asiguratori | nedeclarate (doar exemple în placeholder: „Allianz, Groupama”) |
| Blog, FAQ, pagină de programări, soluții pentru companii, flote, portofoliu | inexistente – paginile-țintă pornesc fără conținut vechi |
| Texte pentru Mecanică, Diagnoză, Climatizare, Electrică auto | doar 1–2 fraze (sau nimic, la Electrică) |
| Logo vectorial | inexistent |
| Documente / PDF-uri | niciunul legat din site |

## 3. De verificat manual (listă de lucru)

1. **Denumirea juridică exactă** („Plastic and Glass România S.R.L” în footer), CUI, nr. J, sediu.
2. **Adresa**: „Strada Livezeni 2” (home) vs „Livezeni nr.2” (hartă) – forma corectă + cod poștal + coordonate.
3. **Telefonul** +40 724 222 024 – este cel curent? Există și alte numere / WhatsApp?
4. **E-mailul** plasticandglass@yahoo.com – rămâne adresa publică?
5. **Programul de lucru** (intervalele din formular 8–12 / 12–16 / 16–19 sugerează 8–19, neconfirmat).
6. **Afirmații**: „20+ Ani de Experiență”, „din 2002”, „garanție extinsă”, „montaj parbrize la domiciliu”, „consultanță gratuită”, „materiale certificate”, „decontare directă”, „regie proprie”.
7. **Lista serviciilor**: se mai oferă Climatizare și Diagnoză? Electrică auto și Mecanică sunt servicii reale (apar în formular)?
8. **Licența imaginilor** marcate „terț” în `ASSETS_INVENTORY.md` (slider, bannere, iconițe) și proveniența perechii before/after.
9. **Logo**: fișier sursă vectorial.
10. **Formulare** (vezi `FORMS_ANALYSIS.md` §6): mesaje de succes/eroare, validări de pe server, destinatari e-mail, regula de duplicat pe nr. de înmatriculare, dacă telefonul rămâne opțional la deviz, dacă OCR-ul se păstrează.
11. **CRM vechi**: lista de statusuri, tipuri, responsabili; exportul lead-urilor existente și al fișierelor clienților (migrare privată).
12. **Redirect HTTP→HTTPS** (portul 80 nu a putut fi testat din mediul de audit) și paginile din `/glass/` (necrawl-ate, conform robots.txt).
13. **Conturi externe**: Google Site Kit / Analytics (`GT-KDDGBWPG`), Search Console, Facebook Pixel `2019223385640226`, pagina Facebook, eventual profil Google Business – acces și continuitate.
14. **Mailchimp**: există cont/listă? (formularul actual nu este conectat).

## 4. Riscuri

| # | Risc | Impact | Recomandare |
|---|---|---|---|
| 1 | **Date personale expuse acum**: 113 fișiere încărcate prin formulare/CRM (poze mașini, foarte probabil și taloane) sunt publice în biblioteca media și enumerabile prin REST | GDPR, reputație | Proprietarul/agenția trebuie să restricționeze imediat `/wp-json/wp/v2/media` și accesul direct la `wp-content/uploads/2026/`, apoi să mute fișierele în spațiu privat. După migrare: 410 pe aceste URL-uri și ștergere de pe serverul vechi. Nu le-am descărcat și nu le-am deschis. |
| 2 | Pierderea lead-urilor existente | operațional | CRM-ul vechi ține datele în WordPress; exportul trebuie făcut înainte de oprirea site-ului. |
| 3 | Pierdere de trafic la schimbarea tuturor URL-urilor (slash final eliminat, slug-uri noi) | SEO | Implementați toate redirecturile 301 din `URL_REDIRECT_MAP.csv` într-un singur salt; păstrați `/parbrize/` și cele 3 slug-uri rupte dar legate; trimiteți noul sitemap în Search Console. |
| 4 | Conținut preluat cu afirmații nepermise de regulile proiectului | conformitate | Textele sunt livrate verbatim pentru arhivă; la import marcați ca ciornă și eliminați „garantat”, „garanție extinsă”, insignele, „20+ ani” până la confirmare. |
| 5 | Imagini stock fără licență dovedită | juridic | Folosiți doar imaginile „proprietar”/„autentic” până la confirmare (28 fișiere sigure + 2 probabile). |
| 6 | Text SEO generic/duplicat și alt-uri umplute cu cuvinte-cheie | SEO | Nu preluați alt-urile; rescrieți meta descrierile de tip listă; un singur H1 per pagină. |
| 7 | Dependența formularului de un CDN terț pentru OCR | funcțional | Servire locală sau renunțare. |
| 8 | Service worker-ul CRM-ului vechi (`/crm-sw.js`) pe telefoanele personalului | funcțional | Răspuns 410 pe `/crm-sw.js` și `/crm-manifest.json`. |
| 9 | Numele de utilizator WordPress expuse (`plastic`, `zoli`) și URL-ul de login legat public | securitate (site vechi) | de semnalat agenției; dispare odată cu migrarea. |

## 5. Limitele auditului
- Fără autentificare, fără `/glass/`, fără trimiterea vreunui formular → tot ce ține de server este necunoscut.
- Gazde blocate de mediul de audit: `cdn.jsdelivr.net` (OCR neobservat), `maps.google.com` (harta apare goală în capturi), `googletagmanager.com`, `connect.facebook.net`, HTTP pe portul 80.
- Mesajele de validare native din capturi/observații sunt în engleză (limba browserului de test), nu ale site-ului.
- Linkurile externe (Facebook, vitim.ro) nu au fost verificate.
- Clasificarea imaginilor (autentic vs stock) este vizuală, fără căutare inversă.
- Numărul total raportat de WordPress pentru media este 189; REST public listează 186 (3 probabil private/nepublicate) – DE VERIFICAT MANUAL.
