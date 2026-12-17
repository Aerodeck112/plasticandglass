# LEGACY_SITE_AUDIT – https://plasticandglass.ro

Audit read-only efectuat la 2026-12-17 (crawl politicos, fără autentificare, fără trimitere de formulare, `/glass/` necrawl-at conform robots.txt). Sursele brute sunt în `raw/` (`raw/html`, `raw/api`, `raw/css`, `raw/sitemaps`, `raw/crawl_index.json`).

## 1. Tehnologie

| Componentă | Detaliu | Sursă |
|---|---|---|
| CMS | WordPress 7.2 | `<meta name="generator">`, feed |
| Constructor pagini | Elementor 4.2.3 (gratuit) | meta generator |
| Temă | Royal Elementor Kit 1.0 (șablon demo „carwash-v1”) | `wp-content/themes/royal-elementor-kit` |
| Addon-uri | Royal Elementor Addons 1.7.1065 (slider, meniu, logo, form builder, media grid, before/after, promo box, mailchimp), Header Footer Elementor 2.9.4 | căi de resurse |
| SEO | Yoast SEO (gratuit) – sitemap, canonical, OG, JSON-LD | `sitemap_index.xml`, comentarii HTML |
| Formulare ofertă | **Cod personalizat** (shortcode-uri `pag_deviz` / `pag_daune`, prefixe CSS `pdv-` / `pda2-`), POST către `/glass/admin-post.php` | cod sursă pagini |
| CRM intern | Cod personalizat „pgcrm” (kanban lead-uri, PWA) pe `/crm/` | JS inline |
| OCR | Tesseract.js 5 din CDN jsdelivr (în browser) | `<script id="pdv-tesseract-js">` |
| Cookie | CookieYes (cookie-law-info 3.5.5) | resurse, REST `cky/v1` |
| Analiză | Google Site Kit 1.186.0 (gtag `GT-KDDGBWPG`), Facebook Pixel `2019223385640226` | cod sursă |
| Performanță | LiteSpeed Cache, Rocket Lazy Load | REST `litespeed/v1`, resurse |
| Altele | Simple Floating Menu 1.3.3 (buton Facebook), Code Snippets, All-in-One WP Migration, plugin de ascundere login (wp-admin mutat la `/glass/`, login la `/plasticglassvitim/`) | REST namespaces, linkuri |
| Gazdă canonică | `https://plasticandglass.ro` (fără www; www → 301) | crawl |
| Limbă | `ro-RO` | `<html lang>` |
| Realizator | „Powered by VITIM” (vitim.ro) | footer |

## 2. Structură

- **14 pagini** WordPress publicate (toate în `page-sitemap.xml`), **0 articole**, 0 comentarii, 1 categorie goală („Uncategorized”), 0 etichete, 2 utilizatori expuși public (`plastic`, `zoli`).
- Sitemap: `sitemap_index.xml` → `page-sitemap.xml` (14 URL-uri) + `wpr_templates-sitemap.xml` (2 șabloane header/footer care nu ar trebui indexate).
- REST public: `pages`, `media`, `users`, `categories`, `search` răspund 200; `menus`, `menu-items`, `settings`, `templates`, `elementor_library` cer autentificare (401).
- Nu există: blog, FAQ, pagini legale (confidențialitate, cookies, termeni), pagină de programări, testimoniale, prețuri, portofoliu structurat.

### Arbore meniu (header, identic pe desktop și mobil)

```text
Acasă                      /
Servicii                   /parbrize-vopsitorie-tinichigerie/
├─ Constatare Auto         /constatare/
├─ Vopsitorie Auto         /vopsitorie-auto/
├─ Tinichigerie            /tinichigerie/
├─ Parbrize                /parbrize-targu-mures-montaj-si-reparatii-auto-plastic-and-glass/
├─ Bare de protecție       /bare-de-protectie/
└─ Dosare de daună         /dosare-de-dauna/
Despre Noi                 /despre-noi/
└─ Galerie                 /galerie/
Contact                    /contact/
├─ Solicitare serviciu PAG /solicitare-serviciu-pag/
└─ Solicitare dauna auto   /solicitare-deviz-dauna-auto-asigurare/
```

