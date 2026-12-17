# FORMS_ANALYSIS – formularele site-ului plasticandglass.ro

Analiză la 2026-12-17. **Niciun formular nu a fost trimis.** Metodă: (1) HTML-ul paginilor (`raw/html/`), (2) CSS/JS-ul inline al formularelor (extras în `forms/src__*.js|css`, `forms/*.source.html`), (3) interacțiune în Chromium/Playwright la 1440 px și 390 px cu toate cererile non-GET blocate (`page.route` → abort; 0 cereri POST au fost emise – vezi `forms/_playwright_observations.json`). Capturi: `screenshots/forms/`.

Descrieri pentru reconstrucție (mașină): `forms/solicitare-serviciu.json`, `forms/solicitare-dauna.json`, `forms/contact.json`, `forms/contact-scurt-servicii.json`, `forms/newsletter.json`; observații despre CRM-ul în care ajung lead-urile: `forms/crm-observations.json`.

## 0. Inventar

| Cheie | Titlu | Unde apare | Tehnologie | Pași | Upload |
|---|---|---|---|---|---|
| `solicitare-serviciu` | Solicitare deviz – Service Auto | `/solicitare-serviciu-pag/` + încorporat pe `/` | **cod personalizat** (shortcode, `admin-post.php`) | 1 | talon (obligatoriu) + max 6 poze |
| `solicitare-dauna` | Daune auto – solicită programare | `/solicitare-deviz-dauna-auto-asigurare/` + încorporat pe `/` | **cod personalizat** (shortcode, `admin-post.php`) | 3 (wizard) | 3–8 poze (obligatoriu) |
| `contact` | formular contact | `/contact/` | Royal Elementor Addons – Form Builder (AJAX) | 1 | — |
| `contact-scurt-servicii` | „Contactează-ne acum pentru o consultanță profesională !” | 6 pagini de servicii | Royal Elementor Addons – Form Builder (AJAX) | 1 | — |
| `newsletter` | newsletter | `/contact/` | Royal Elementor Addons – Mailchimp (**neconfigurat**) | 1 | — |

### Tehnologia celor două formulare de solicitare

- **Nu sunt construite cu un plugin de formulare** (nu Contact Form 7, WPForms, Gravity, Fluent, Elementor Pro Forms). Sunt două shortcode-uri scrise la comandă (prefixe `pag_deviz_*` / `pag_daune_*`, clase CSS `pdv-*` / `pda2-*`), inserate în widgetul Elementor „Shortcode”. CSS-ul și JS-ul sunt inline (handle-uri `pdv-style`, `pdv-js`, `pag-daune-style`, `pag-daune-script`). Mecanismul de încărcare a codului (plugin propriu sau „Code Snippets”, al cărui namespace REST există) – DE VERIFICAT MANUAL.
- Trimitere: **POST clasic `multipart/form-data`** (fără AJAX) către `https://plasticandglass.ro/glass/admin-post.php`, cu `action=pag_deviz_submit` respectiv `action=pag_daune_submit`, nonce WordPress și `_wp_http_referer`.
- **Nu există configurație JSON / reguli condiționale în atribute**: toată logica este în ~100 de linii de JS inline, redate integral mai jos în cuvinte.
- Lead-urile sunt gestionate în CRM-ul intern de pe `/crm/` (kanban; câmpuri: nume, tip, telefon, e-mail, nr. auto, VIN, status – implicit „Nou” –, responsabil, follow-up, programare, istoric, notițe).
- Fișierele încărcate ajung în biblioteca media WordPress și sunt **public accesibile** (vezi `MIGRATION_REPORT.md` §4) – în noua aplicație trebuie stocate pe discul `private`.

---

## 1. `solicitare-serviciu` — „Solicitare deviz – Service Auto”

**Titluri deasupra formularului (pagină):** „Solicitare serviciu” / „Solicită un serviciu  – PAG” / „Complectează formularul si un coleg te va contacta în cel mai scurt timp”

