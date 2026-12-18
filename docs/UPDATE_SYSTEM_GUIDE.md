# Sistemul de actualizare (pachete ZIP semnate)

Admin → Sistem → **Actualizări** (`updates.view` pentru vizualizare, `updates.install` pentru orice modificare – implicit doar Super Administrator).
Versiunea instalată apare în subsolul panoului de administrare.

## Pentru operator

1. Înainte de o actualizare importantă: Actualizări → „Activează rollback-ul de urgență” și **notați codul** afișat (o singură dată).
2. „Încarcă pachet de actualizare” → fișierul `plasticandglass-update-X-to-Y.zip` (max. 12 MB din browser). Pachetele mai mari se copiază
   cu File Manager/FTP în `storage/app/private/updates/incoming/` și apar în pagină cu butonul „Verifică pachetul”.
3. Pachetul este doar **verificat**: semnătură digitală, sume de control, compatibilitate de versiune, PHP și extensii. Vedeți rezumatul
   (fișiere modificate/noi/eliminate, dacă există modificări ale bazei de date, jurnalul versiunii).
4. „Instalează actualizarea” → confirmați. Pași (o cerere scurtă pentru fiecare, cu bară de progres):
   copie de siguranță a bazei de date → extragere și verificare → instantaneu al fișierelor ce vor fi înlocuite → mod mentenanță →
   înlocuire fișiere → golire cache-uri → migrarea bazei de date → date de bază → verificări de sănătate → finalizare.
5. Nu închideți pagina. Dacă ați închis-o sau conexiunea s-a întrerupt, redeschideți „Actualizări”: procesul continuă de unde a rămas.
6. Dacă un pas eșuează după ce s-a modificat ceva, **rollback-ul pornește automat**: fișierele și baza de date revin la starea dinaintea
   actualizării, iar site-ul iese din mentenanță. Rezultatul apare în „Istoric actualizări”.
7. După verificare, dezactivați rollback-ul de urgență.

### Dacă sunteți deconectat în timpul actualizării
În timpul actualizării site-ul este în mentenanță (vizitatorii văd pagina „503”). Dacă sesiunea se pierde între timp (de exemplu
sesiunile sunt ținute în baza de date – `SESSION_DRIVER=database` – și un rollback a restaurat-o, sau a expirat sesiunea), pagina
afișează „Sesiunea a expirat”. Procedură:

1. Deschideți `https://domeniu/admin/login`. Pagina de autentificare rămâne accesibilă în mentenanță (inclusiv pasul de
   autentificare în doi pași); restul site-ului și al panoului rămân pe „503”.
2. Autentificați-vă cu un cont care are permisiunea `updates.install` sau `backups.restore` (implicit Super Administrator). La
   autentificare browserul primește cookie-ul de ocolire a mentenanței (înregistrat în jurnalul de audit ca
   `maintenance.operator_signed_in`). Conturile fără aceste permisiuni se pot autentifica, dar văd în continuare pagina „503”.
3. Deschideți Sistem → **Actualizări** (`/admin/platform/updates`): procesul continuă de unde a rămas.

Detalii tehnice: excepția este limitată la `GET admin/login`, scriptul Livewire al paginii și cererile Livewire ale componentei de
autentificare (`App\Http\Middleware\PreventRequestsDuringMaintenance`); limitele de încercări de autentificare se aplică neschimbat.
Instalările noi folosesc `SESSION_DRIVER=file` (scris de instalator și în `.env.example`), deci un rollback al bazei de date nu
deconectează operatorul. Cu sesiuni pe fișiere, lista „Sesiuni active” din panou nu este disponibilă.

### Rollback manual
„Rollback la versiunea anterioară” (tastați `ROLLBACK`) anulează ultima actualizare încheiată, cât timp instantaneul ei mai există
(se păstrează ultimele 2). Puteți alege dacă se restaurează și baza de date; în acest caz se face întâi o copie „pre-rollback”.

### Rollback de urgență (panoul nu mai pornește)
1. Deschideți `https://domeniu/emergency-rollback.php`. Scriptul este **dezactivat implicit** (răspunde „404”) și funcționează doar dacă
   există fișierul `storage/app/emergency-rollback.token`.
2. Dacă nu l-ați activat din panou, creați cu File Manager fișierul `storage/app/emergency-rollback.token` conținând un cod ales de
   dvs. (o linie, minimum 20 de caractere).
3. Introduceți codul și cuvântul `ROLLBACK`. Codul este de unică folosință: fișierul este șters înainte de orice modificare, iar după
   5 coduri greșite scriptul se dezactivează.
4. Scriptul nu pornește aplicația: readuce fișierele din instantaneu, restaurează exportul bazei de date făcut înaintea actualizării
   (dacă actualizarea ajunsese la baza de date), șterge cache-urile și scoate site-ul din mentenanță.

### Mesaje de respingere