Footer: doar `© 2024 Plastic and Glass România S.R.L   |  Powered by VITIM` – fără meniu, fără date de contact, fără linkuri legale. `/crm/` nu este în meniu, dar este în sitemap.

## 3. Pagini – rezumat

| Cale veche | Titlu WP | Scop | Cuvinte | Formulare | Cale nouă |
|---|---|---|---|---|---|
| `/` | Acasă | Pagina principală: slider 4 slide-uri, prezentare, ambele formulare de solicitare încorporate, servicii, before/after, locație, CTA telefon | 1155 | solicitare-serviciu + solicitare-dauna | `/` |
| `/despre-noi/` | Despre Noi | Prezentarea firmei + 4 casete „Ce înseamnă calitate pentru noi?” | 233 | — | `/despre-noi` |
| `/parbrize-vopsitorie-tinichigerie/` | Servicii | Pagina „Servicii” – listă de 6 servicii cu descrieri scurte (icon-box) | 286 | — | `/servicii` |
| `/constatare/` | Constatare Auto | Serviciu: constatare auto (10 pași ai procesului) + formular scurt de contact | 398 | contact-scurt | `/servicii/constatare-auto` |
| `/vopsitorie-auto/` | Vopsitorie Auto | Serviciu: vopsitorie auto (7 puncte) + formular scurt | 183 | contact-scurt | `/servicii/vopsitorie-auto` |
| `/tinichigerie/` | Tinichigerie | Serviciu: tinichigerie (pașii reparației) + formular scurt | 395 | contact-scurt | `/servicii/tinichigerie-auto` |
| `/parbrize-targu-mures-montaj-si-reparatii-auto-plastic-and-glass/` | Parbrize | Serviciu: parbrize – reparare și înlocuire + formular scurt | 409 | contact-scurt | `/servicii/inlocuire-parbrize` |
| `/bare-de-protectie/` | Bare de protecție | Serviciu: reparații bare de protecție + formular scurt | 330 | contact-scurt | `/servicii/reparatii-bare-protectie` |
| `/dosare-de-dauna/` | Dosare de daună | Serviciu/informativ: pașii unui dosar de daună la asigurator + formular scurt | 355 | contact-scurt | `/dosare-de-dauna` |
| `/galerie/` | Galerie | Galerie foto (grilă media paginată „load more”, 20 imagini pe 3 pagini) | 10 | — | `/galerie-foto` |
| `/contact/` | Contact | Contact: adresă, e-mail, hartă Google, formular contact, newsletter Mailchimp (neconfigurat) | 80 | contact + newsletter | `/contact` |
| `/solicitare-serviciu-pag/` | Solicitare serviciu PAG | Formular „Solicitare deviz – Service Auto” (1 pas, upload talon + OCR) | 218 | solicitare-serviciu | `/cerere-oferta` |
| `/solicitare-deviz-dauna-auto-asigurare/` | Solicitare deviz dauna auto asigurare | Formular „Daune auto – solicită programare” (wizard 3 pași) | 302 | solicitare-dauna | `/reparatii-prin-asigurare` |
| `/crm/` | CRM | Pagină de intrare în CRM-ul intern (cere autentificare) – nu este conținut public | 17 | — | `— (nu se migrează)` |

### Slider home (4 slide-uri)