**Antet card:** insignă „Plastic & Glass” · titlu „Solicitare deviz – Service Auto” · subtitlu „Selectează serviciile, completează datele și încarcă talonul. Formularul încearcă automat să extragă nr. de înmatriculare și VIN din talon/carte (beta, pentru imagini clare).”

**`<form>`:** `class="pdv-form" method="post" action="https://plasticandglass.ro/glass/admin-post.php" enctype="multipart/form-data" novalidate`

**Câmpuri ascunse:** `action` = `pag_deviz_submit`; `max_photos` = `6`; `pag_deviz_nonce` = `<nonce WordPress, generat per sesiune>`; `_wp_http_referer` = `/solicitare-serviciu-pag/ (calea paginii gazdă; „/” pe home)`

### 1.1 Câmpuri (în ordinea din pagină)
| Etichetă (verbatim) | `name` | Tip | Oblig. | Placeholder | Limite / atribute | Opțiuni (verbatim) | Observații |
|---|---|---|---|---|---|---|---|
| Nume * | `last_name` | text | DA | — | maxlength=60 | — |  |
| Prenume * | `first_name` | text | DA | — | maxlength=60 | — |  |
| Email * | `email` | email | DA | — | maxlength=120 | — |  |
| Telefon | `phone` | text | nu | — | maxlength=30 | — | Opțional; input fără atribut type (text), fără pattern. |
| Nr. înmatriculare * | `car_plate` | text | DA | B 123 ABC | maxlength=20 | — | Text ajutor: „Dacă există deja în sistem, formularul nu se va trimite.” Verificare de duplicat pe server după nr. de înmatriculare (conform textului de ajutor). |
| VIN (serie șasiu) | `vin` | text | nu | WVWZZZ... | maxlength=40 | — |  |
| *(casetă informativă)* „OCR talon / carte auto (beta)” | — | text | — | — | — | — | După ce încarci o imagine clară a talonului sau cărții auto, formularul încearcă să completeze automat numărul de înmatriculare și VIN. Verifică datele înainte de trimitere. Pentru fișiere PDF, OCR-ul automat poate să nu funcționeze în browser. Stare inițială: „În așteptarea documentului…” |
| Ce serviciu solicitați? * | `services[]` | checkbox_group | DA | — | — | „Vopsitorie” · „Tinichigerie” · „Parbriz – înlocuire” · „Parbriz – reparat” · „Mecanică” · „Electrică auto” · „Bare de protecție” | Text ajutor: „Selectează una sau mai multe opțiuni.” Marcat cu * dar fără atribut required și fără validare JS: obligativitatea poate fi impusă doar pe server – DE VERIFICAT MANUAL |
| Descriere solicitare deviz * | `request_desc` | textarea | DA | — | maxlength=2000 | — |  |
| Încarcă talon / carte auto * | `car_doc` | file | DA | — | accept=.jpg,.jpeg,.png,.pdf, multiple=False, max_files=1, max_size_mb=10 | — | Text ajutor: „Obligatoriu. Fără acest document formularul nu poate fi trimis. Acceptăm JPG / PNG / PDF, max 10MB.” Buton: „Încarcă talon”; fără fișier: „Niciun fișier ales”. Limita de 10MB este doar declarată în text; nu există verificare în browser. |
| Atașează poze (opțional) | `photos[]` | file | nu | — | accept=.jpg,.jpeg,.png,.pdf, multiple=True, max_files=6, max_size_mb=10 | — | Text ajutor: „Până la 6 fișiere (JPG/PNG/PDF), max 10MB/fișier.” Buton: „Încarcă poze”; fără fișier: „Niciun fișier ales”. Limita de 6 vine din câmpul ascuns max_photos=6; nu este verificată în browser. |
| Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu solicitarea de deviz. | `gdpr` | checkbox | DA | — | value=1 | — | Fără link către politica de confidențialitate (CSS-ul prevede stil pentru link, dar nu există). |

