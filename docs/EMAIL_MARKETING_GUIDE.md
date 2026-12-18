# Ghid – E-mail marketing

Modul: **Creștere → Campanii e-mail / Liste / Contacte / Șabloane / Listă de excludere / Setări e-mail marketing**.

> Acest ghid descrie funcționarea tehnică și o listă de verificare. **Nu reprezintă consultanță juridică.**
> Regulile privind acordul și temeiul legal trebuie validate de companie (responsabil GDPR / avocat) înainte de prima campanie.

## 1. Principii aplicate de sistem

- O campanie nu pleacă niciodată fără **aprobare explicită**: autorul o redactează, un utilizator cu `email_marketing.approve` o aprobă într-un pas separat, un utilizator cu `email_marketing.send` o pornește sau o programează. Opțional (Setări → „Aprobarea trebuie dată de altă persoană decât autorul”) aprobarea de către autor este refuzată.
- Conținutul generat cu AI este doar o ciornă completată în formular; trece prin același flux.
- Primesc mesajul numai contactele **abonate**, cu **temei legal documentat**, care **nu** sunt pe lista de excludere. Verificarea se repetă chiar înainte de trimiterea fiecărui mesaj, deci o dezabonare făcută în timpul campaniei este respectată.
- Fiecare contact exclus este înregistrat cu motivul (vizibil la campanie → Destinatari).
- Dezabonările, respingerile definitive și reclamațiile sunt definitive: nu pot fi anulate din panou.
- Campaniile folosesc exclusiv mailer-ul `marketing`; mesajele tranzacționale (oferte, confirmări) folosesc mailer-ul `transactional`. Codul refuză trimiterea unei campanii prin alt mailer.

## 2. Configurare inițială

1. **Sistem → Setări → E-mail**: adresa și numele expeditorului de marketing și, recomandat, un cont SMTP separat pentru marketing (`mail.marketing_*`).
2. **DNS**: configurați SPF, DKIM și DMARC pentru domeniul expeditorului. Verificare: campanie → „Mai multe” → „Verifică SPF / DKIM / DMARC”.
3. **Sistem → Setări → Companie**: denumirea și adresa companiei – apar în subsolul fiecărui mesaj (identitatea expeditorului este obligatorie). Lista de verificări blochează trimiterea dacă lipsesc.
4. **Creștere → Setări e-mail marketing**: ritmul de trimitere (implicit 10/minut, 100/oră, loturi de 10). Întrebați furnizorul de găzduire care este limita orară și rămâneți sub ea.
5. Cron: același `schedule:run` la fiecare minut (pornește campaniile programate, trimite loturile, verifică respingerile).

## 3. Liste și contacte

- **Liste**: grupuri de contacte (newsletter, clienți, B2B, personalizată).
- **Contact nou**: adresă, temei legal și **sursa temeiului** (obligatorie). Un contact „În așteptare” nu primește mesaje.
- **Import CSV** (coloane: `email`, `nume`, `companie`, `localitate`): temeiul legal, sursa lui și confirmarea sunt obligatorii pentru întregul fișier. Contactele existente nu sunt reabonate; adresele de pe lista de excludere nu sunt importate; pentru temeiul „interes legitim B2B” adresele nominale sunt refuzate.
- **Istoric**: pentru fiecare contact, toate campaniile în care a fost inclus și ce s-a întâmplat.
- **Segment** (la campanie): public (clienți / prospecte), tip client, are vehicul, are lucrări, localități, domenii și scor minim pentru prospecte, etichete, temei. Numărul de destinatari se actualizează pe loc.

Temeiuri disponibile: *acord* (consimțământ), *client existent* (produse/servicii similare), *interes legitim B2B* (doar adrese generale de companie), *fără temei* (nu primește nimic).

## 4. Șabloane și conținut

- Conținutul este HTML simplu cu variabile între acolade duble: `{{prenume}}`, `{{nume}}`, `{{companie}}`, `{{email}}`, `{{localitate}}`, `{{expeditor}}`, `{{link_dezabonare}}`, `{{an}}`. Variabilele necunoscute sunt refuzate la salvare. Conținutul **nu** este interpretat ca Blade/PHP; scripturile și formularele sunt eliminate.
- Macheta comună (`resources/views/emails/marketing/layout.blade.php`) adaugă automat datele expeditorului, motivul primirii mesajului și linkul de dezabonare.
- **Previzualizare** (desktop / mobil) și **Trimite-mi un test** (doar către adresa utilizatorului conectat, cu date de exemplu, fără urmărire).

## 5. Fluxul unei campanii

`ciornă → în așteptarea aprobării → aprobată → programată → în curs de trimitere → trimisă` (+ `în pauză`, `anulată`).

| Pas | Permisiune |
|---|---|
| Creare / editare (doar în ciornă), trimitere la aprobare, anulare, readucere în ciornă | `email_marketing.create` / `email_marketing.update` |
| Aprobare / respingere | `email_marketing.approve` |
| Pornire, programare, pauză, reluare, reîncercarea trimiterilor eșuate | `email_marketing.send` |

Readucerea în ciornă șterge aprobarea. **Verificările înaintea trimiterii** (subiect și conținut, link de dezabonare prezent în HTML, text și antete, identitatea expeditorului, adresa expeditorului, cel puțin un destinatar eligibil, opțional DNS) blochează pornirea dacă un element esențial lipsește.

## 6. Trimitere