| # | Imagine | Etichetă (H2) | Titlu mare (H3) | CTA 1 | CTA 2 |
|---|---|---|---|---|---|
| 1 | `assets/uploads/2024/04/Untitled-design-63.png` | Parbrize Auto | Reparăm, refacem, reluăm drumul în siguranță! | Parbrize Auto → `/parbrize/` | Contactează-ne Acum! → `/contact/` |
| 2 | `assets/uploads/2024/04/Untitled-design-62.png` | Tinichigerie auto | Formă perfectă, funcționalitate garantată! | Tinichigerie Auto → `/tinichigerie/` | Contactează-ne Acum! → `/contact/` |
| 3 | `assets/uploads/2024/04/Untitled-design-61.png` | Vopsitorie | Transformăm mașinile în opere de artă pe roți | Vopsitorie Auto → `/vopsitorie-auto/` | Contactează-ne Acum! → `/contact/` |
| 4 | `assets/uploads/2024/04/Untitled-design-64.png` | Bare de protecție | Soliditate restaurată, siguranță întărită | Bare de protecție → `/bare-de-protectie/` | Contactează-ne Acum! → `/contact/` |

Setări: 1 slide vizibil, buclă infinită, **fără autoplay**, săgeți + buline, tranziție 500 ms, înălțime 100% din viewport, overlay întunecat. Imaginile sunt fotografii cu aspect stock + logo suprapus (licență de confirmat).

## 4. Stare SEO

### 4.1 Per URL