**Buton trimitere:** „Solicită deviz” (`type=submit`, lățime 100%). **Text sub buton:** „După trimitere, un angajat Plastic & Glass te va contacta curând.”

### 1.2 Logică
- **Fără pași, fără câmpuri condiționale, fără calcule.**
- **Etichetă fișier:** după alegere, textul de lângă buton devine numele fișierului (1 fișier) sau „N fișiere selectate”; fără fișier: „Niciun fișier ales”. (Confirmat: 1 fișier → „dummy1.png”; 3 fișiere → „3 fișiere selectate”.)
- **OCR (beta), exclusiv în browser:** la alegerea fișierului `car_doc`, dacă nu e PDF și biblioteca Tesseract.js 5 (CDN `cdn.jsdelivr.net`) este încărcată, se rulează `Tesseract.recognize(file, 'eng')`. Din text se extrag:
  - **VIN** = primul șir de exact 17 caractere `[A-HJ-NPR-Z0-9]`;
  - **nr. de înmatriculare** = primul grup de 1–3 „cuvinte” consecutive care, lipite, respectă `^[A-Z]{1,2}[0-9]{2,3}[A-Z]{3}$`.
  - Câmpurile `car_plate` / `vin` se completează **numai dacă sunt goale**.
  - Mesaje de stare (verbatim): „În așteptarea documentului…” · „Se analizează documentul…” · „OCR în curs… {N}%” · „OCR finalizat. Verifică datele extrase înainte de trimitere.” · „OCR finalizat, dar nu am putut identifica sigur nr. de înmatriculare sau VIN. Completează manual.” · „OCR a eșuat. Imaginea poate fi neclară. Completează manual câmpurile.” · „Fișier PDF detectat. OCR-ul automat în browser este limitat pentru PDF. Completează manual câmpurile sau încarcă o poză clară.” · „OCR indisponibil momentan. Completează manual câmpurile.”
  - În mediul de audit CDN-ul a fost blocat → s-a observat doar „OCR indisponibil momentan. Completează manual câmpurile.”; funcționarea reală a OCR-ului nu a putut fi observată.

### 1.3 Validare și mesaje
- **În browser: niciuna la trimitere.** Formularul are `novalidate` și nu există handler de `submit`; `required` nu este impus (confirmat prin analiză de cod; butonul nu a fost apăsat). Grupul „Ce serviciu solicitați? *” nu are nici măcar `required`.
- **Pe server:** DE VERIFICAT MANUAL. Indicii din texte: talonul este obligatoriu („Fără acest document formularul nu poate fi trimis.”), **duplicat pe nr. de înmatriculare refuzat** („Dacă există deja în sistem, formularul nu se va trimite.”), max 6 poze, max 10 MB/fișier, JPG/PNG/PDF.
- **Afișare mesaje:** casetă `.pdv-alert--success` (verde) / `.pdv-alert--error` (roșu) între antet și formular, după reîncărcarea paginii. **Textele mesajelor: DE VERIFICAT MANUAL.**

### 1.4 Consimțământ, anti-spam, succes
- Consimțământ (bifă obligatorie, `gdpr=1`): „Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu solicitarea de deviz.” — fără link către o politică.
- Anti-spam: doar nonce WordPress. **Fără captcha, fără honeypot.**
- După trimitere: DE VERIFICAT MANUAL – probabil redirect pe aceeași pagină cu mesaj .pdv-alert--success; textul exact necunoscut. Nu există pagină de mulțumire dedicată în sitemap.

### 1.5 Mobil
Sub 860px: grilele devin 1 coloană, blocurile de upload trec pe verticală (buton sub text); card lat cât ecranul (350px la viewport 390). Chips-urile se înfășoară pe mai multe rânduri. Buton submit pe toată lățimea (și pe desktop).

