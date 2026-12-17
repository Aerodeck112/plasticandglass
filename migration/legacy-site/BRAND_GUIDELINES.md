# BRAND_GUIDELINES – Plastic and Glass (dedus din site-ul vechi)

Analiză la 2026-12-17, din CSS-ul Elementor (`raw/css/`), pixelii logo-ului și capturile de ecran. Descrie **ce există**, nu un manual de brand oficial – un astfel de document nu este publicat (DE VERIFICAT MANUAL dacă există la proprietar).

## 1. Nume
- Formă folosită în logo: **PLASTIC AND GLASS** (majuscule). În texte: „Plastic and Glass”, „Plastic and Glass România”, „Plastic & Glass” (în formulare), „PAG” (abreviere internă), „Plastic Glass” (doar în titluri SEO – inconsecvent).
- Denumire juridică din footer: „Plastic and Glass România S.R.L”.
- Descrierea site-ului: „Tinichigerie | Vopsitorie | Bare de protecție | Parbrize | Târgu Mureș”.

## 2. Logo

| Fișier | Format | Dimensiuni | Fundal | Folosire |
|---|---|---|---|---|
| `assets/uploads/2022/05/Untitled-design-67.png` | PNG RGBA | 440×260 | transparent | header (2x) |
| `assets/uploads/2022/05/Untitled-design-66.png` | PNG RGBA | 220×130 | transparent | header (1x) |
| `assets/uploads/2024/04/303075417_567164145085941_7993386516788343095_n.jpg` | JPEG | 1004×1004 | negru | logo pătrat (schema.org), sursa favicon-ului |
| `assets/uploads/2024/04/cropped-303075417_567164145085941_7993386516788343095_n.jpg` | JPEG | 512×512 | negru | favicon |
| `assets/uploads/2024/04/images.png` | PNG | 225×225 | negru | în conținut, og:image home |

- Compoziție: siluetă albă de mașină sport (contur), dedesubt două benzi roșii oblice; pe banda principală textul alb „PLASTIC AND GLASS” precedat de o emblemă mică roșu-alb.
- Varianta transparentă este **albă** → lizibilă doar pe fundal închis sau peste fotografii întunecate (așa este folosită în header).
- **Nu există SVG / vector.** Cea mai mare rezoluție disponibilă: 1004×1004 JPEG pe negru. DE VERIFICAT MANUAL: de cerut fișierul sursă; până atunci logo-ul nu poate fi mărit curat și nu are variantă pentru fundal deschis.
- Logo-ul apare și ca watermark pe fotografiile din galerie și pe imaginile de tip stock.

## 3. Culori

### 3.1 Din pixelii logo-ului
| Rol | Hex | Observație |
|---|---|---|
| Roșu logo | **#FE0002** (variații #FD0001–#FE0003) | roșu pur, saturat |
| Alb | #FFFFFF | silueta și textul |
| Negru | #000000 / #080808 | fundalul variantei pătrate |

### 3.2 Din CSS (Elementor, frecvență pe toate paginile)
| Hex | Apariții | Unde | Verdict |
|---|---|---|---|
| #FFFFFF | 261 | text pe fundal închis, fundaluri | de bază |
| #7A7A7A | 106 | text paragraf (culoarea „text” globală) | gri text |
| #222222 / #222 | 115 | titluri, text | aproape-negru |
| #202020, #212121, #1D1D1D, #222333 | ~45 | fundaluri secțiuni închise, submeniu, footer | fundal închis |
| **#F00809** | variabilă globală `--e-global-color-99d41ca` | meniu activ/hover, accente | **roșul de brand definit de autorul site-ului** |
| #FF224D | 47 | butoane, separatoare, „înapoi sus” | roșu-roz al șablonului (apropiat, dar diferit de logo) |
| #CB3030 | 42 | etichete/supratitluri | roșu închis |
| #FF0E3A | 10 | accente | roșu-roz |
| #605BE5 | 79 | linkuri, butoane, borduri implicite | **mov rămas din tema Royal Elementor Kit – nu este culoare de brand** |
| #E8E8E8, #F2F3F3, #F4F4F4, #DADADA | ~65 | borduri, fundaluri deschise | neutre |
| #30CBCB | 7 | rest de șablon | de ignorat |

Variabilele globale implicite Elementor (`--e-global-color-primary:#6EC1E4`, `secondary:#54595F`, `accent:#61CE70`) sunt nemodificate și nefolosite ca brand.

### 3.3 Paleta formularelor personalizate (diferită de restul site-ului)
Antet gradient bleumarin `#0b1220 → #0f172a`; accent **portocaliu `#f59e0b`** + **albastru `#3b82f6`** (gradient pe butoane și pe bara de progres); verde `#22c55e` (confirmări); text `#0f172a` / `#111827`, secundar `#64748b` / `#6b7280`; succes `#ecfdf5`/`#065f46`, eroare `#fef2f2`/`#991b1b`. Stil „SaaS” modern, fără legătură cu roșul/negrul brandului – inconsecvență vizuală de rezolvat la reconstrucție.