| Cale | `<title>` (lungime) | Meta description (lungime) | Canonical | Robots | H1 | OG image | JSON-LD | Cuvinte | Linkuri interne IN (conținut / total) | OUT (conținut) |
|---|---|---|---|---|---|---|---|---|---|---|
| `/` | Acasă - Plastic and Glass (25) | Parbrize, tinichigerie, vopsitorie la Plastic and Glass. Reparăm cu pr… (142) | self | index | Acasă | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 1155 | 1 / 13 | 9 |
| `/despre-noi/` | Despre Plastic and Glass Targu Mures - echipa auto cu experienta (64) | Despre Plastic and Glass Targu Mures - echipa specialisti cu experient… (138) | self | index | **lipsește** | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 233 | 1 / 13 | 0 |
| `/parbrize-vopsitorie-tinichigerie/` | Parbrize vopsitorie tinichigerie Targu Mures (44) | Parbrize auto, vopsitorie si tinichigerie in Targu Mures la Plastic Gl… (137) | self | index | **lipsește** | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 286 | 0 / 13 | 3 |
| `/constatare/` | Constatare Auto - Plastic and Glass (35) | Constatare Auto-Evaluare tehnică auto-Expertiză tehnică auto-Inspectar… (132) | self | index | Constatare Auto | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 398 | 0 / 13 | 0 |
| `/vopsitorie-auto/` | Vopsitorie auto Targu Mures - finisaj profesional \| Plastic Glass (65) | Vopsitorie auto profesionala in Targu Mures. Plastic Glass ofera vopsi… (136) | self | index | Vopsitorie Auto | — | WebPage, BreadcrumbList, WebSite, Organization | 183 | 2 / 13 | 0 |
| `/tinichigerie/` | Tinichigerie auto Targu Mures - reparatii caroserie \| Plastic Glass (67) | Tinichigerie auto Targu Mures la Plastic Glass. Reparatii caroserie, i… (136) | self | index | Tinichigerie | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 395 | 1 / 13 | 0 |
| `/parbrize-targu-mures-montaj-si-reparatii-auto-plastic-and-glass/` | Parbrize - Plastic and Glass (28) | Parbrize auto Targu Mures: montaj rapid, reparatii profesionale. Plast… (139) | self | index | Parbrize · Reparat, înlocuit parbrize auto în Târgu Mureș | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 409 | 1 / 13 | 3 |
| `/bare-de-protectie/` | Bare de protectie Targu Mures - protectii auto \| Plastic Glass (62) | Bare protectie auto si grilaje in Targu Mures. Plastic Glass ofera pro… (137) | self | index | Bare de protecție | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 330 | 1 / 13 | 0 |
| `/dosare-de-dauna/` | Dosare de dauna RCA Targu Mures \| Plastic Glass (47) | Dosare de dauna-Fișe de daună-Cereri de despăgubire-Documentație de da… (112) | self | index | Dosare de daună | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 355 | 0 / 13 | 0 |
| `/galerie/` | Galerie - Plastic and Glass (27) | Gallery-Album de imagini de daună auto-Galerie foto de accidente auto-… (137) | self | index | **lipsește** | da | WebPage, ImageObject, BreadcrumbList, WebSite, Organization | 10 | 0 / 13 | 1 |
| `/galerie/page/2/` | Galerie - Plastic and Glass (27) | Gallery-Album de imagini de daună auto-Galerie foto de accidente auto-… (137) | /galerie/ | index | **lipsește** | da | WebPage, ImageObject, WebSite, Organization | 10 | 1 / 1 | 0 |
| `/galerie/page/3/` | Galerie - Plastic and Glass (27) | Gallery-Album de imagini de daună auto-Galerie foto de accidente auto-… (137) | /galerie/ | index | **lipsește** | da | WebPage, ImageObject, WebSite, Organization | 10 | 0 / 0 | 0 |
| `/galerie/page/4/` | Galerie - Plastic and Glass (27) | Gallery-Album de imagini de daună auto-Galerie foto de accidente auto-… (137) | /galerie/ | index | **lipsește** | da | WebPage, ImageObject, WebSite, Organization | 7 | 0 / 0 | 0 |
| `/contact/` | Contact - Plastic and Glass (27) | Contact-Contact vopsitoria auto-Contact pentru service-ul de parbrize … (120) | self | index | **lipsește** | — | WebPage, BreadcrumbList, WebSite, Organization | 80 | 2 / 13 | 0 |
| `/solicitare-serviciu-pag/` | Solicitare serviciu PAG - Plastic and Glass (43) | **lipsește** (0) | self | index | Solicitare serviciu PAG | — | WebPage, BreadcrumbList, WebSite, Organization | 218 | 0 / 13 | 0 |
| `/solicitare-deviz-dauna-auto-asigurare/` | Solicitare deviz dauna auto asigurare - Plastic and Glass (57) | **lipsește** (0) | self | index | Solicitare deviz dauna auto asigurare | — | WebPage, BreadcrumbList, WebSite, Organization | 302 | 0 / 13 | 0 |
| `/crm/` | CRM - Plastic and Glass (23) | **lipsește** (0) | self | index | CRM | — | WebPage, BreadcrumbList, WebSite, Organization | 17 | 0 / 0 | 1 |
| `/author/plastic/` | plastic, autor la Plastic and Glass (35) | **lipsește** (0) | — | **noindex** | **lipsește** | — | WebSite, Organization | 28 | 0 / 0 | 0 |
| `/author/zoli/` | Zoli, autor la Plastic and Glass (32) | **lipsește** (0) | — | **noindex** | **lipsește** | — | WebSite, Organization | 28 | 0 / 0 | 0 |
| `/category/uncategorized/` | Arhive Uncategorized - Plastic and Glass (40) | **lipsește** (0) | self | index | **lipsește** | — | CollectionPage, BreadcrumbList, WebSite, Organization | 28 | 0 / 0 | 0 |
| `/?s=parbriz` | Ai căutat după parbriz - Plastic and Glass (42) | **lipsește** (0) | — | **noindex** | **lipsește** | — | CollectionPage, SearchResultsPage, BreadcrumbList, WebSite, Organization | 2218 | 0 / 0 | 0 |
| `/pagina-inexistenta-test-404/` | Nu am găsit pagina - Plastic and Glass (38) | **lipsește** (0) | — | **noindex** | **lipsește** | — | WebSite, Organization | 55 | 0 / 0 | 0 |

Note: „total” include meniul din header (prezent pe toate paginile). OG: toate paginile au `og:locale=ro_RO`, `og:type` (website/article), `og:title`, `og:url`, `og:site_name="Plastic and Glass"`; `og:description` doar unde există meta description. Twitter card: `summary_large_image`. JSON-LD este graful standard Yoast (WebPage, BreadcrumbList, WebSite + SearchAction, Organization cu logo și `sameAs` Facebook) – **nu există `LocalBusiness`/`AutoRepair`**, adresă, telefon sau program în date structurate.

### 4.2 Indexare

