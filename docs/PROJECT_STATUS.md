# PROJECT STATUS – Plastic and Glass Automotive Digital Ecosystem

Legendă: `[x]` implementat și verificat prin teste · `[~]` parțial sau neverificat complet · `[ ]` nefăcut · `[!]` necesită confirmarea sau acțiunea companiei

Ultima actualizare: 2026-12-18 · versiune `1.0.0`

Documente conexe: [limitări cunoscute](KNOWN_LIMITATIONS.md) · [raport de testare](TEST_REPORT.md).

## Rezumat

Toate cele nouă module sunt construite și integrate. Ultima rulare completă a testelor, după integrare: 1208 teste,
0 eșecuri. După aceea au mai fost aplicate câteva corecturi; rularea finală se face înainte de împachetare.

Ce lipsește până la lansare:

1. reconstruirea pachetului final `plasticandglass-v1.0.0.zip` și o reinstalare de test a acestuia;
2. verificarea pe găzduirea cPanel reală (Apache / LiteSpeed nu au existat în mediul de dezvoltare);
3. datele companiei care lipsesc și deciziile din secțiunea „Întrebări deschise”.

## Decizii tehnice

| Decizie | Alegere | Motiv |
|---|---|---|
| Framework | Laravel 13 (PHP 8.3) | MVC matur, compatibil cu găzduirea partajată cPanel, fără procese permanente |
| Panou administrativ | Filament 5 (Livewire) | Doar PHP la rulare, RBAC, autentificare în doi pași, căutare globală, interfață în română |
| Bază de date | MySQL/MariaDB (producție), SQLite (dezvoltare, teste) | Disponibil pe orice cPanel |
| Site public | Blade + CSS propriu (design tokens) + JavaScript simplu, compilat cu Vite | Fără framework JS greu |
| Cozi și automatizări | coadă `database` + o singură sarcină cron `schedule:run` | Fără workeri permanenți |
| PDF și imagini | dompdf, intervention/image (GD) | PHP pur, fără programe externe |
| Backup și actualizări | export SQL în PHP, criptare libsodium, pachete semnate Ed25519 | Fără `mysqldump`, fără `exec` |
| Site vechi | WordPress, folosit doar ca sursă de audit | Fără dependență după lansare |

## Faza 1 – Audit, recuperarea conținutului, analiza formularelor
- [x] Verificarea mediului și accesul la site-ul existent
- [x] Parcurgerea paginilor, sitemap, REST public, capturi de ecran
- [x] Salvarea locală a resurselor (74 de imagini în `migration/legacy-site/assets`)
- [x] Analiza celor două formulare interactive
- [x] Cele 7 documente de audit din `migration/legacy-site/`
- [~] Limitele auditului: fără autentificare, fără zona `/glass/`, niciun formular trimis pe site-ul vechi
- [!] 113 fișiere ale clienților sunt publice pe site-ul vechi (vezi „Întrebări deschise”)

## Faza 2 – Arhitectură, bază de date, design system
- [x] Schelet aplicație, puncte de extensie pe module, `CLAUDE.md`
- [x] Schemă BD, 66 de modele, enum-uri, RBAC (9 roluri, 156 de permisiuni), setări, jurnal de audit
- [x] Verificat și pe MariaDB 10.11 (migrări, seed, rollback)
- [x] Design system: tokens, tipografie (font găzduit local), componente, sprite de pictograme
- [~] Logo: vectorizat automat din imaginea de pe site-ul vechi; fișierul sursă original nu a fost disponibil

## Faza 3 – Homepage, pagini publice, animații
- [x] Layout, antet, subsol, navigație, meniu mobil
- [x] Slideshow hero cu 5 slide-uri și butoane de acțiune
- [x] Pagini: servicii, despre, asigurare, flote, portofoliu, galerie, înainte/după, blog, FAQ, contact, juridice
- [x] Animații interactive: parbriz, bară, înainte/după, diagnoză, cu variante statice
- [x] Bannere administrabile, pagini de eroare în română
- [x] Verificări în browser: 32/32 pagini, 10/10 interacțiuni cu tastatura, 0 abateri axe-core
- [~] Portofoliul și secțiunea „Lucrări recente” pornesc fără conținut real; se completează din administrare

## Faza 4 – Formulare interactive și integrarea CRM
- [x] Cele două formulare existente reconstruite, cu aceleași funcții
- [x] Formulare de contact, programare și ofertă rapidă
- [x] Încărcare fotografii (previzualizare, compresie), OCR local pentru talon, anti-spam, limitare de cereri
- [x] Creare solicitare cu număr unic și confirmare automată; o singură notificare pentru personal
- [x] Verificat în browser pe mobil și desktop, inclusiv fără JavaScript
- [~] Formularul de programare este acoperit de teste, dar nu a făcut parte din testele din browser (acestea au vizat cele două formulare reconstruite)
- [~] Imagini HEIC: refuzate

## Faza 5 – CRM
- [x] Panou de control, solicitări (tabel + Kanban), clienți, autovehicule
- [x] Oferte: TVA, reducere, PDF, e-mail, acceptare online, versiuni, transformare în lucrare
- [x] Programări (calendar zi / săptămână / lună), lucrări
- [x] Dosare de daună: duplicate, documente obligatorii, export
- [x] REST API v1 cu tokenuri
- [x] Fluxurile principale verificate în browser
- [~] Calendar fără mutare prin tragere; Kanban limitat la 40 de carduri pe coloană
- [~] OCR/AI pentru documentele dosarelor: doar arhitectură și comutator, cu validare umană obligatorie
- [!] Cota de TVA implicită lipsește