### 3.4 Paletă propusă ca punct de plecare (derivată, de validat cu proprietarul)
| Token | Hex | Sursă |
|---|---|---|
| brand-red | #F00809 (sau #FE0002 din logo) | CSS global / logo |
| ink | #222222 | titluri |
| surface-dark | #202020 | secțiuni închise, header peste hero |
| text-muted | #7A7A7A | paragrafe |
| line | #E8E8E8 | borduri |
| white | #FFFFFF | — |

## 4. Tipografie

| Familie | Folosire (nr. reguli) | Grosimi folosite | De unde se încarcă |
|---|---|---|---|
| **Poppins** | titluri, butoane, meniu, slider (103) | 300, 400, 500, 600, 800, 900 | local: `wp-content/uploads/elementor/google-fonts/css/poppins.css` (Google Fonts găzduit local de Elementor) |
| **Lato** | paragrafe (33) | 300, 400, 700 | local (idem `lato.css`) |
| Open Sans | footer, butonul flotant (6) | 400 | local + **și** de la `fonts.googleapis.com` (plugin Simple Floating Menu) |
| Raleway | submeniu (3) | 500 | local |
| Roboto / Roboto Slab | fonturile globale implicite Elementor (5) | 400–600 | local |
| (fără font propriu) | formularele personalizate moștenesc fontul paginii; CSS-ul lor cere grosimi 850–1000 | — | — |

Pereche reală a site-ului: **Poppins (titluri, 600/800) + Lato (text, 400)**. Titlul din slider: Poppins 800, foarte mare, alb. Supratitluri: mici, majuscule, roșii. Restul familiilor sunt balast.

## 5. Forme și componente
- **Butoane:** dreptunghiulare, colțuri aproape drepte (`border-radius` 0–3 px dominant); primar = plin roșu cu text alb; secundar = contur roșu subțire pe fundal transparent; Poppins. Excepție: butoane „pastilă” 30–50 px în câteva locuri și formularele personalizate (colțuri 14–22 px, gradient).
- **Header:** transparent peste hero (`#00000042`), logo stânga, meniu centrat cu majuscule albe, subliniere roșie la activ/hover; submeniu `#212121` cu hover roșu.
- **Secțiuni:** alternanță fundal alb / fundal foarte închis; separatoare scurte roșii lângă supratitluri; forme oblice între secțiuni; casetă roșie „20+ Ani de Experiență”.
- **Carduri servicii:** iconițe liniare negre pe fundal deschis cu textură.
- **Lățime conținut:** 1140 px. Breakpoint-uri Elementor: 1024 / 767 px.
- **Footer:** bandă îngustă cu textură carbon + overlay negru 56%, text 13 px `#D3D3D3`.

## 6. Imagini
- **Autentice (de păstrat și extins):** fotografii de telefon din atelier – mașini avariate, în lucru, piese demontate, cabină, raft de vopsele; multe pătrate (export Facebook), unele cu watermark. Stil documentar, neprelucrat.
- **Stock/Canva (de înlocuit sau licențiat):** slide-urile, bannerele și imaginile din paginile de servicii – fotografii lucioase (pistol de vopsit, polish, sudură, strângere de mână) cu logo suprapus.
- **De eliminat:** insignele „100% Best Quality” / „100% Money Back Guarantee”, emoji „like”, imaginile demo ale șablonului.
- Există o singură pereche before/after (Dacia Dokker) – format de continuat în `/inainte-si-dupa`.

## 7. Ton
- Persoana I plural, adresare cu „dumneavoastră” în paginile vechi („Bine ați venit…”) și cu „tu” în formulare și sloganuri („Completează…”, „Te contactăm…”) – **inconsecvent**; de ales una.
- Vocabular: calitate, profesionalism, transparență, încredere, pasiune pentru mașini. Valori enumerate pe home: „Angajament · Calitate · Responsabilitate · Pricepere · Transparență”.
- Sloganuri pe slider: „Reparăm, refacem, reluăm drumul în siguranță!” · „Formă perfectă, funcționalitate garantată!” · „Transformăm mașinile în opere de artă pe roți” · „Soliditate restaurată, siguranță întărită”. Titlu: „Performanță și profesionalism în fiecare detaliu!”.
- Multe texte de servicii sunt generice, descriptive („Service-ul auto poate efectua…”) și nu vorbesc despre firmă; superlative fără dovezi („cele mai bune servicii”, „cele mai recente tehnologii”).
- Greșeli recurente: „Complectează”, „Înscriete”, „Vezi mail mult”, spațiu înainte de „!”, majuscule pe fiecare cuvânt în titluri.