---

## 2. `solicitare-dauna` — „Daune auto – solicită programare” (wizard în 3 pași)

**Titluri deasupra formularului (pagină):** „Daună auto prin asigurator?” / „Solicită un serviciu  – PAG” / „Complectează formularul si un coleg te va contacta în cel mai scurt timp”

**Antet card:** marcă „Plastic & Glass” · pastilă „Programare rapidă” · titlu „Daune auto – solicită programare” · subtitlu „Completează formularul în 3 pași și atașează poze clare. Un angajat Plastic & Glass te contactează rapid pentru confirmare și stabilirea programării.”

**Beneficii (3 casete):** „Răspuns rapid” – „Te contactăm în cel mai scurt timp” (icon fulger) · „Poze direct în formular” – „Evaluare mai rapidă” (icon aparat foto) · „Programare inteligentă” – „În funcție de urgență” (icon calendar)

**Progres:** bară 33% → 66% → 100% + buline „1 2 3” (curentă evidențiată, anterioare verzi).

**`<form>`:** `class="pda2-form" method="post" action="https://plasticandglass.ro/glass/admin-post.php" enctype="multipart/form-data" novalidate` (în `<div id="pag-daune">`)

**Câmpuri ascunse:** `action` = `pag_daune_submit`; `max_photos` = `8`; `pag_daune_nonce` = `<nonce WordPress, generat per sesiune>`; `_wp_http_referer` = `/solicitare-deviz-dauna-auto-asigurare/ (calea paginii gazdă)`

### 2.1 Câmpuri pe pași

**Pasul 1/3 — Date de contact & mașină** (indiciu afișat: „⏱ ~30 sec”)

| Etichetă (verbatim) | `name` | Tip | Oblig. | Placeholder | Limite / atribute | Opțiuni (verbatim) | Observații |
|---|---|---|---|---|---|---|---|
| Nume * | `last_name` | text | DA | Popescu | maxlength=60 | — |  |
| Prenume * | `first_name` | text | DA | Andrei | maxlength=60 | — |  |
| Email * | `email` | email | DA | andrei@email.com | maxlength=120 | — |  |
| Telefon * | `phone` | tel | DA | 07xx xxx xxx | maxlength=30 | — | Fără pattern: orice text nevid trece (confirmat în Playwright cu „abc”). |
| Marcă auto * | `car_make` | text | DA | VW | maxlength=60 | — |  |
| Model * | `car_model` | text | DA | Golf 7 | maxlength=60 | — |  |
| An fabricație (opțional) | `car_year` | number | nu | 2018 | min=1950, max=2100 | — |  |
| Nr. înmatriculare * | `car_plate` | text | DA | B 123 ABC | maxlength=20 | — |  |
| VIN / Serie șasiu (opțional) | `vin` | text | nu | Ex: WVWZZZ... | maxlength=40 | — |  |

Navigare: next: „Continuă” (`button`)

**Pasul 2/3 — Detalii daună** (indiciu afișat: „📸 recomandat: ansamblu + detaliu”)

| Etichetă (verbatim) | `name` | Tip | Oblig. | Placeholder | Limite / atribute | Opțiuni (verbatim) | Observații |
|---|---|---|---|---|---|---|---|
| Zona afectată * | `damage_area[]` | checkbox_group | DA | — | min_selected=1 | „Față” · „Spate” · „Stânga” · „Dreapta” · „Parbriz / geamuri” · „Elemente plastic” | Text ajutor: „Poți selecta mai multe opțiuni.” |
| Mașina se poate deplasa? * | `drivable` | select | DA | — | — | „Alege” (value gol, implicit) · „Da” · „Nu” |  |
| Ai dosar de daună deschis? * | `claim_open` | select | DA | — | — | „Alege” (value gol, implicit) · „Da” · „Nu” |  |
| Asigurator (opțional) | `insurer` | text | nu | Ex: Allianz, Groupama... | maxlength=80 | — |  **Vizibil doar dacă `claim_open` = „Da”.** |
| Număr dosar (opțional) | `claim_number` | text | nu | Ex: 1234567 | maxlength=80 | — |  **Vizibil doar dacă `claim_open` = „Da”.** |
| Descriere daună * | `damage_desc` | textarea | DA | Ex: lovitură bară față + far dreapta. Mașina se deplasează. Doresc constatare și programare reparație. | maxlength=2000 | — |  |