| Mesaj | Semnificație |
|---|---|
| „Pachetul nu este semnat” / „Semnătura … este invalidă” | fișierul nu provine de la producător sau a fost modificat/corupt la transfer |
| „Sumă de control SHA-256 diferită” | un fișier din pachet a fost alterat |
| „nu este mai nouă decât versiunea instalată” | pachet vechi sau deja instalat |
| „poate fi aplicat doar peste versiunea …” | instalați întâi actualizările intermediare |
| „Cale interzisă în pachet” | pachetul încearcă să scrie în afara zonelor permise – nu îl folosiți |

## Ce nu poate atinge niciodată o actualizare

`.env`, `storage/**` (fișiere încărcate, backup-uri, jurnale, `installed.lock`), `bootstrap/cache`, `public/storage`, `public/uploads`,
`public/.htaccess`, `public/app-path.php`, baza de date SQLite, orice fișier ascuns. Lista este în `config/platform.php` (`update.*`) și
este aplicată atât manifestului, cât și fiecărei intrări din arhivă (protecție „Zip Slip”, legături simbolice, bombe ZIP).

## Pentru producător (construirea pachetelor)

### Cheia de semnare
```
php artisan platform:keygen --out=/cale/în/afara/proiectului
```
Rezultă `update-signing.key` (SECRETĂ – nu intră niciodată în depozit sau pe server) și `update-signing.pub`. Cheia publică (base64) se
pune în `config/platform.php` → `update_public_key` (sau `PLATFORM_UPDATE_PUBLIC_KEY` în `.env`) **înainte** de a construi arhiva de
instalare livrată clientului. Algoritm: Ed25519, semnătură detașată (`manifest.sig`) peste octeții exacți ai `manifest.json`.

Dacă cheia privată se pierde: generați o pereche nouă și livrați noua cheie publică printr-o reinstalare a fișierelor sau prin
editarea `.env` pe server; pachetele semnate cu cheia veche rămân valide doar pentru instalările care o au încă fixată.

### Pachetul complet
```
npm ci && npm run build
php artisan platform:package
```
→ `dist/plasticandglass-v<versiune>.zip` + `dist/plasticandglass-v<versiune>.files.json` (indexul versiunii – **păstrați-l**, din el se
calculează diferențele pentru actualizări). Comanda eșuează clar dacă `public/build` lipsește. `vendor/` de producție se instalează
într-o copie de lucru (proiectul nu este atins); directoarele `.git`/`.github` din pachete sunt eliminate.

### Pachetul de actualizare
1. Creșteți `version` în `config/platform.php` și adăugați secțiunea `## [X.Y.Z]` în `CHANGELOG.md`.
2. `php artisan platform:package --update --from=1.0.0 --sign-key=/cale/update-signing.key`
   → `dist/plasticandglass-update-1.0.0-to-X.Y.Z.zip` (doar fișierele modificate + lista celor eliminate).
3. `--min-from=` permite aplicarea peste mai multe versiuni vechi; fără indexul versiunii `--from` pachetul conține toate fișierele și nicio ștergere.
4. Cu `--skip-composer` (teste) directorul `vendor/` este ignorat complet (nici adăugiri, nici ștergeri).

Structura: `manifest.json` (format, name, type=update, version, min_from_version, requires, files{sha256,size}, removed, migrations,
changelog), `manifest.sig`, `payload/**`.

Linie de comandă pe server (dacă există Terminal): `php artisan platform:update stage <zip>`, `confirm <id>`, `step <id>` (repetat), `rollback`.

## Ce a fost testat

- Automat: semnătură lipsă/greșită/alt semnatar, manifest modificat după semnare, fișier alterat (aceeași și altă dimensiune), fișier
  strecurat, fișier lipsă, 21 de căi interzise (inclusiv traversare, backslash, majuscule), reguli semver și de compatibilitate, permisiuni.
- Manual, într-o instalare reală din ZIP pe MariaDB 10.11 (interfața web, cu Playwright):
  1.0.0 → 1.0.1 semnat (fișier nou, fișiere modificate, migrare nouă) – reușit, date și fișiere media neschimbate; inclusiv reluarea
  după o întrerupere în mijlocul actualizării;
  1.0.1 → 1.0.2 cu migrare defectă (creează un tabel, șterge rânduri, șterge o coloană, apoi aruncă o eroare) – **rollback automat**:
  1217 fișiere restaurate, 2 fișiere noi eliminate, baza de date identică (`CHECKSUM TABLE`) cu cea dinaintea actualizării;
  rollback de urgență (`emergency-rollback.php`): cod greșit refuzat, cod corect → versiunea 1.0.0 readusă, cod inutilizabil a doua oară.
- Netestat: aplicarea unei actualizări care modifică `vendor/` (pachet construit cu Composer) și varianta B de amplasare (`public_html` separat).
