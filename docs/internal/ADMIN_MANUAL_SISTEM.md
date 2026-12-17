# Manual de administrare – capitolul „Sistem”

Meniul **Sistem** din panoul de administrare (`/admin`) conține setările site-ului, utilizatorii, rolurile, jurnalul
de audit, notificările, statisticile interne și instrumentele GDPR. Ce vedeți depinde de drepturile rolului
dumneavoastră.

## 1. Setări generale

*Cine are acces: utilizatorii cu dreptul „Setări – administrare”.* Pagina are opt secțiuni (meniul din stânga
paginii). Modificările se aplică după **Salvează setările** și sunt trecute în jurnalul de audit (doar numele
câmpurilor modificate, niciodată valorile).

| Secțiune | Ce conține |
|---|---|
| **Companie** | Denumire, date de identificare (CUI, Nr. Reg. Com., EUID, data înființării), adresă, telefoane, e-mail, WhatsApp, program pe zile, cont bancar, rețele sociale, hartă. Câmpurile lăsate goale nu sunt afișate pe site. |
| **Site** | Logo, favicon, slogan, culoare, butonul din antet, textul din subsol, mesajul de mentenanță. |
| **E-mail / SMTP** | Serverele de trimitere (vezi mai jos). |
| **Analytics & tracking** | Statistici interne, ID-uri GA4 / Tag Manager / Google Ads / Meta Pixel, verificare Search Console. Formatul fiecărui ID este verificat la salvare. |
| **Securitate** | Numărul de încercări de autentificare permise, durata blocării, durata sesiunii, regulile pentru parole, limitele de încărcare a fișierelor. |
| **GDPR** | Versiunile documentelor legale, responsabilul cu protecția datelor, bannerul de cookie-uri, perioadele de retenție. |
| **CRM** | Reducerea maximă fără aprobare, valabilitatea ofertelor, durata și memento-ul programărilor, alerta de termen la dosare, responsabilul implicit. |
| **Notificări** | Pentru fiecare tip de eveniment: ce roluri sunt anunțate și ce adrese de e-mail suplimentare primesc mesajul. |

### E-mail / SMTP

Există două canale: **tranzacțional** (oferte, confirmări, invitații, GDPR) și **marketing** (campanii). Pentru
marketing puteți bifa „Folosește același server SMTP”, dar este recomandat un subdomeniu sau un cont separat.

1. Completați expeditorul, serverul, portul, criptarea, utilizatorul și parola, apoi salvați.
2. **Parola nu este afișată niciodată după salvare.** Câmpul gol înseamnă „păstrează parola existentă”. Pentru a o
   schimba, tastați parola nouă; pentru a o elimina, bifați „Șterge valoarea salvată”.
3. Apăsați **Trimite e-mail de test**. Dacă serverul refuză mesajul, vedeți eroarea exactă primită de la server.
   Dacă serverul SMTP nu este completat, mesajele nu pleacă, ci sunt doar scrise în jurnalul aplicației – testul vă
   avertizează despre acest lucru.
4. Apăsați **Verifică SPF / DKIM / DMARC** pentru a vedea dacă domeniul expeditorului este configurat corect și ce
   înregistrări DNS trebuie adăugate. Dacă furnizorul folosește un selector DKIM propriu, completați-l în câmpul
   „Selector DKIM”. Pe unele servere verificarea DNS nu este disponibilă; în acest caz primiți un mesaj și puteți
   folosi un instrument extern.

## 2. Utilizatori

*Drepturi: „Utilizatori” (vizualizare / creare / modificare / ștergere).*

- **Utilizator nou**: nume, e-mail, cel puțin un rol. Lăsați parola goală și utilizatorul primește pe e-mail o
  invitație cu un link pentru a-și alege singur parola (linkul este valabil 60 de minute; îl puteți retrimite cu
  „Trimite invitația”).
- **Dezactivează / Activează**: un utilizator dezactivat nu se mai poate autentifica, iar sesiunile lui sunt închise
  pe loc. De regulă este preferabil ștergerii.
- **Forțează resetarea parolei**: parola actuală devine invalidă, sesiunile sunt închise și utilizatorul primește un
  link pentru o parolă nouă.
- **Resetează autentificarea în doi pași**: șterge aplicația de autentificare și codurile de recuperare ale
  utilizatorului (de exemplu când și-a pierdut telefonul). Operațiunea este înregistrată în audit. Coloana „2FA” din
  listă arată cine are autentificarea în doi pași activă; fiecare utilizator și-o activează din profilul propriu.
- **Sesiuni active**: dispozitivele pe care utilizatorul este autentificat (browser, adresă IP, ultima activitate),
  cu posibilitatea de a închide o sesiune sau pe toate.
- **Deblochează autentificarea**: apare când contul este blocat după prea multe parole greșite.
- **Configurare individuală** (în formularul utilizatorului): drepturi acordate direct unei persoane, în plus față
  de rolurile ei.

Reguli de siguranță aplicate de sistem:
- nu vă puteți șterge sau dezactiva propriul cont;
- ultimul Super Administrator activ nu poate fi șters, dezactivat sau retrogradat;
- doar un Super Administrator poate administra alți Super Administratori sau acorda acest rol;
- nu puteți acorda un rol sau un drept pe care nu îl dețineți dumneavoastră.

**Sesiunile mele** (în meniul Sistem, pentru orice utilizator): dispozitivele pe care sunteți autentificat; puteți
închide celelalte sesiuni dacă nu le recunoașteți.

## 3. Roluri și permisiuni

