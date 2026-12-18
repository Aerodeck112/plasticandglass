# Limitări cunoscute – versiunea 1.0.0

Stare la 18.12.2026. Lista cuprinde ce nu este implementat, ce nu a fost verificat, ce depinde de companie și ce
trebuie făcut de proprietar. Detaliile despre teste sunt în [`TEST_REPORT.md`](TEST_REPORT.md).

## 1. De făcut de proprietar, urgent

| Subiect | Ce trebuie făcut |
|---|---|
| **Fișiere ale clienților, publice pe site-ul vechi** | La audit, biblioteca media a site-ului WordPress lista public 113 fișiere încărcate prin formulare (după nume: fotografii de mașini și, foarte probabil, documente). Nu au fost descărcate și nu au fost deschise. Pe site-ul vechi trebuie restricționat accesul la `/wp-json/wp/v2/media` și la folderul de încărcări, iar fișierele mutate într-un spațiu privat. După migrare, fișierele se șterg de pe serverul vechi. Noua platformă nu atinge site-ul vechi. |
| **Cheia privată de semnare a actualizărilor** | Se livrează ca fișier separat și nu există în repository. Păstrați-o într-un loc sigur, cu o copie. Fără ea nu se mai poate semna nicio actualizare; dacă se pierde, trebuie generată o pereche nouă (`platform:keygen`) și instalată manual o versiune care conține noua cheie publică. |

## 2. Date pe care compania trebuie să le furnizeze

Câmpurile goale nu apar pe site. Se completează din **Sistem → Setări → Companie**.

| Dată | Efect cât timp lipsește |
|---|---|
| Cota de TVA (`company.vat_rate`) | Ofertele nu au o cotă implicită; se introduce pe fiecare ofertă. |
| Programul de lucru | Nu este afișat pe site și lipsește din datele structurate. |
| Codul poștal | Lipsește din adresă și din datele structurate. |
| Numărul de WhatsApp | Butonul WhatsApp nu este afișat. |
| Coordonatele geografice | Lipsesc din datele structurate pentru căutarea locală. |

De verificat de companie:

- Linkurile externe din paginile legale și din subsol (ANPC, SAL, platforma europeană de soluționare a litigiilor)
  nu au putut fi deschise din mediul de dezvoltare.
- Licența imaginilor preluate de pe site-ul vechi și marcate „terț” în `migration/legacy-site/ASSETS_INVENTORY.md`.
- Accesul la conturile externe ale site-ului vechi (Google Analytics, Search Console, Facebook Pixel, profilul
  Google Business), pentru continuitate.

## 3. Aspecte juridice

- **Paginile legale** (confidențialitate, cookie-uri, termeni) sunt scrise și publicate la cererea companiei, dar nu
  au fost verificate de un avocat. În administrare rămân marcate pentru validare juridică. Recomandăm o verificare.
- **Ștergerea automată a datelor** (`gdpr.retention_enabled`) este **oprită** implicit. Perioadele de retenție sunt
  configurate, dar se aplică automat numai după ce proprietarul activează opțiunea din Setări → GDPR. Politica de
  confidențialitate este formulată astfel încât să fie adevărată în ambele situații. Decizia aparține proprietarului.
- Ghidurile de prospectare B2B și de e-mail marketing descriu funcționarea tehnică; nu sunt consultanță juridică.
  Temeiul legal pentru fiecare contact trebuie stabilit de companie.
- Nu sunt afișate nume sau sigle de asigurători și nu există recenzii pe site. Secțiunea de recenzii rămâne ascunsă
  până când sunt introduse recenzii reale, cu sursă.

## 4. Neverificat pe găzduirea reală

- **Apache / LiteSpeed**: regulile `.htaccess` au fost scrise și recitite, dar nu au rulat niciodată pe un server
  real. Este principalul risc de verificat la instalare.
- **Variantele de instalare B și C** (`public_html` fix) sunt documentate, dar neîncercate. A fost instalată doar
  varianta cu rădăcina domeniului pe `public/`.
- **Cron**, inclusiv varianta web-cron, în condiții reale.
- **Performanța** pe domeniul real. Cifrele existente sunt de laborator, fără compresie.
- **Pachetul final** trebuie reinstalat o dată de test după ultima reconstruire.

## 5. Neimplementat