| Stare | URL-uri |
|---|---|
| **index, follow** (în sitemap) | cele 14 pagini, inclusiv `/crm/` și cele două pagini-formular |
| index, follow (în afara sitemap-ului) | `/category/uncategorized/` (goală), `/galerie/page/N/` (canonical → `/galerie/`) |
| **noindex, follow** | `/author/plastic/`, `/author/zoli/`, rezultate căutare `/?s=`, 404 |
| în sitemap, dar redirecționează | `/?wpr_templates=user-header-carwash-v1-header`, `/?wpr_templates=user-footer-carwash-v1-footer` (→ `/`) |
| blocat robots.txt | `/glass/` (cu excepția `/glass/admin-ajax.php`) |

### 4.3 Conținut subțire / duplicat

| Problemă | Unde |
|---|---|
| Pagini subțiri (<100 cuvinte de conținut real) | `/galerie/` (10), `/crm/` (17), `/contact/` (80) |
| Pagini-formular fără text propriu și **fără meta description** | `/solicitare-serviciu-pag/`, `/solicitare-deviz-dauna-auto-asigurare/`, `/crm/` |
| Conținut duplicat intern | Ambele formulare sunt duplicate integral pe home; paragraful „Suntem aici pentru a face procesul de reparație…” apare de 3 ori pe home (o dată lipit de el însuși); același paragraf „Ne străduim să fim transparenți…” pe `/contact/` și `/despre-noi/` |
| Text generic (fără nimic specific firmei) | `/dosare-de-dauna/`, `/constatare/`, `/tinichigerie/`, `/bare-de-protectie/` descriu procese la modul general („service-ul auto poate…”) |
| H1 lipsă | `/despre-noi/`, `/parbrize-vopsitorie-tinichigerie/`, `/galerie/`, `/contact/` (șablon „canvas”) |
| H1 nepotrivit | Home are H1 „Acasă” (titlul paginii afișat de temă); pagina Parbrize are 2 H1 |
| Ierarhie titluri | H2 folosit pentru etichete decorative; pe `/constatare/` H2-uri de tip listă de cuvinte-cheie („cerere de despăgubire. decontare directă. constatare”); pe `/despre-noi/` un paragraf întreg este H3 |
| Titluri slabe | „Acasă - Plastic and Glass”, „Galerie - Plastic and Glass”, „Contact - …”, „CRM - …”; brand inconsecvent („Plastic Glass” vs „Plastic and Glass”) |
| Meta descrieri tip listă de sinonime | `/constatare/`, `/dosare-de-dauna/`, `/galerie/`, `/contact/` |
| Text alt | ~toate imaginile au același alt de ~600 caractere umplut cu cuvinte-cheie; iconițele de servicii au alt gol |
| Diacritice | Titlurile/meta SEO sunt fără diacritice („Targu Mures”), conținutul cu diacritice |
| Greșeli de scriere vizibile | „Complectează formularul si…”, „Înscriete la Newsletter”, „Vezi mail mult”, „Inspeție”, „Company Memories”, „No Images Found!”, `**Asistență clienți:**` (markdown brut afișat) |

### 4.4 Linkuri și imagini rupte

| Tip | Țintă | Stare | Legat din |
|---|---|---|---|
| link intern | `/tinichigerie-auto-mures/` | 404 | `/` (secțiunea „Asistență clienți”, 2 linkuri) |
| link intern | `/vopsitorie-auto-mures/` | 404 | `/` (2 linkuri) |
| link intern | `/constatare-auto/` | 404 | `/parbrize-vopsitorie-tinichigerie/` (2 linkuri) |
| link intern prin redirect | `/parbrize/` | 301 → pagina Parbrize | `/` (slider, iconiță), `/parbrize-vopsitorie-tinichigerie/` |
| imagine de fundal | `wp-content/uploads/2022/05/pic-24.jpg` | 404 | `/despre-noi/` (2 casete) |
| imagine de fundal | `wp-content/uploads/2022/05/pic-5.jpg` | 404 | `/despre-noi/` (2 casete) |
| resursă | `/favicon.ico` | 404 | (implicit browser) |
| paginare | `/galerie/page/4/` și orice `/galerie/page/N/` | 200 cu „No Images Found!” | butonul „load more” din galerie |
| serviciu fără pagină | iconița „Mecanică” de pe home | fără link | `/` |

