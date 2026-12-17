# Manual de administrare – Plastic and Glass

Acest manual explică, pas cu pas, cum se lucrează în panoul de administrare (`/admin`).
Este scris pentru persoanele care actualizează site-ul, nu pentru programatori.

> Structura documentului: fiecare echipă de dezvoltare își completează propriul capitol.
> Capitolele **3 – Conținut** și **4 – SEO** sunt complete. Capitolele marcate „(de completat)” aparțin altor module.

## Cuprins

1. [Noțiuni generale](#1-noțiuni-generale)
2. [CRM și Daune](#2-crm-și-daune) *(de completat de echipa CRM)*
3. [Conținut](#3-conținut)
4. [SEO](#4-seo)
5. [Creștere: prospectare B2B și e-mail marketing](#5-creștere-prospectare-b2b-și-e-mail-marketing) *(de completat de echipa Growth)*
6. [Asistent AI](#6-asistent-ai) *(de completat de echipa AI)*
7. [Sistem](#7-sistem) *(de completat de echipele System / Platform)*
8. [Întrebări frecvente despre administrare](#8-întrebări-frecvente-despre-administrare)

---

## 1. Noțiuni generale

### 1.1. Cine ce poate face

Fiecare utilizator are un **rol**, iar rolul are **permisiuni** pe module (vizualizare, adăugare, modificare, ștergere).
Dacă un meniu sau un buton lipsește, cel mai probabil rolul dumneavoastră nu are permisiunea respectivă – cereți-o unui administrator
(Sistem → Utilizatori / Roluri).

Modulele de conținut și permisiunile lor:

| Ecran | Modul de permisiuni |
|---|---|
| Bibliotecă media | `media` |
| Pagini, Secțiuni homepage | `pages` |
| Servicii | `services` |
| Meniuri | `menus` |
| Slideshow | `slides` |
| Bannere | `banners` |
| Întrebări frecvente | `faqs` |
| Galerie | `gallery` |
| Portofoliu | `portfolio` |
| Înainte / După | `before_after` |
| Blog, Categorii blog | `blog` |
| Recenzii | `testimonials` |
| Formulare, Trimiteri formulare | `forms` |
| SEO Manager | `seo` |
| Redirecturi | `redirects` |

### 1.2. Reguli valabile peste tot

- **Nu publicați informații neverificate**: prețuri, garanții, ani de experiență, parteneriate cu asigurători, certificări sau recenzii
  care nu pot fi dovedite. Site-ul nu promite acceptarea dosarelor de daună și nici rezultate „garantate”.
- **Ciornă / publicat**: aproape orice element are un comutator „Publicat”, „Activ” sau „Vizibil”. Cât timp este oprit, elementul
  nu apare pe site, dar rămâne salvat.
- **Ordinea** se schimbă prin tragere (pictograma cu săgeți din listă) sau din câmpul „Ordine” – numărul mai mic apare primul.
- **Adresa (slug)** se generează automat din titlu, fără diacritice (ex.: „Înlocuire parbriz” → `inlocuire-parbriz`).
  După ce pagina a fost publicată, **nu schimbați adresa** fără să adăugați un redirect (vezi 4.2), altfel linkurile vechi nu mai funcționează.
- **Textele formatate** (editorul cu butoane) sunt curățate automat la salvare: scripturile, stilurile și codul necunoscut sunt eliminate.
  Hărțile și clipurile încorporate (iframe) sunt permise doar dacă administratorul a activat opțiunea din Sistem → Setări → Site.
- **Căutarea globală** (caseta de sus) găsește pagini, servicii, articole, lucrări din portofoliu, întrebări frecvente și imagini.
- Toate modificările sunt trecute în **jurnalul de audit** (cine, ce, când).

---

## 2. CRM și Daune

*(de completat de echipa CRM: lead-uri, clienți, vehicule, oferte, programări, comenzi de lucru, dosare de daună)*

---

## 3. Conținut

### 3.1. Biblioteca media

**Conținut → Bibliotecă media** este locul unic în care stau imaginile site-ului.

**Cum încarc imagini**

1. Apăsați **Încarcă imagini**.
2. Alegeți unul sau mai multe fișiere (cel mult 40 odată, 20 MB fiecare). Formate: JPG, PNG, WebP, GIF, SVG
   (AVIF doar dacă serverul îl poate prelucra – altfel primiți un mesaj și încărcați imaginea ca JPG/PNG/WebP).
3. Opțional, scrieți un **dosar** (ex.: `servicii/parbrize`) ca să le regăsiți ușor.
4. Apăsați **Trimite**. Fișierele respinse (nu sunt imagini reale, sunt prea mari etc.) sunt listate în notificare.

**Ce se întâmplă automat la încărcare**

- fișierul este verificat ca imagine reală (un fișier redenumit în `.jpg` este respins);
- primește un nume aleatoriu pe server, iar datele ascunse din poză (EXIF, coordonate GPS, modelul telefonului) sunt eliminate;
- se generează variante WebP de 480, 768, 1200 și 1920 px, din care site-ul o alege pe cea potrivită ecranului;
- fișierele SVG sunt curățate de scripturi; dacă nu pot fi validate, sunt respinse;
- GIF-urile animate devin imagini statice.

**Text alternativ (alt)** – apăsați **Detalii** pe o imagine și descrieți pe scurt ce se vede („Bară față după vopsire”).
Ajută persoanele care folosesc cititoare de ecran și motoarele de căutare. Filtrul **Fără text alternativ** arată imaginile rămase de completat.

**Ștergere** – înainte de ștergere vi se arată unde este folosită imaginea (serviciu, pagină, album etc.). Dacă o ștergeți,
acele locuri rămân fără imagine. Acțiunea în masă **Șterge (doar cele nefolosite)** păstrează automat imaginile folosite pe site.

**Alegerea unei imagini în alte ecrane** – câmpurile de tip imagine (copertă, imagine principală, Open Graph etc.) sunt un selector:
tastați o parte din nume, din textul alternativ sau din dosar. Butonul **+** din dreapta încarcă o imagine nouă fără să părăsiți formularul.

**Import în masă de pe server** (pentru administratorul tehnic): `php artisan media:import cale/catre/director --folder=galerie`.
Fișierele deja importate în același dosar sunt sărite (`--force` le importă din nou).

### 3.2. Pagini

**Conținut → Pagini** – paginile statice (Despre noi, Contact, paginile legale, pagini de aterizare).

1. **Adaugă pagină** → completați **Titlul** (adresa se generează singură).
2. Fila **Conținut**: rezumat (apare în listări și, în lipsa unei descrieri SEO, în Google) și textul paginii.
3. Fila **Blocuri structurate** (opțional): secțiuni afișate după text. Tipuri disponibile:
   - *Pași* – listă numerotată (ex.: etapele unei reparații);
   - *Caracteristici* – listă cu pictograme;
   - *Întrebări și răspunsuri*;
   - *Îndemn la acțiune* – titlu, text și un buton (text + link);
   - *Notă / avertisment*.
4. Fila **Publicare**: comutatorul **Publicată** și șablonul paginii (lăsați „implicit” dacă nu vi s-a indicat altceva).
5. Fila **SEO**: vezi 4.1.

**Pagini legale** (termeni, confidențialitate, cookie-uri, GDPR): sunt publicate pe site. Eticheta **„Necesită validare juridică”**
este doar un semn intern, vizibil în administrare, că textul trebuie confirmat de un jurist; nu ascunde pagina.
Debifați opțiunea după ce textul a fost validat.

> Atenție la tabele: editorul rescrie rândul de antet al unui tabel ca rând obișnuit cu celule de antet. Conținutul nu se pierde.

### 3.3. Servicii

**Conținut → Servicii** – fiecare serviciu are propria pagină pe site.

- **Titlu, rezumat, descriere** – textul principal al serviciului.
- **Imagine principală** – din biblioteca media.
- **Animație** – dacă serviciul are o animație interactivă (parbriz, bară, caroserie, diagnoză), alegeți-o; altfel lăsați gol.
- **Pașii procesului**, **Beneficii**, **Întrebări frecvente** – liste pe care le completați rând cu rând; ordinea se schimbă prin tragere.
- **Afișat pe prima pagină** – serviciul apare în secțiunea „Servicii” de pe homepage.
- **Publicat** + **Ordine**.

Acțiunile în masă din listă publică / ascund mai multe servicii odată.

### 3.4. Meniuri

**Conținut → Meniuri** – meniurile site-ului: `main` (meniul principal), `footer-1`, `footer-2`, `footer-legal` (subsol).
Cheia unui meniu nu se modifică după creare, pentru că șablonul site-ului o folosește ca să găsească meniul.

Deschideți un meniu și folosiți tabelul **Elemente**:

1. **Adaugă element** → scrieți **Eticheta** (textul afișat).
2. Alegeți destinația:
   - **Pagină / Serviciu / Articol** – selectați înregistrarea; linkul se actualizează singur dacă adresa ei se schimbă;
   - sau **Link personalizat** – o cale de pe site (`/contact`), un URL complet (`https://…`), `tel:` sau `mailto:`.
3. **Element părinte** – alegeți un element existent pentru a crea un submeniu (un singur nivel).
4. **Deschide în filă nouă** și **Vizibil** după caz.
5. Ordinea se schimbă prin tragere.

### 3.5. Slideshow

**Conținut → Slideshow** – imaginile mari din partea de sus a primei pagini.
Fiecare slide are titlu, subtitlu, imagine (și, opțional, o imagine separată pentru telefon), unul sau două butoane (text + link),
perioadă de afișare opțională („de la” / „până la”) și comutatorul **Activ**. Ordinea se stabilește prin tragere.

Recomandare: imagini orizontale de cel puțin 1920 px lățime; pentru telefon, imagini verticale sau pătrate.

### 3.6. Bannere

**Conținut → Bannere** – anunțuri scurte (ex.: program de sărbători). Un banner are titlu, text, imagine și link opționale,
o **poziție** (`top-bar`, `home-top`, `home-middle`, `home-bottom`, `services`, `blog`, `footer`), perioadă de afișare și comutatorul **Activ**.
Un banner apare doar în pozițiile pe care șablonul site-ului le afișează.

### 3.7. Secțiuni homepage

**Conținut → Secțiuni homepage** – blocurile primei pagini, în ordinea din listă (trageți pentru a reordona; **Vizibilă** ascunde / afișează).

Fiecare secțiune are **Titlu** și **Subtitlu** (dacă le lăsați goale se folosesc textele implicite), plus câmpuri proprii:

| Secțiune | Ce se editează |
|---|---|
| Servicii | butonul „toate serviciile”. Lista vine din **Servicii** (cele marcate „Afișat pe prima pagină”). |
| Reparații prin asigurare | text, etape / puncte, două butoane, notă informativă |
| Mașina interactivă | ce animații sunt afișate |
| Înainte / După | câte perechi se afișează, buton. Perechile vin din **Înainte / După**. |
| Atelierul | text, până la 5 fotografii reale, dotări, buton |
| Cum lucrăm | pașii, în ordine |
| Avantaje | lista de avantaje (doar afirmații verificabile) |
| Portofoliu | câte lucrări se afișează, buton |
| Flote și companii | text, beneficii, două butoane |
| Recenzii | câte recenzii se afișează. Apar doar recenziile publicate și verificate; fără recenzii, secțiunea nu se afișează. |
| Întrebări frecvente | număr, categorie opțională, buton |
| Ofertă rapidă | text și puncte de încredere afișate lângă formular |
| Contact și hartă | text. Adresa, telefonul, programul și harta vin din Sistem → Setări → Companie. |

O secțiune fără date (de exemplu „Portofoliu” fără nicio lucrare publicată) se ascunde singură pe site.
Un buton apare doar dacă are completate și textul, și linkul.

### 3.8. Întrebări frecvente

**Conținut → Întrebări frecvente** – întrebare, răspuns (text formatat), **categorie** opțională și, opțional, **serviciul** de care ține.
Întrebările fără serviciu sunt cele generale (apar pe prima pagină și pe pagina de întrebări); cele legate de un serviciu apar pe pagina lui.

### 3.9. Galerie

**Conținut → Galerie** – albume foto.

1. **Adaugă album** → titlu, descriere, copertă, **Publicat**.
2. După salvare, în tabelul **Imagini**:
   - **Încarcă imagini** – încărcați mai multe poze odată; ajung și în biblioteca media, în dosarul `galerie/<album>`;
   - **Adaugă din bibliotecă** – alegeți imagini deja încărcate;
   - **Editează** – descrierea (legenda) unei imagini;
   - trageți rândurile pentru ordine; **Șterge** scoate poza din album, dar o păstrează în bibliotecă.

Publicați doar fotografii reale ale atelierului și ale lucrărilor, fără numere de înmatriculare sau persoane care nu și-au dat acordul.

### 3.10. Portofoliu

**Conținut → Portofoliu** – lucrări finalizate: titlu, rezumat, descriere, copertă, galerie de imagini, marcă / model și an (opțional),
serviciul aferent, data lucrării, **Publicat**, plus fila SEO.

### 3.11. Înainte / După

**Conținut → Înainte / După** – perechi de imagini comparate cu un cursor.
Alegeți imaginea „înainte” și imaginea „după” (ambele sunt necesare pentru afișare), serviciul aferent și o scurtă descriere.

**„Imagine ilustrativă”** – bifați dacă imaginile nu provin dintr-o lucrare reală a atelierului. Pe site, perechea va purta
eticheta „Imagine ilustrativă”. Nu prezentați imagini ilustrative drept lucrări proprii.

### 3.12. Blog

**Conținut → Blog** (articole) și **Conținut → Categorii blog**.

**Fluxul unui articol**

1. **Adaugă articol** – orice articol nou este salvat ca **Ciornă**.
2. Scrieți titlul, rezumatul, textul, alegeți categoria și imaginea de copertă.
3. **Trimite la verificare** – articolul trece în starea **În verificare**.
4. O persoană cu drept de modificare citește articolul și apasă **Aprobă și publică**. Sistemul reține cine a aprobat și când.
5. **Înapoi la ciornă** retrage un articol (inclusiv unul publicat).

**Articole generate cu AI** – poartă eticheta „Articol generat cu AI” și **nu pot fi publicate** până când un om nu le verifică și
le aprobă cu **Aprobă și publică**. Regula este aplicată de sistem în orice situație, nu doar în acest ecran.
Înainte de aprobare verificați faptele, prețurile și orice promisiune din text.

### 3.13. Recenzii

**Conținut → Recenzii** – recenzii reale ale clienților. Sistemul nu vine cu recenzii predefinite.

- Completați autorul, textul, nota (opțional) și data.
- Pentru a marca recenzia drept **Verificată** sunt obligatorii **Sursa** (ex.: Google, Facebook, formular propriu) și
  **Linkul către sursă**. Fără ele, recenzia nu poate fi marcată ca verificată.
- Pe prima pagină apar doar recenziile **publicate și verificate**.

Nu introduceți recenzii inventate, rescrise sau preluate fără acordul autorului.

### 3.14. Formulare

**Conținut → Formulare** – definițiile formularelor publice (cerere de ofertă, programare, dosar de daună, contact etc.).

- Fila **General**: denumire, mesajul afișat după trimitere, **Activ**. Cheia formularului nu se modifică.
- Fila **Pași și câmpuri**: formularul este împărțit în **pași**, fiecare cu **câmpuri**. Pentru un câmp alegeți tipul
  (text, e-mail, telefon, număr, dată, text lung, listă, opțiuni, fișiere, acord etc.), eticheta, dacă este obligatoriu, lățimea,
  textul ajutător și, după caz, opțiunile, tipurile de fișiere acceptate sau condițiile („afișat doar dacă…”, „obligatoriu doar dacă…”).
- **Numele intern** al unui câmp (litere mici, cifre, `_`) trebuie să fie unic în tot formularul. **Nu redenumiți** câmpurile existente:
  de ele depinde preluarea datelor în CRM.
- **Setări avansate (JSON)** – valori tehnice folosite de modulul de formulare. Modificați-le doar la indicația dezvoltatorului.

**Conținut → Trimiteri formulare** – tot ce au trimis vizitatorii, doar pentru citire.
Deschideți o trimitere pentru a vedea răspunsurile, sursa vizitei, acordurile date și fișierele atașate. De aici puteți:

- deschide **lead-ul** creat din trimitere (dacă aveți acces la CRM);
- **descărca fișierele** – sunt private; descărcarea este permisă doar utilizatorilor autorizați și este trecută în jurnalul de audit;
- marca trimiterea ca **Procesată**, **Spam** sau **Arhivată**.

Trimiterile conțin date personale: nu le copiați în afara aplicației și nu le trimiteți pe canale nesigure.

---

## 4. SEO

### 4.1. SEO Manager

**SEO → SEO Manager** arată într-un singur tabel toate paginile, serviciile, articolele și lucrările din portofoliu, cu:

- **titlul SEO** și lungimea lui (recomandat 30–60 de caractere);
- **descrierea SEO** și lungimea ei (recomandat 70–160 de caractere);
- **avertismente**: titlu / descriere lipsă, prea scurte, prea lungi, **duplicate** între pagini, pagini excluse din indexare.

Filtrați după tip, căutați după nume sau bifați **Doar cu probleme**. Apăsați **Editează SEO** pe un rând pentru a schimba pe loc
titlul SEO, descrierea, adresa canonică, indexarea și imaginea pentru rețele sociale. Aceleași câmpuri se găsesc și în fila **SEO**
a fiecărei pagini / serviciu / articol.

Sfaturi: fiecare pagină are nevoie de un titlu și o descriere proprii; scrieți pentru oameni, cu serviciul și localitatea acolo unde
este firesc; nu promiteți poziții în Google.

**Setări SEO globale** (butonul din dreapta sus):

- sufixul adăugat titlurilor, titlul și descrierea implicite, imaginea implicită pentru rețele sociale;
- **Permite indexarea site-ului** – opriți-o doar pe un site de test;
- publicarea fișierului `/llms.txt`;
- codurile de verificare Google Search Console, Bing și Meta (doar codul, nu toată eticheta `<meta>`);
- zona deservită și includerea notei medii a recenziilor în datele structurate (doar dacă există recenzii reale, verificate).

### 4.2. Redirecturi

**SEO → Redirecturi** – trimit vizitatorii (și Google) de la o adresă veche la una nouă.

**Adăugarea unui redirect**

1. **Adaugă redirect**.
2. **De la** – calea veche, de pe acest site, începând cu `/` (ex.: `/servicii-vechi/`). Fără domeniu.
3. **Către** – calea nouă (`/servicii`) sau un URL complet `https://…`.
4. **Tip**: `301` (permanent – cazul obișnuit) sau `302` (temporar).

Sistemul refuză: redirecturile în buclă (A → B → A), căile vechi care nu sunt de pe acest site, zona de administrare și destinațiile
nesigure (`javascript:`, `data:`, adrese de tip `//…`).

Coloana **Accesări** arată de câte ori a fost folosit fiecare redirect și când ultima dată; **Resetează contorul** o aduce la zero.
Un redirect nefolosit de mult timp poate fi dezactivat sau șters.

**Import CSV** – butonul **Importă CSV** primește un fișier cu antetul `from_path,to_url,status_code`.
Rândurile greșite sunt raportate (cu numărul liniei) și nu se importă; redirecturile existente cu aceeași cale veche sunt actualizate.

**Importă harta de redirecturi din audit** – încarcă harta pregătită la auditul vechiului site
(`migration/legacy-site/URL_REDIRECT_MAP.csv`). Se rulează o dată, înainte de lansare; rularea repetată doar actualizează.

---

## 5. Creștere: prospectare B2B și e-mail marketing

*(de completat de echipa Growth)*

---

## 6. Asistent AI

*(de completat de echipa AI)*

---

## 7. Sistem

*(de completat de echipele System / Platform: utilizatori și roluri, setări, jurnal de audit, backup, actualizări, GDPR)*

---

## 8. Întrebări frecvente despre administrare

**Am modificat ceva și nu apare pe site.** Verificați comutatorul „Publicat / Activ / Vizibil”, perioada de afișare (slide-uri, bannere)
și, pentru secțiunile primei pagini, dacă sursa lor are date (ex.: nicio recenzie verificată → secțiunea „Recenzii” rămâne ascunsă).

**Nu pot publica un articol.** Dacă este generat cu AI, trebuie aprobat de o persoană cu butonul **Aprobă și publică**.

**Nu pot marca o recenzie ca verificată.** Completați sursa și linkul către sursă.

**Am schimbat adresa unei pagini.** Adăugați un redirect de la adresa veche la cea nouă (4.2).

**Imaginea mea este respinsă.** Fișierul nu este o imagine validă, depășește 20 MB sau are o rezoluție prea mare.
Exportați-o din nou ca JPG sau PNG și reîncercați.

**Nu văd un meniu din administrare.** Rolul dumneavoastră nu are permisiunea de vizualizare pentru acel modul (vezi 1.1).
