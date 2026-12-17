# Manual de utilizare CRM – pentru angajați

Acest manual descrie lucrul de zi cu zi în panoul de administrare (`/admin`): solicitări, clienți, oferte, programări,
lucrări și dosare de daună. Vedeți doar meniurile pentru care aveți drepturi; dacă o acțiune lipsește, cereți
administratorului dreptul corespunzător.

## 1. Panoul de control

Prima pagină după autentificare. Sus alegeți **perioada** (azi, 7 zile, 30 de zile, luna, trimestrul, anul).

- **Indicatori**: lead-uri noi, cereri de ofertă, solicitări în așteptare (necontactate încă), rata de conversie
  (câștigate din totalul celor închise), programări azi / săptămâna aceasta, oferte trimise și acceptate (cu valoare),
  lucrări în desfășurare / finalizate, dosare de daună deschise, clienți activi, prospecte B2B, sarcinile dumneavoastră.
- **Surse de trafic**: de unde vin solicitările (sursa UTM sau sursa solicitării).
- **Performanța comercială**: valoarea ofertelor acceptate pe ultimele 12 luni.
- **Activitatea angajaților** (doar pentru manageri) și **Sarcinile mele** (cele întârziate sunt marcate cu roșu).

## 2. Solicitări (lead-uri)

**CRM → Lead-uri** – lista solicitărilor cu filtre (etapă, tip, sursă, responsabil, prioritate, „Necontactate”, „Neatribuite”,
perioadă). Din listă puteți:

- exporta rezultatele filtrate în CSV („Export CSV”);
- selecta mai multe solicitări și **atribui un responsabil** (necesită dreptul de atribuire).

**CRM → Pipeline (Kanban)** – fiecare coloană este o etapă.

- Trageți cardul de mânerul din stânga (⋮⋮) în altă coloană; funcționează și pe telefon. Alternativ folosiți lista
  „Mută în…” de pe card.
- La mutarea în **Pierdut** vi se cere obligatoriu motivul.
- Filtrul „Responsabil” arată toate solicitările, doar pe ale dumneavoastră sau pe cele nealocate.

**Pagina unei solicitări** conține datele clientului, sursa (inclusiv UTM), fotografiile și documentele, comunicările,
notele, sarcinile și istoricul. Acțiuni:

| Acțiune | Ce face |
|---|---|
| Mută în etapa | schimbă etapa (se păstrează în istoric) |
| Marchează contactat | scoate solicitarea din lista „în așteptare” |
| Atribuie | schimbă responsabilul (acesta primește o notificare) |
| Convertește în client | creează fișa de client sau leagă solicitarea de clientul existent cu același e-mail / telefon |
| Creează → ofertă / programare / dosar de daună / lucrare | deschide documentul nou, deja legat de solicitare |

**Fotografii și documente**: alegeți categoria, apoi „Alege fișiere” sau, de pe telefon, **„Fotografiază”** (deschide
direct camera). Se acceptă imagini și PDF/documente uzuale, maximum 15 MB pe fișier. Fișierele sunt private: se pot
deschide doar de utilizatorii autentificați care au drept pe solicitarea respectivă.

**Comunicări**: „Înregistrează comunicare” (telefon, WhatsApp, la sediu…) sau **„Trimite e-mail clientului”** – mesajul
pleacă din aplicație și rămâne în istoric.

## 3. Clienți și autovehicule

**CRM → Clienți** – persoane fizice sau firme (pentru firme: denumire, CUI, Nr. Reg. Com.). Pagina clientului are file
pentru autovehicule, solicitări, oferte, lucrări, dosare, comunicări, documente și:

- **Acces portal** – „Generează link de acces” creează un link personal pentru client. **Linkul se afișează o singură
  dată** – copiați-l imediat și trimiteți-l clientului. Îl puteți revoca oricând.
- **GDPR – informații rapide** – acordul de marketing, dovezile de consimțământ și cererile GDPR ale clientului.

**CRM → Autovehicule** – numărul de înmatriculare se salvează automat fără spații (ex. `B123ABC`). Seria de șasiu (VIN)
trebuie să aibă exact 17 caractere, fără literele I, O, Q, și nu poate exista de două ori. Fila „Istoric intervenții”
arată toate lucrările pe acel autovehicul.

## 4. Oferte

**CRM → Oferte → Ofertă nouă** (sau „Creează → ofertă” dintr-o solicitare).

1. Alegeți clientul și autovehiculul, termenul de valabilitate.
2. Adăugați **pozițiile**: tip, descriere, cantitate, preț unitar fără TVA, discount pe poziție și, dacă diferă, cota
   de TVA a poziției.
3. La „Totaluri” completați **cota de TVA a ofertei** și, opțional, un discount global. Totalul se recalculează pe loc.

> **TVA**: aplicația nu presupune nicio cotă. Dacă în Setări → Companie nu este configurată cota implicită, apare un
> avertisment și trebuie să alegeți cota explicit; fără cotă oferta nu poate fi salvată sau trimisă.