Linkuri externe: `https://www.facebook.com/plasticandglass.ro` (buton flotant, `/vopsitorie-auto/`), `https://vitim.ro/` (footer). Nu au fost verificate (în afara domeniului autorizat).

## 5. Probleme găsite (prioritizate)

| # | Severitate | Problemă | Detaliu |
|---|---|---|---|
| 1 | **Critică (GDPR/securitate)** | Fișierele încărcate de clienți sunt publice | Pozele și taloanele trimise prin formulare ajung în biblioteca media WordPress, sunt enumerabile fără autentificare prin `/wp-json/wp/v2/media` (113 intrări needitoriale) și accesibile prin URL direct. De remediat pe site-ul vechi imediat, independent de migrare. |
| 2 | **Ridicată** | Formularul „Solicitare deviz” nu are nicio validare în browser | `novalidate` + niciun handler de submit: se poate trimite gol; toată validarea depinde de server. |
| 3 | **Ridicată** | Niciun anti-spam pe formulare | Doar nonce WordPress; fără captcha/honeypot/limitare. |
| 4 | **Ridicată** | Lipsesc paginile legale și datele de identificare | Fără politică de confidențialitate/cookies/termeni, fără CUI / nr. Reg. Com., fără program; consimțământul din formulare nu trimite la nicio politică. Pixel Facebook + gtag încărcate (de verificat dacă respectă consimțământul). |
| 5 | Ridicată | `/crm/` este indexabil și în sitemap; URL-ul de login ascuns este legat public; `/wp-json/wp/v2/users` expune numele de utilizator | Suprafață de atac inutilă. |
| 6 | Medie | Afirmații neverificabile | „20+ Ani de Experiență”, „experienta din 2002”, „garanție extinsă”, insigne stock „100% Money Back Guarantee” / „100% Best Quality”, „funcționalitate garantată”. |
| 7 | Medie | Imagini cu aspect stock + logo suprapus, fără dovada licenței | slider, bannere, paginile de servicii (vezi `ASSETS_INVENTORY.md`). |
| 8 | Medie | 3 linkuri interne rupte, 2 imagini rupte, paginare infinită goală la galerie | vezi 4.4 |
| 9 | Medie | Telefonul apare o singură dată (home, jos, ca text, fără `tel:`) și lipsește de pe pagina Contact; e-mailul este o adresă yahoo.com | conversie slabă pe mobil |
| 10 | Medie | Newsletter Mailchimp neconfigurat (`data-list-id="def"`), mesaje în engleză („Submission successful”, „You have been successfully Subscribed!”) | formularul nu poate funcționa |
| 11 | Medie | Formularele scurte de pe paginile de servicii: niciun câmp obligatoriu, telefon ca `type=number`, toate se numesc intern „Bare de Protecție” | lead-uri goale / greu de atribuit |
| 12 | Medie | OCR-ul depinde de un CDN terț (jsdelivr) și folosește modelul „eng” | dacă CDN-ul e blocat, apare „OCR indisponibil momentan”; în mediul de audit CDN-ul a fost blocat, deci OCR-ul nu a putut fi observat funcționând |
| 13 | Scăzută | Resturi de șablon | culoarea mov #605BE5 a temei pe linkuri/butoane, „Company Memories”, imagini demo `pic-*`, sitemap pentru șabloane, categorie „Uncategorized” indexabilă |
| 14 | Scăzută | Greutate pagini | slide-uri PNG de 2–2,9 MB fiecare; bannere PNG 1–2,6 MB; 6 familii de fonturi încărcate |
| 15 | Scăzută | SEO local | fără schema `AutoRepair`/`LocalBusiness`, fără NAP consecvent, fără hartă cu Place ID |