| Funcție | Stare |
|---|---|
| Notificări push pentru aplicația instalabilă (PWA) | Neimplementat. Notificările apar în panou și pe e-mail. |
| Backup pe SFTP | Neimplementat. Destinații disponibile: local, FTP, compatibil S3. |
| Logo vectorial din sursa originală | Site-ul folosește un logo vectorial (`public/img/brand/logo.svg`, `logo-dark.svg`) obținut prin vectorizare automată din imaginea JPEG de 1004 px de pe site-ul vechi. Fișierul sursă original al logoului nu a fost disponibil; dacă există, ar da un rezultat mai fidel și ar trebui să îl înlocuiască. |
| Imagini HEIC | Refuzate la încărcare; telefoanele trebuie să trimită JPG sau PNG. |
| Imagini AVIF | Codul le acceptă, dar nu au fost generate și verificate (biblioteca GD din mediul de dezvoltare nu le poate crea). |
| Mutarea programărilor prin tragere în calendar | Neimplementat. Programarea se modifică din formular. |
| Buton de trimitere individuală către un prospect B2B | Neimplementat. Ciornele se trimit prin fluxul de campanii, cu aprobare. |
| Ciornă de răspuns pentru o solicitare, salvată ca e-mail | Doar în chatul asistentului CRM; textul se copiază manual. |
| Import din CRM-ul vechi | Nu se face, conform deciziei companiei. |

## 6. Limite de funcționare

- **Kanban solicitări**: cel mult 40 de carduri pe coloană; restul se văd în tabel.
- **Linkurile de portal** pot fi folosite de mai multe ori până la expirare sau revocare. Este comportamentul
  intenționat; un link trimis mai departe dă acces până atunci.
- **Portal pe ecrane foarte înguste** (320 px): tabelul ofertei se derulează orizontal.
- **Regula de duplicat pe numărul de înmatriculare** este activă implicit: o a doua cerere pentru același număr este
  blocată 30 de zile cât timp prima este deschisă. Se poate opri din administrare.
- **Asistentul public fără AI** caută după cuvinte-cheie, iar relevanța este modestă. De exemplu, o întrebare despre
  prețul unui parbriz a primit răspunsul despre montajul la domiciliu. Calitatea depinde de baza de cunoștințe.
- **Asistenții AI** nu au făcut niciun apel către un furnizor real. Detectarea datelor personale în întrebările
  scrise liber este limitată (vezi `docs/internal/AI_GUIDE.md`, secțiunea 6). Costurile afișate sunt estimări.
- **Răspunsul operatorului în chat** ajunge la vizitator doar cât timp fereastra este deschisă.
- **E-mail**: niciun mesaj nu a fost trimis printr-un server SMTP real. Prelucrarea respingerilor prin IMAP este netestată.
- **Backup extern** pe FTP sau S3: netestat pe servere reale.
- **Actualizări**: o actualizare care schimbă bibliotecile din `vendor/` nu a fost încercată.
- **Mod întunecat** în administrare: neverificat.
- **Browsere**: verificările automate au folosit doar Chromium.

## 7. SEO

- Volumele de căutare pentru cuvintele-cheie nu sunt cunoscute; instrumentul de cercetare (Ahrefs) nu a putut fi
  accesat din mediul de dezvoltare. Strategia de conținut se bazează pe structura serviciilor, nu pe volume.
- Nicio poziție în Google nu este garantată.
- După lansare: trimiterea sitemap-ului în Search Console și verificarea redirecturilor 301 pe domeniul real.

## 8. Notă despre istoricul repository-ului

Într-un commit intermediar a intrat din greșeală fișierul `storage-state.tmp.json`, generat de testele din browser.
Conținea doar cookie-uri de sesiune ale aplicației locale de test, criptate cu o cheie care există numai în mediul
de dezvoltare. Fișierul a fost eliminat. Nu conține date reale și nu poate fi folosit pe o instalare reală, dar
rămâne în istoricul Git.

## Comportamente de reținut (adăugate la ultimele remedieri)

- **Autentificare în timpul mentenanței:** pagina `/admin/login` rămâne accesibilă în timpul unei actualizări, pentru ca
  operatorul să poată relua procesul; restul site-ului răspunde 503. Nu a fost încercat în browser un caz real de
  actualizare întreruptă, nici pasul de autentificare în doi pași în acest mod.
- **Sesiuni pe fișiere:** instalatorul configurează sesiunile pe fișiere; în acest mod lista „Sesiuni active” din panou
  nu este disponibilă.
- **Limite de accesare:** portalul permite 120 de cereri/minut per client autentificat și 30/minut per IP la
  autentificare. Valorile sunt în `config/platform.php`, fără ecran de setări.
- **Jurnalul cron:** fiecare rulare apare o singură dată; rulările reușite ale sarcinilor de la fiecare minut se șterg după 48 de ore.