> **Discount**: dacă discountul depășește pragul stabilit de administrator, oferta poate fi salvată și trimisă doar de
> un utilizator cu drept de aprobare a discounturilor.

Din pagina ofertei:

- **Trimite clientului** – clientul primește e-mail cu PDF-ul și un link securizat unde poate vedea oferta și o poate
  **accepta sau refuza online**. La retrimitere, linkul vechi nu mai funcționează.
- **PDF** / **Generează și arhivează PDF**.
- **Marchează acceptată** – când clientul a acceptat prin telefon sau la sediu.
- **Transformă în lucrare** – disponibil pentru ofertele acceptate; pozițiile se copiază în lucrare.
- **Anulează oferta**.

Dacă modificați o ofertă deja trimisă, se creează o **versiune nouă**; versiunile anterioare rămân în fila „Versiuni”.
Ofertele trimise expiră automat după data de valabilitate. Ofertele acceptate, refuzate sau anulate nu mai pot fi modificate.

## 5. Programări

**CRM → Programări** (listă) și **CRM → Calendar** (zi / săptămână / lună).

- În calendar: clic pe un interval liber = programare nouă; clic pe o programare = modificare. Culorile pot fi după
  responsabil, departament sau resursă (elevator, cabină de vopsit…).
- **Suprapuneri**: dacă același responsabil sau aceeași resursă are deja o programare în interval, salvarea este
  blocată cu un avertisment. Doar utilizatorii cu drept de ștergere a programărilor (manageri, recepție) pot bifa
  „Salvează chiar dacă există suprapuneri”.
- **Reamintiri**: clientul primește automat un e-mail (dacă are adresă), iar responsabilul o notificare, cu intervalul
  ales la „Reamintire”.

## 6. Lucrări (comenzi de lucru)

**CRM → Lucrări**. Adăugați pozițiile (manoperă, materiale); costurile se calculează automat. Bifați „Efectuat” pe
măsură ce operațiunile sunt gata – se reține cine și când. „Schimbă starea” păstrează istoricul stărilor, iar
„Fișă de intervenție (PDF)” generează documentul pentru atelier. Notele interne nu sunt niciodată vizibile clientului.

## 7. Dosare de daună

**Daune → Dosare de daună**.

- La creare alegeți tipul asigurării (RCA / CASCO / altul), asigurătorul, numărul de dosar, data evenimentului.
- **Dosare duplicate**: dacă există deja un dosar pentru același autovehicul și aceeași dată sau cu același număr de
  dosar la asigurător, primiți un avertisment cu lista lor. Salvarea continuă doar după ce bifați explicit că este un
  dosar distinct.
- **Documente**: lista de verificare arată documentele obligatorii pentru tipul de asigurare și care lipsesc.
  Încărcați fiecare document la categoria lui (de pe telefon puteți fotografia direct).
- **Schimbă starea**: nou → documente în așteptare → depus → constatare → deviz trimis → aprobat / parțial aprobat /
  respins → în reparație → finalizat → închis. Fiecare schimbare rămâne în istoric.
- **Termen**: responsabilul este notificat când termenul se apropie sau este depășit.
- **Date din talon**: „Extrage date din talon” pregătește o fișă de validare pentru imaginea talonului. Dacă
  extragerea automată (AI) este configurată, imaginea se trimite furnizorului **doar după confirmarea dumneavoastră**.
  Datele propuse nu se aplică niciodată singure: le verificați, le corectați și apăsați „Validează și aplică”.
- **Creează deviz (ofertă)** și **Export dosar (ZIP)** – arhiva conține rezumatul PDF și toate documentele; exportul
  necesită un drept special și este înregistrat în jurnal.

Decizia de acceptare a unui dosar aparține exclusiv asigurătorului; nu promiteți clienților aprobarea.

## 8. Sarcini și notificări

- **CRM → Sarcinile mele** – toate sarcinile alocate dumneavoastră; filtrați deschise / întârziate / finalizate,
  marcați „Finalizează”, creați sarcini noi (și pentru colegi).
- Primiți notificări (clopoțelul din dreapta sus) pentru: solicitări noi, solicitări / dosare / sarcini care vă sunt
  atribuite, oferte acceptate sau refuzate de client, reamintiri de programări și termene de dosare.

## 9. Căutare rapidă

Câmpul de căutare din bara de sus găsește solicitări, clienți, autovehicule (și după numărul de înmatriculare scris cu
spații), oferte, lucrări și dosare – doar în modulele la care aveți acces.

## 10. Pentru administratori

- **CRM → Etape pipeline**: adăugare, reordonare, culori, etapele de „câștigat” / „pierdut”. O etapă care are
  solicitări poate fi ștearsă doar mutându-le în altă etapă.
- **Daune → Asigurători** și **Documente necesare** (ce documente sunt obligatorii pe tip de asigurare).
- **Sistem → Setări → CRM**: pragul de discount, valabilitatea implicită a ofertelor, durata implicită și reamintirea
  programărilor, alerta de termen la dosare.
- **Sistem → Tokenuri API**: tokenuri pentru integrarea cu alte aplicații (vezi `docs/API_DOCUMENTATION.md`).