- Loturi mici la fiecare minut, cu limite pe minut și pe oră; se poate relua după o întrerupere a serverului.
- **Cel mult o dată**: fiecare destinatar este marcat înainte de trimitere, deci o repornire nu poate trimite același mesaj de două ori. Consecință: dacă serverul cade exact în timpul unei trimiteri, acel mesaj poate rămâne netrimis; trimiterile eșuate (eroare SMTP) pot fi repuse în coadă manual.
- Antete `List-Unsubscribe` și `List-Unsubscribe-Post: List-Unsubscribe=One-Click` (RFC 8058) în fiecare mesaj.

## 7. Dezabonare, respingeri, reclamații

- **Linkul de dezabonare** deschide o pagină de confirmare (`/dezabonare/{token}`); butonul „un clic” al programelor de e-mail funcționează fără confirmare. Tokenul este unic pe contact.
- **Respingeri (bounce)**: (a) eroarea definitivă raportată direct de serverul SMTP; (b) import manual: Listă de excludere → Importă → „Respingeri definitive”; (c) webhook semnat (mai jos); (d) căsuță IMAP – doar dacă extensia PHP `imap` există pe server. O respingere definitivă exclude adresa; cele temporare, după pragul configurat (implicit 3).
- **Reclamații de spam**: import manual sau webhook; adresa este exclusă definitiv.
- **Listă de excludere**: comparare fără majuscule/minuscule. Intrările provenite din dezabonări, respingeri, reclamații sau „nu contacta” nu pot fi șterse din panou; doar o intrare adăugată manual din greșeală, de către un utilizator cu `email_marketing.delete`.

### Webhook pentru evenimente
`POST /webhooks/email-events`, antet `X-Signature: sha256=<HMAC-SHA256 al corpului brut, cu secretul din Setări>`. Corp JSON:

```json
{"events": [
  {"type": "bounce", "email": "adresa@exemplu.ro", "hard": true, "reason": "550 user unknown"},
  {"type": "complaint", "email": "alta@exemplu.ro"},
  {"type": "unsubscribe", "email": "a-treia@exemplu.ro"}
]}
```
Fără secret configurat (minimum 16 caractere) sau cu semnătură greșită, cererea este refuzată. Furnizorii de e-mail au formate proprii: este nevoie de un mic adaptor (sau de un serviciu intermediar) care să transforme notificarea lor în formatul de mai sus.

## 8. Statistici

Pe campanie: trimise, în coadă, excluse (pe motive), eșuate, respinse, deschideri, clickuri, dezabonări și evoluția pe zile. Deschiderile sunt orientative (programele de e-mail blochează sau preîncarcă imaginile). Clickurile trec printr-o redirecționare semnată care acceptă doar linkurile existente în mesaj. Urmărirea poate fi oprită din setări. Către platformele de analiză nu se trimite nicio dată personală.

## 9. Alt furnizor de e-mail

Trimiterea folosește mailer-ul Laravel `marketing`. Orice furnizor cu SMTP funcționează completând datele SMTP de marketing în Setări → E-mail. Un transport prin API (Laravel suportă mai mulți furnizori) se poate adăuga ca mailer `marketing` în `config/mail.php` fără modificări în modul; notificările de respingere ale furnizorului se leagă prin webhook-ul de mai sus.

## 10. Listă de verificare juridică (de validat de companie)

- [ ] **Legea 506/2004, art. 12**: comunicările comerciale prin e-mail cer acordul prealabil expres al destinatarului. Excepție: clienți de la care adresa a fost obținută cu ocazia unei vânzări, pentru produse/servicii **similare**, dacă li s-a oferit clar posibilitatea de a refuza la colectare și la fiecare mesaj.
- [ ] **GDPR**: temei documentat pentru fiecare contact (câmpurile „Temei legal” și „Sursa temeiului”); dovada acordului păstrată (formular, dată, text); informare în politica de confidențialitate; drepturile de acces, ștergere și opoziție tratate la cerere.
- [ ] **Interes legitim B2B**: folosit doar după o evaluare scrisă (LIA) validată juridic și numai pentru adrese generale de companie. O adresă găsită pe un site nu reprezintă acord.
- [ ] **Identitatea expeditorului** și adresa poștală valide în subsol (Setări → Companie).
- [ ] **Dezabonare** gratuită, simplă și respectată imediat – verificați linkul la fiecare campanie cu „Trimite-mi un test”.
- [ ] **Conținut corect**: fără promisiuni sau garanții care nu pot fi susținute; prețurile și reducerile doar dacă sunt reale și actuale.
- [ ] **Liste cumpărate sau preluate de la terți: nu se importă.**
- [ ] **Păstrare**: stabiliți cât timp păstrați contactele inactive și dezabonate (lista de excludere trebuie păstrată pentru a putea respecta opoziția).

## 11. Chei de configurare (grupul `email_marketing`)

`per_minute` (10), `per_hour` (100), `batch_size` (10), `track_opens`, `track_clicks`, `soft_bounce_threshold` (3), `four_eyes` (fals), `webhook_secret` (criptat), `imap_host`, `imap_port` (993), `imap_username`, `imap_password` (criptat), `imap_folder` (INBOX).

## 12. Limitări cunoscute

- Verificarea automată a căsuței de respingeri prin IMAP depinde de extensia PHP `imap` și nu a putut fi testată complet în mediul de dezvoltare (extensia lipsește); analiza mesajelor de respingere este testată separat.
- Nu există teste A/B, automatizări în mai mulți pași (secvențe) sau editor vizual „drag and drop”.
- Segmentele sunt calculate la pornirea campaniei; contactele adăugate ulterior în listă nu sunt incluse.