Navigare: prev: „Înapoi” (`button`) · next: „Continuă” (`button`)

**Pasul 3/3 — Programare & poze** (indiciu afișat: „✅ aproape gata”)

| Etichetă (verbatim) | `name` | Tip | Oblig. | Placeholder | Limite / atribute | Opțiuni (verbatim) | Observații |
|---|---|---|---|---|---|---|---|
| Tip solicitare * | `request_type` | radio | DA | — | — | „Constatare / inspecție inițială” · „Programare reparație” · „Parbriz / geam – urgent” |  |
| Interval preferat * | `time_window` | select | DA | — | — | „Alege” (value gol, implicit) · „Dimineața (8–12)” · „Prânz (12–16)” · „Seara (16–19)” | Doar interval orar; NU există selector de dată. |
| Urgent? * | `urgent` | select | DA | — | — | „Alege” (value gol, implicit) · „Nu” · „Da” |  |
| Atașează poze cu mașina * | `photos[]` | file | DA | — | accept=.jpg,.jpeg,.png,.pdf, multiple=True, min_files=3, max_files=8, max_size_mb=10 | — | Text ajutor: „Încarcă 3–8 poze clare (JPG/PNG/PDF), max 10MB/fișier.” „Tip: 1 ansamblu + 1 detaliu + 1 unghi lateral.” Buton: „Încarcă poze”; fără fișier: „Niciun fișier ales”. În browser este verificat doar „cel puțin 1 fișier” (required). Minimul de 3, maximul de 8 (max_photos=8) și 10MB NU sunt verificate în browser (confirmat: 2 fișiere = valid). |
| Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu programarea pentru daune auto. | `gdpr` | checkbox | DA | — | value=1 | — | Fără link către politica de confidențialitate. |

Navigare: prev: „Înapoi” (`button`) · submit: „Solicită programare” (`submit`)

Notă sub butoane: „După trimitere, un angajat Plastic & Glass te va contacta curând pentru confirmare și stabilirea programării.”

### 2.2 Logică condițională (singura regulă)

| Dacă | Atunci | Altfel |
|---|---|---|
| `claim_open` („Ai dosar de daună deschis? *”) = **„Da”** | se afișează grupul cu `insurer` („Asigurator (opțional)”) și `claim_number` („Număr dosar (opțional)”) | grupul este ascuns (`display:none`) – stare inițială |

Evaluată la încărcare și la fiecare schimbare a selectului. Valorile nu sunt golite la ascundere (se trimit oricum). Confirmat în Playwright pe desktop și mobil.

### 2.3 Logica pașilor
- La încărcare: pasul 1. „Continuă” validează **doar panoul curent**: parcurge câmpurile în ordine și, la primul invalid, afișează balonul nativ al browserului (`reportValidity()`), derulează la câmp și rămâne pe pas.
- Pasul 2 are o verificare suplimentară: cel puțin o bifă la „Zona afectată *”; altfel `alert("Te rugăm să selectezi zona afectată.")` + animație de scuturare a titlului. Verificarea rulează **după** câmpurile native (deci întâi cere selecturile și descrierea).
- „Înapoi” nu validează; valorile se păstrează între pași.
- La schimbarea pasului: derulare lină la începutul cardului.
- „Solicită programare” (submit): se validează **doar pasul 3**; dacă e valid, butonul intră în stare de încărcare (spinner, dezactivat) și formularul se trimite prin POST clasic.
- Observații Playwright (identice desktop/mobil): pas 1 gol → blocat la `last_name`; e-mail greșit → blocat la `email`; an 1900 → blocat („≥ 1950”); telefon „abc” → **acceptat**; pas 2 gol → blocat la `drivable`; fără zonă → alert; submit cu pas 3 gol → blocat de site la `request_type`; 2 poze → considerate valide în browser.

