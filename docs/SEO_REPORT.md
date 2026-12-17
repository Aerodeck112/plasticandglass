# Raport SEO – plasticandglass.ro (lansare)

Stare la 17.12.2026. Document de lucru pentru proprietar și pentru cine administrează site-ul. Nu promitem poziții în Google:
descriem ce a fost construit, ce a fost verificat automat și ce rămâne de făcut după lansare.

## 1. Ce face platforma din punct de vedere tehnic

| Element | Implementare | Verificat prin |
|---|---|---|
| `<title>` | `meta_title` al paginii → setarea `seo.default_meta_title` (acasă) → titluri statice (`lang/ro/seo.php`) → titlul paginii + sufixul `seo.title_suffix` (doar dacă încape în 60 de caractere) | `HeadAndStructuredDataTest`, `PublicSiteCrawlTest` |
| Meta description | `meta_description` → rezumat → descrierea implicită | idem |
| Canonical | absolut, din `APP_URL`, litere mici, fără slash final, fără parametri de urmărire (`utm_*`, `gclid`, `fbclid` …); `?page=N` păstrat de la pagina 2 | idem |
| Robots | `index,follow,max-image-preview:large`; `noindex` pe zonele private, pe variantele cu filtre și pe tot site-ul când `seo.discourage_indexing` este activ (staging) | idem |
| Open Graph / Twitter | titlu, descriere, imagine (imaginea paginii → `seo.default_og_image_media_id` → sigla) | idem |
| hreflang | `ro` + `x-default` (structura permite adăugarea altor limbi în `SeoService::LOCALES`) | idem |
| Verificări | `seo.google_site_verification`, `seo.bing_site_verification`, `seo.facebook_domain_verification` | – |
| Date structurate (JSON-LD) | `AutoRepair` + `Organization` + `WebSite` (acasă, contact); `Service`, `BreadcrumbList`, `FAQPage` (doar întrebări vizibile în pagină), `Article`, `ImageObject`, `ContactPoint`. Fiecare proprietate apare numai dacă setarea corespunzătoare este completată. `aggregateRating` apare doar cu recenzii verificate ȘI cu `seo.aggregate_rating_enabled` activat. | `JsonLdTest`, `HeadAndStructuredDataTest` |
| Sitemap | `/sitemap.xml` (index) + `/sitemap-pages.xml`, `-services`, `-posts`, `-portfolio`; `lastmod`, imagini; în cache, golit la orice salvare de conținut; secțiunile goale nu apar | `SitemapRobotsLlmsTest` |
| robots.txt | dinamic: blochează `/admin`, `/install`, `/portal`, `/oferta`, `/api/`, `/pg/`, `/livewire/`, `/dezabonare`; indică sitemap-ul; `Disallow: /` pe staging | idem |
| llms.txt | `/llms.txt` – rezumat pentru asistenți AI, generat din setări și din conținutul publicat. **Experimental**: nu este un standard și niciun motor nu garantează că îl citește. Se oprește din `seo.llms_txt_enabled`. | idem |
| Redirecționări | 301 din harta site-ului vechi (tabelul `redirects`, editabil din admin), tipare WordPress în cod, 410 pentru URL-urile retrase (`/crm/`, `/feed/`, `/wp-*` …), contor de accesări, protecție la bucle și la redirecționări către alte domenii | `RedirectsTest` |
| Linkuri interne | `App\Services\Seo\InternalLinks` (servicii și articole înrudite) – disponibil pentru șabloane | – |

### De făcut pe server (nu ține de aplicație)

1. **`public/robots.txt` trebuie șters din pachet.** Fișierul static implicit („Disallow:” gol) este servit de Apache înaintea rutei dinamice.
2. **Un singur domeniu canonic.** În `.htaccess`/cPanel: `http://` → `https://` și `www` ↔ fără `www` (alegeți varianta din `APP_URL`), cu 301, într-un singur salt. Aplicația generează toate URL-urile canonice din `APP_URL`.
3. **Slash final.** `.htaccess`-ul Laravel redirecționează deja `/pagina/` → `/pagina`; redirecționările vechi sunt potrivite după normalizare, deci nu apar lanțuri.
4. După lansare: adăugați proprietatea în Google Search Console (metoda meta tag → `seo.google_site_verification`), trimiteți `/sitemap.xml`, urmăriți raportul „Pagini” două–trei săptămâni.

## 2. Audit automat al paginilor

Testul `tests/Feature/Content/PublicSiteCrawlTest.php` parcurge site-ul populat cu conținutul de lansare (pornește din sitemap și
urmează toate linkurile interne) și verifică pe fiecare pagină: răspuns 200, un singur H1, titlu de 30–60 de caractere și unic,
descriere de 70–160 de caractere și unică, canonical către sine, JSON-LD valid, întrebările din `FAQPage` vizibile în pagină,
`alt` pe imagini, niciun link intern rupt. La 17.12.2026 testul trece.

Observație pentru altă echipă: pagina `/gdpr/cerere` nu are element `<h1>`.

## 3. Cuvinte-cheie și intenție

