# PROJECT STATUS – Plastic and Glass Automotive Digital Ecosystem 2027

Legendă: `[x]` implementat și testat · `[~]` în lucru / parțial · `[ ]` neînceput · `[!]` blocat / necesită confirmare

Ultima actualizare: 2026-12-17

## Decizii tehnice

| Decizie | Alegere | Motiv |
|---|---|---|
| Framework | Laravel 13 (PHP 8.3) | MVC matur, compatibil shared hosting cPanel, fără procese permanente |
| Panou administrativ | Filament 5 (Livewire) | Doar PHP/Composer la runtime, RBAC, MFA, căutare globală, interfață în română |
| Bază de date | MySQL/MariaDB (producție), SQLite (dezvoltare/teste) | Disponibil pe orice cPanel |
| Frontend public | Blade + CSS propriu (design tokens) + JavaScript vanilla, compilat cu Vite | Fără framework JS greu → Core Web Vitals |
| Cozi / automatizări | `database` queue + un singur cron `schedule:run` | Fără workeri permanenți |
| PDF / imagini | dompdf / intervention-image (GD) | PHP pur, fără binare externe |
| Site vechi | WordPress + Yoast (doar sursă de audit; fără dependență după lansare) | – |

## Faza 1 – Audit, recuperarea conținutului, analiza formularelor
- [x] Verificarea mediului (PHP 8.3.6, Composer, Node 22, extensii PHP)
- [x] Acces de rețea la site-ul existent (mediu dedicat `plasticandglass`)
- [~] Crawl pagini, sitemap, REST public, capturi de ecran
- [~] Salvarea locală a resurselor (`migration/legacy-site/assets`)
- [~] Analiza celor două formulare interactive
- [~] Documentele de audit (7 fișiere)

## Faza 2 – Arhitectură, bază de date, design system
- [x] Schelet aplicație, puncte de extensie pe module, `CLAUDE.md`
- [~] Schemă BD, modele, enum-uri, RBAC, setări, audit log
- [ ] Design system (tokens, tipografie, componente)

## Faza 3 – Homepage, pagini publice, animații
- [ ] Layout, header, footer, navigație
- [ ] Hero slideshow cinematic (5 slide-uri cu CTA)
- [ ] Pagini servicii, despre, asigurare, flote, portofoliu, galerie, înainte/după, blog, FAQ, contact, juridice
- [ ] Animații interactive: parbriz, bară, before/after, diagnoză (+ variante statice)

## Faza 4 – Formulare interactive și integrarea CRM
- [ ] Reconstruirea celor două formulare existente (1:1 funcțional)
- [ ] Formular contact avansat, programări
- [ ] Upload fotografii (drag & drop, previzualizare, compresie), anti-spam, rate limiting
- [ ] Creare lead + număr unic + confirmare automată

## Faza 5 – CRM
- [ ] Dashboard · Lead-uri (tabel + Kanban) · Clienți · Autovehicule
- [ ] Oferte (TVA, discount, PDF, email, acceptare online, versiuni, → comandă de lucru)
- [ ] Programări (calendar zi/săptămână/lună) · Lucrări (fișe de intervenție)
- [ ] Dosare de daună (duplicate, documente obligatorii, export, pregătire OCR/AI)

## Faza 6 – Portal client și PWA
- [ ] Portal cu link temporar (token) · mesaje · upload · acceptare ofertă
- [ ] PWA pentru CRM (manifest, service worker fără cache de date sensibile)

## Faza 7 – Prospectare B2B, email marketing, automatizări
- [ ] Motor prospectare + scoring 0–100 explicat + cron 48h + raport
- [ ] Email marketing (liste, segmente, campanii, aprobare, dezabonare, suprimări, SPF/DKIM/DMARC)

## Faza 8 – Asistenți AI
- [ ] Bază de cunoștințe · asistent public · asistent CRM · limite de cost · protecție prompt injection

## Faza 9 – SEO, GEO, analytics, performanță
- [ ] Metadate, canonical, sitemap dinamic, robots, JSON-LD, breadcrumbs, llms.txt, redirecturi 301
- [ ] CMP + Consent Mode v2, evenimente GA4/GTM, atribuire UTM
- [ ] Optimizare performanță + rapoarte Lighthouse

## Faza 10 – Securitate, instalator, actualizări, backup
- [ ] Headere de securitate, CSP, rate limiting, 2FA, sesiuni
- [ ] Instalator `/install` · Actualizări ZIP cu rollback · Backup/restaurare testate
- [ ] GDPR (export, anonimizare, retenție, cereri)

## Faza 11 – Testare, documentație, lansare
- [ ] Teste unitare / integrare / E2E (Playwright) / accesibilitate / Lighthouse
- [ ] Documentația completă (19 fișiere)
- [ ] Pachet `plasticandglass-v1.0.0.zip`

## Elemente care necesită confirmarea companiei
_Se completează pe măsură ce auditul identifică informații lipsă._