## Faza 6 – Portal client și PWA
- [x] Portal cu link temporar: vizualizare cerere, mesaje, încărcare fotografii, PDF ofertă, acceptare
- [x] Verificat cap-coadă în browser pe mobil
- [x] PWA pentru administrare (manifest, service worker fără date sensibile în cache)
- [ ] Notificări push

## Faza 7 – Prospectare B2B, e-mail marketing, automatizări
- [x] Motor de prospectare, scor 0–100 explicat, limite, rulări programate, doar ciorne
- [x] E-mail marketing: liste, contacte, șabloane, campanii cu aprobare, dezabonare, listă de excludere, verificare SPF/DKIM/DMARC
- [~] Niciun e-mail real trimis; prelucrarea respingerilor prin IMAP netestată
- [ ] Buton de trimitere individuală către un prospect

## Faza 8 – Asistenți AI
- [x] Bază de cunoștințe, asistent public, asistent CRM, preluare de către operator
- [x] Chei stocate criptat pe server, limite de cost, protecții la injectarea de instrucțiuni
- [x] Funcționare completă fără AI (implicit oprit)
- [~] Niciun apel real către un furnizor AI; relevanța modului fără AI este modestă

## Faza 9 – SEO, GEO, analytics, performanță
- [x] Metadate, canonical, sitemap dinamic, robots, JSON-LD, breadcrumbs, `llms.txt`, legături interne
- [x] Redirecturi 301 din harta de audit
- [x] Banner de consimțământ propriu, Consent Mode v2, niciun script terț înainte de acord, evenimente fără date personale
- [x] Lighthouse desktop 100 la toate categoriile; accesibilitate, bune practici și SEO 100 și pe mobil
- [x] Performanță mobil (laborator, server local, mediana a 3 rulări, 18.12): 98 pe prima pagină (LCP 1,79 s) și 100 pe pagina de serviciu (LCP 1,01 s); de remăsurat pe domeniul real
- [~] Volumele cuvintelor-cheie necunoscute (instrumentul de cercetare nu a fost accesibil)
- [ ] Măsurători pe domeniul real

## Faza 10 – Securitate, instalator, actualizări, backup
- [x] Antete de securitate, CSP cu nonce, limitare de cereri, 2FA, sesiuni, blocare la autentificare
- [x] Instalator `/install`, protejat cu token și blocat automat; verificat cu instalare reală pe MariaDB
- [x] Actualizări ZIP semnate, cu rollback automat; verificat cu actualizare reușită și cu una eșuată
- [x] Backup criptat și restaurare; verificat prin restaurare după stricare intenționată
- [x] GDPR: cereri, export, anonimizare, registru de consimțăminte, retenție
- [~] Apache / LiteSpeed și variantele de instalare B și C: neîncercate
- [~] Backup extern FTP / S3: neîncercat pe servere reale
- [ ] Backup pe SFTP
- [!] Ștergerea automată a datelor este oprită implicit; decizia aparține proprietarului

## Faza 11 – Testare, documentație, lansare
- [x] Teste automate: 1208, 0 eșecuri la ultima rulare completă
- [x] Teste în browser pentru site, formulare, administrare și portal
- [x] Documentația: toate cele 19 fișiere există
- [~] Pachetul `plasticandglass-v1.0.0.zip`: există o versiune anterioară corecturilor; urmează reconstruirea și reinstalarea de test
- [ ] Verificare pe găzduirea reală și lansare

## Starea pe module

| Modul | Stare | Observații |
|---|---|---|
| Core | complet | verificat și pe MariaDB |
| Site public și design system | complet | conținut real pentru portofoliu de adăugat din administrare |
| SEO și conținut | complet | măsurători și Search Console după lansare |
| Formulare | complet | HEIC refuzat |
| Portal client | complet | linkurile sunt reutilizabile până la expirare |
| CMS (administrare conținut) | complet | – |
| CRM | complet | fără mutare prin tragere în calendar |
| Creștere (B2B, e-mail) | complet | netestat cu trimiteri reale |
| AI | complet | netestat cu un furnizor real; oprit implicit |
| Sistem și GDPR | complet | retenția automată oprită implicit |
| Platformă (instalator, actualizări, backup, securitate, PWA) | complet | neîncercat pe Apache / LiteSpeed; fără push și SFTP |

## Întrebări deschise pentru proprietar

1. **Ștergerea automată a datelor**: se activează (`gdpr.retention_enabled`) conform perioadelor din politica de confidențialitate?
2. **Date lipsă**: cota de TVA, programul de lucru, codul poștal, numărul de WhatsApp, coordonatele geografice.
3. **Fișierele clienților de pe site-ul vechi**: restricționarea accesului public trebuie făcută pe site-ul vechi, de către proprietar sau agenție.
4. **Paginile legale**: verificare de către un avocat; verificarea linkurilor ANPC, SAL și a platformei europene.
5. **Linkurile de portal** rămân reutilizabile până la expirare, sau se dorește folosire unică?
6. **Fișierul sursă al logoului**, dacă există.
7. **Licența imaginilor** preluate de pe site-ul vechi și marcate „terț”.

## Pași următori

1. ~~Rularea finală a testelor și remăsurarea performanței pe mobil~~ – făcut (18.12).
2. `php artisan platform:package`, apoi reinstalarea de test a pachetului final.
3. Predarea pachetului și a cheii private de semnare a actualizărilor (fișier separat, în afara repository-ului).
4. Instalare pe cPanel după [ghid](INSTALLATION_CPANEL.md); verificarea paginii „Stare sistem”, a cron-ului și a regulilor `.htaccess`.
5. Completarea datelor companiei, configurarea SMTP și testul de e-mail.
6. După lansare: redirecturile 301 pe domeniul real, sitemap în Search Console, Lighthouse pe domeniul real.