### 2.4 Validare și mesaje
- Mesajele pentru câmpurile native sunt ale browserului, în limba browserului (nepersonalizate). Singurul mesaj propriu: **„Te rugăm să selectezi zona afectată.”**
- Limitele „3–8 poze” și „10MB/fișier” sunt doar text + `max_photos=8`; în browser se cere doar ≥ 1 fișier.
- Pe server: DE VERIFICAT MANUAL (inclusiv dacă minimul de 3 poze este impus). Mesaje `.pda2-alert--success/--error`: **text DE VERIFICAT MANUAL.**
- Posibil defect: fiind `novalidate`, apăsarea tastei Enter într-un câmp de pe pașii 1–2 poate declanșa trimiterea după validarea doar a panoului activ – DE VERIFICAT MANUAL (netestat, pentru a nu trimite date).

### 2.5 Consimțământ, anti-spam, succes
- Consimțământ (bifă obligatorie, `gdpr=1`, pe pasul 3): „Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu programarea pentru daune auto.” — fără link către o politică.
- Anti-spam: doar nonce WordPress. Fără captcha/honeypot.
- După trimitere: DE VERIFICAT MANUAL – probabil redirect pe aceeași pagină (ancora #pag-daune) cu .pda2-alert--success; text necunoscut.
- **Nu există selector de dată/oră** – doar „Interval preferat” + „Urgent?”; programarea efectivă se stabilește telefonic.

### 2.6 Mobil
Sub 980px beneficiile din antet devin 1 coloană; sub 900px grilele de câmpuri devin 1 coloană și blocul de upload trece pe verticală. La viewport 390px cardul are 350px. Butoanele Înapoi/Continuă rămân pe un rând (stânga/dreapta). Pe home formularul stă într-o coloană de 50% pe desktop (câmpuri pe 2 coloane înguste).

---

## 3. `contact` — pagina Contact

Widget Royal Elementor Addons „Form Builder” (id `9784342`, nume intern „New Form”), trimitere AJAX către `/glass/admin-ajax.php`, acțiune: `email`. reCAPTCHA neconfigurat.

| Etichetă | `name` | Tip | Oblig. | Placeholder |
|---|---|---|---|---|
| Nume Prenume | `form_fields[054ebfe]` | text | nu | Nume |
| Adresa de E-mail | `form_fields[71f013b]` | email | nu | E-mail |
| Mesaj | `form_fields[message]` | textarea (7 rânduri) | nu | — |

Buton: „Trimite” (100%). Mesaj succes: „Submission successful”; eroare: „Submission failed” (rămase în engleză). Fără consimțământ GDPR, fără telefon, fără redirect. Destinatar e-mail: DE VERIFICAT MANUAL.

## 4. `contact-scurt-servicii` — pe cele 6 pagini de servicii

Titlu deasupra: „Contactează-ne acum pentru o consultanță profesională !”. Același widget copiat pe fiecare pagină (nume intern „Bare de Protecție” peste tot).

| Etichetă | `name` | Tip | Oblig. | Placeholder |
|---|---|---|---|---|
| Nume Prenume | `form_fields[name]` | text | nu | Nume |
| Număr de telefon | `form_fields[9820f57]` | **number** | nu | Număr de telefon |
| Mesaj | `form_fields[message]` | textarea (7 rânduri) | nu | Mesaj |

Buton: „Trimite”. Mesaj succes: „Solicitarea a fost trimisă”; eroare: „Submission failed”. Câmpuri ascunse: `post_id`, `form_id`, `referer_title` (titlul paginii – singura atribuire a sursei), `queried_id`. Fără consimțământ. Pagini/ID-uri: `/constatare/` (955a764), `/vopsitorie-auto/` (b81e874), `/tinichigerie/` (9426967), `/parbrize-targu-mures-montaj-si-reparatii-auto-plastic-and-glass/` (be6964d), `/bare-de-protectie/` (4f0f554), `/dosare-de-dauna/` (62e86d7).

## 5. `newsletter` — pagina Contact

Titlu: „Pentru informații și oferte / Înscriete la Newsletter”. Un câmp e-mail (`wpr_mailchimp_email`, placeholder „sample@mail.com”, obligatoriu), buton „Înscrie-te” (în curs: „Subscribing...”). Mesaje: „You have been successfully Subscribed!” / „Ops! Something went wrong, please try again.” **Lista Mailchimp nu este configurată (`data-list-id="def"`) – formularul nu funcționează.** Fără consimțământ. Recomandare: nu se migrează ca atare.

---

## 6. Ce NU a putut fi determinat din partea publică

| # | Necunoscut | De ce | Cum se află |
|---|---|---|---|
| 1 | Textele exacte ale mesajelor de succes și de eroare ale celor două formulare | apar doar după un POST | din codul PHP al shortcode-urilor / o trimitere de test făcută de proprietar |
| 2 | Regulile de validare de pe server (obligatorii, min. 3 poze, dimensiune, tipuri MIME, duplicat nr. înmatriculare) | cod server | cod PHP |
| 3 | Destinatarii, subiectul și conținutul e-mailurilor de notificare (firmă / client) | server | cod PHP / setări |
| 4 | Lista statusurilor din CRM, tipurile de lead (`crm_type`), lista responsabililor | randate doar după autentificare | proprietar / export |
| 5 | Unde sunt stocate lead-urile (tabel propriu / custom post type) și cum se exportă istoricul | server | acces admin |
| 6 | Dacă OCR-ul funcționează acceptabil pe taloane reale | CDN blocat în audit; nu am folosit documente reale | test cu proprietarul |
| 7 | Comportamentul la Enter pe pașii 1–2 ai wizard-ului | ar fi implicat o trimitere | test pe o copie |
| 8 | Dacă există limitare de rată / protecție anti-abuz la nivel de server | invizibil | găzduire |
| 9 | Destinatarul formularelor Royal Addons și dacă e-mailurile se livrează | server | setări widget |

## 7. Recomandări pentru reconstrucția 1:1

1. Păstrați exact etichetele, opțiunile și ordinea din JSON; corectați doar greșelile din titlurile paginii („Complectează”).
2. Mutați validarea pe server (FormRequest) și dublați-o în browser cu mesaje în română; păstrați regula `claim_open = Da → asigurator + nr. dosar`.
3. Impuneți real limitele declarate: talon obligatoriu (1 fișier), max 6 respectiv 3–8 poze, 10 MB/fișier, JPG/PNG/PDF (verificare MIME).
4. Fișierele merg pe discul `private`, niciodată public; taloanele sunt date personale.
5. Adăugați anti-spam (honeypot + limitare de rată) și link către politica de confidențialitate în textul de consimțământ.
6. Telefon: `type=tel` cu validare de format; în formularul de deviz telefonul este azi opțional – DE VERIFICAT MANUAL dacă rămâne așa.
7. Regula „dacă nr. de înmatriculare există deja, formularul nu se trimite” trebuie confirmată cu proprietarul înainte de a fi reprodusă (blochează clienții recurenți) – DE VERIFICAT MANUAL.
8. OCR-ul este opțional („beta”); dacă se păstrează, biblioteca trebuie servită local (fără CDN) și cu model potrivit.