Ahrefs nu a fost disponibil în mediul de lucru. **Toate volumele sunt: necunoscut – de validat în Search Console/Ahrefs.**
Harta de mai jos se bazează pe structura site-ului vechi, pe serviciile confirmate și pe felul în care caută de obicei șoferii.

| Pagină | Interogare principală | Interogări secundare | Intenție |
|---|---|---|---|
| `/` | service auto Târgu Mureș | atelier auto Târgu Mureș, service caroserie Mureș | locală / navigațională |
| `/servicii/tinichigerie-auto` | tinichigerie auto Târgu Mureș | tinichigiu auto Mureș, îndreptare caroserie | locală / tranzacțională |
| `/servicii/vopsitorie-auto` | vopsitorie auto Târgu Mureș | vopsit bară, vopsit element caroserie | locală / tranzacțională |
| `/servicii/reparatii-caroserie` | reparații caroserie Târgu Mureș | reparație mașină lovită | tranzacțională |
| `/servicii/reparatii-bare-protectie` | reparații bare auto Târgu Mureș | bară fisurată reparație, sudură bară plastic | tranzacțională |
| `/servicii/reparatii-componente-plastic` | reparații plastic auto | sudură plastic auto, reparație carcasă oglindă | tranzacțională |
| `/servicii/reparatii-parbrize` | reparații parbrize Târgu Mureș | reparație ciobitură parbriz | tranzacțională |
| `/servicii/inlocuire-parbrize` | înlocuire parbriz Târgu Mureș | montaj parbriz la domiciliu Mureș, parbrize Târgu Mureș | tranzacțională |
| `/servicii/mecanica-auto` | mecanică auto Târgu Mureș | service mecanică Mureș | locală |
| `/servicii/diagnosticare-auto` | diagnoză auto Târgu Mureș | testare auto, martor motor aprins | tranzacțională |
| `/servicii/constatare-auto` | constatare daune auto Târgu Mureș | constatare auto Mureș | tranzacțională |
| `/reparatii-prin-asigurare` | reparații auto prin asigurare Târgu Mureș | service RCA Târgu Mureș, service CASCO Mureș | comercială |
| `/dosare-de-dauna` | dosar de daună auto | documente dosar daună, pași dosar daună | informațională |
| `/solutii-pentru-companii`, `/flote-auto` | service flote auto Mureș | întreținere flotă auto, reparații autoutilitare | comercială B2B |
| `/intrebari-frecvente` | (suport pentru interogări-întrebare) | – | informațională |
| Blog (10 articole) | vezi `docs/internal/CONTENT_STRATEGY.md` | – | informațională |

Fiecare interogare principală are o singură pagină-țintă (fără canibalizare). `reparatii-parbrize` și `inlocuire-parbrize` sunt
separate intenționat: intenții diferite, legate între ele în text.

## 4. SEO local

De făcut de către proprietar (nu se poate automatiza și nu inventăm date):

1. **Profilul companiei pe Google**: revendicare/verificare, categoria principală „Atelier de reparații auto”, categorii secundare pentru caroserie și parbrize, serviciile listate ca pe site, fotografii reale din atelier.
2. **NAP identic peste tot** (nume, adresă, telefon): PLASTIC AND GLASS ROMANIA SRL / Plastic and Glass, Strada Livezeni 2, Târgu Mureș, +40 724 222 024 – exact ca în subsolul site-ului și în datele structurate.
3. **De completat în Setări → Companie** (apar automat în pagină și în `AutoRepair`): programul, codul poștal, coordonatele, linkul Google Maps, linkul către recenzii.
4. **Recenzii**: cereți-le clienților reali, după lucrare; nu oferiți recompense. Pe site apar doar mărturii marcate „verificat”, cu sursă.
5. Înscrieri în cataloage locale de firme, cu aceleași date NAP.
6. Pagina de Facebook existentă: actualizați linkul către site și datele de contact.

## 5. Vizibilitate în răspunsurile generate de AI (GEO / AEO)

- Fiecare pagină de serviciu și fiecare articol începe cu răspunsul direct, apoi detaliază; secțiuni „Întrebări frecvente” cu întrebări formulate ca în căutări.
- Datele firmei sunt consecvente în pagină, în JSON-LD și în `/llms.txt`.
- Afirmațiile sunt verificabile și condiționate acolo unde depind de terți (asigurători). Nu există superlative sau promisiuni.
- Nu există nicio garanție că un asistent AI va cita site-ul; se poate urmări doar manual (interogări de test periodice) și prin traficul de recomandare.

## 6. Limite și riscuri

- Volumele de căutare și dificultatea nu au fost măsurate.
- Site-ul vechi avea puține pagini indexate; redirecționările păstrează ce exista, dar creșterea depinde de conținut nou, recenzii și profilul Google.
- Articolele de blog sunt ciorne (generate cu AI) – au efect SEO numai după ce sunt verificate și publicate de un om.
- Paginile legale au fost redactate fără avocat (vezi `docs/internal/CONTENT_STRATEGY.md`).