*Drepturi: „Roluri”.* Fiecare rol are o matrice de permisiuni grupate pe module (vizualizare, creare, modificare,
ștergere și drepturi speciale). Bifați ce are voie rolul și salvați; modificarea este înregistrată în audit.

- Rolul **Super Administrator** are întotdeauna toate drepturile și nu poate fi modificat.
- Rolurile de sistem (cele livrate cu aplicația) pot fi ajustate, dar nu pot fi redenumite sau șterse.
- Puteți crea roluri proprii („Rol nou”); un rol poate fi șters doar dacă nu mai are utilizatori.

## 4. Jurnal de audit

*Drept: „Jurnal de audit – vizualizare”.* Lista tuturor acțiunilor importante: cine, ce, când, de la ce adresă IP.
Poate fi filtrată după utilizator, acțiune, tipul și ID-ul obiectului și perioadă. **Detalii** arată valorile
dinainte și de după modificare. **Exportă CSV** descarcă înregistrările filtrate (exportul este el însuși
înregistrat). Jurnalul nu poate fi modificat sau șters din interfață.

În jurnal apar și autentificările reușite, cele eșuate și blocările de cont.

### Blocarea la autentificare

După numărul de parole greșite stabilit în *Setări → Securitate* (implicit 5), autentificarea pentru acel cont este
blocată pentru durata stabilită (implicit 15 minute), chiar dacă apoi este introdusă parola corectă. Un utilizator
cu drept de modificare a utilizatorilor poate ridica blocarea din lista de utilizatori.

## 5. Notificările mele

Notificările primite în aplicație (solicitări noi, oferte acceptate, solicitări GDPR etc.). Le puteți marca drept
citite/necitite, șterge sau filtra pe cele necitite. Fiecare utilizator își vede doar propriile notificări.

## 6. Analytics (statistici interne)

*Drept: „Analytics – vizualizare”.* Statistici colectate pe server, fără cookie-uri, fără servicii externe și fără
date personale: afișări de pagini, vizitatori (număr anonim, zilnic), paginile de intrare, sursele solicitărilor,
campaniile (UTM) și pâlnia formular → solicitare → ofertă → ofertă acceptată. Alegeți perioada din partea de sus.
Cifrele pot fi mai mici decât cele din Google Analytics, deoarece roboții sunt excluși și nu se folosesc cookie-uri.

## 7. GDPR

### Solicitări GDPR

*Drepturi: „GDPR – vizualizare” pentru a le vedea, „GDPR – procesare” pentru a le rezolva.*

O persoană poate trimite o solicitare (acces, portabilitate, rectificare, ștergere, restricționare, opoziție) de pe
pagina publică `/gdpr/cerere`. Primește un e-mail cu un link de confirmare; după confirmare, solicitarea apare „În
lucru”, iar persoanele stabilite în *Setări → Notificări* sunt anunțate. Termenul legal este afișat în listă.

Solicitările primite pe alte căi (telefon, la sediu, prin poștă) se înregistrează cu **Solicitare nouă**.

Pașii din pagina unei solicitări:
1. **Verificarea identității** – „Trimite linkul de verificare” sau „Confirmă identitatea manual” (descrieți cum ați
   verificat). Exportul și anonimizarea sunt disponibile doar după acest pas.
2. **Asociază un client** – dacă adresa de e-mail nu a fost recunoscută automat.
3. După tipul solicitării:
   - *Acces / portabilitate*: **Generează exportul de date** creează o arhivă ZIP (JSON, HTML și PDF) cu toate datele
     persoanei. Arhiva se descarcă din pagina solicitării, este păstrată 7 zile și apoi ștearsă automat. Transmiteți-o
     persoanei pe un canal sigur.
   - *Rectificare*: **Deschide fișa clientului** și corectați datele.
   - *Ștergere*: **Anonimizează datele clientului**. Operațiunea este **ireversibilă**: numele, datele de contact,
     numerele de înmatriculare, seriile de șasiu, textele libere și fișierele atașate sunt șterse; ofertele, comenzile
     și dosarele rămân în evidență fără date de identificare. Dacă există comenzi de lucru sau dosare deschise,
     sistemul refuză; un utilizator cu drept de procesare poate forța operațiunea, cu un motiv scris.
4. **Închide solicitarea** – „Marchează ca rezolvată” sau „Respinge solicitarea”, cu descrierea modului de rezolvare.
   Opțional, persoana primește un e-mail de informare.

### Consimțăminte

Registrul tuturor acordurilor și refuzurilor (informare prelucrare, marketing, cookie-uri, termeni): data, tipul,
versiunea documentului în vigoare la acel moment și sursa. Este doar pentru consultare. Când publicați o versiune
nouă a politicii de confidențialitate, a politicii de cookie-uri sau a termenilor, actualizați versiunea în
*Setări → GDPR*.

### Retenția datelor

În *Setări → GDPR* stabiliți după câte luni sunt șterse automat: formularele marcate ca spam, formularele care nu au
devenit solicitări, conversațiile cu asistentul AI, linkurile de portal expirate, statisticile interne și jurnalul
de audit. Valoarea 0 sau câmpul gol înseamnă „se păstrează nelimitat”.

- **Simulează retenția** arată câte înregistrări ar fi șterse, fără a șterge nimic.
- **Aplică retenția acum** șterge imediat, după confirmare.
- Ștergerea automată zilnică rulează **doar dacă** bifați „Aplică automat perioadele de retenție”. Verificați
  perioadele cu responsabilul dumneavoastră GDPR înainte de a o activa.

Datele clienților, ofertele, comenzile și dosarele nu sunt șterse automat; ele se șterg doar la cerere, prin
anonimizare.
