# Instalare pe găzduire cPanel (pas cu pas)

Ghid pentru o persoană fără cunoștințe de programare. Nu aveți nevoie de SSH, Node sau Composer: arhiva
`plasticandglass-v<versiune>.zip` conține tot ce trebuie.

## 0. Ce vă trebuie

- cont cPanel cu **PHP 8.3** (cPanel → „Select PHP Version” / „MultiPHP Manager”) și extensiile: `pdo_mysql`, `mbstring`,
  `openssl`, `fileinfo`, `gd`, `zip`, `curl`, `intl`, `sodium`, `xml`, `ctype`, `tokenizer`, `json`;
- o bază de date **MySQL 5.7+ / MariaDB 10.4+** și un utilizator cu toate drepturile pe ea (cPanel → „MySQL Databases”);
- certificat SSL activ pe domeniu (cPanel → „SSL/TLS Status”);
- arhiva de instalare (circa 90 MB).

## 1. Alegeți varianta de amplasare

| Varianta | Când | Ce faceți |
|---|---|---|
| **A (recomandată)** | puteți schimba „Document Root” al domeniului (domeniu adițional / subdomeniu) | dezarhivați în `~/plasticandglass/` și setați Document Root la `plasticandglass/public` |
| **B** | domeniul principal folosește obligatoriu `public_html` | aplicația stă în `~/plasticandglass-app/` (în afara `public_html`), iar în `public_html` copiați doar conținutul directorului `public/` |
| **C** | nu puteți crea directoare în afara `public_html` | dezarhivați tot proiectul direct în `public_html`; fișierul `.htaccess` din rădăcină trimite totul către `public/` și blochează restul |

### Varianta A
1. File Manager → încărcați ZIP-ul în directorul „home” → „Extract”. Rezultă directorul `plasticandglass`.
2. cPanel → „Domains” → la domeniul dorit setați **Document Root** = `plasticandglass/public`.

### Varianta B
1. Dezarhivați ZIP-ul în „home” și redenumiți directorul în `plasticandglass-app`.
2. Copiați **conținutul** directorului `plasticandglass-app/public/` (inclusiv fișierul ascuns `.htaccess` – activați „Show Hidden Files”)
   în `public_html/`. Nu copiați directorul `storage` dacă există acolo.
3. Aplicația este găsită automat dacă se numește `plasticandglass-app` și este lângă `public_html`. Pentru alt nume/loc, creați
   fișierul `public_html/app-path.php` cu conținutul:
   ```php
   <?php
   return '/home/UTILIZATOR/numele-directorului-aplicatiei';
   ```
4. Dacă aveți „Terminal” în cPanel, pașii 2–3 se fac cu o singură comandă:
   `php ~/plasticandglass-app/scripts/prepare-public-html.php ~/public_html`
5. După fiecare **actualizare** care modifică fișiere din `public/`, aplicația le scrie direct în `public_html` (calea este reținută la instalare).

### Varianta C
1. Dezarhivați ZIP-ul și mutați **conținutul** directorului `plasticandglass` direct în `public_html` (inclusiv `.htaccess` și `.env.example`).
2. Nu este nevoie de altceva: `.htaccess` din rădăcină face restul. Necesită `mod_rewrite` (prezent pe orice cPanel); fără el accesul este blocat complet.

## 2. Porniți programul de instalare

Deschideți `https://domeniul-dvs.ro`. La prima cerere aplicația își creează singură fișierul `.env` (cheie de criptare nouă,
mod producție, depanare dezactivată) și vă trimite la `/install`.

Dacă apare o pagină simplă cu un mesaj de eroare:

| Mesaj | Rezolvare |
|---|---|
| „Versiune PHP prea veche” | selectați PHP 8.3 pentru domeniu |
| „Fișierele aplicației sunt incomplete” | dezarhivarea a fost întreruptă – ștergeți și dezarhivați din nou |
| „Directoare fără drept de scriere” | File Manager → `storage` și `bootstrap/cache` → Permissions 755 (recursiv) |
| „Fișierul de configurare nu poate fi creat” | copiați manual `.env.example` ca `.env` în directorul aplicației |
| „Aplicația nu a fost găsită” (varianta B) | creați `app-path.php` ca la pasul B.3 |

### Codul de instalare
Programul cere un cod aflat în fișierul `storage/app/install-token.txt` din directorul aplicației (File Manager → clic dreapta → „View”).
Astfel doar cine are acces la fișierele contului poate instala. După 5 coduri greșite urmează o pauză de un minut.

### Pașii
1. **Cerințe server** – tot ce este marcat cu roșu trebuie rezolvat (de regulă o extensie PHP de bifat în „Select PHP Version”).
2. **Bază de date** – gazdă (de obicei `localhost`), numele bazei, utilizatorul și parola create în cPanel (au forma `cont_nume`).
   Conexiunea este testată pe loc; mesajele explică ce este greșit.
3. **Adresă și fus orar** – adresa completă cu `https://`; lăsați bifat „Importă conținutul inițial” (paginile, serviciile, paginile legale).
4. **Administrator** – contul principal (rol Super Administrator); parolă de minimum 12 caractere, cu litere mari, mici și cifre.
5. **E-mail (SMTP)** – opțional; puteți trimite un mesaj de test sau sări peste pas și configura ulterior din Admin → Sistem → Setări.
6. **Instalare** – rulează singură, în pași scurți (configurare, tabele, date de bază, administrator, setări, conținut, fișiere publice,
   optimizare). Dacă un pas eșuează, corectați cauza afișată și apăsați „Reîncearcă pasul”: pașii încheiați nu se repetă.
7. **Cron** – vedeți secțiunea următoare.
8. **Verificare finală** – apoi „Finalizează și blochează instalarea”. Din acest moment orice adresă `/install` răspunde „404”.

## 3. Cron (obligatoriu)

Cron-ul trimite e-mailurile, rulează copiile de siguranță automate și sarcinile programate. cPanel → „Cron Jobs” → „Once Per Minute” și
comanda afișată de programul de instalare, de forma:

```
* * * * * /usr/local/bin/php /home/UTILIZATOR/plasticandglass/artisan schedule:run >/dev/null 2>&1
```

- Dacă găzduirea are funcția `proc_open` dezactivată (pasul 1 o arată), folosiți în loc: `… artisan platform:cron`.
- Dacă nu aveți deloc „Cron Jobs”, folosiți un serviciu extern de tip „web cron” care deschide o dată pe minut adresa secretă
  `https://domeniu/cron/<cod>` afișată la pasul 7 (se poate regenera din Admin → Sistem → Stare sistem).
- Verificare: Admin → Sistem → **Stare sistem** → „Cron activ” devine OK în 1–2 minute.

## 4. După instalare

1. Autentificați-vă la `https://domeniu/admin`.
2. Sistem → **Backup**: setați parola de criptare, activați backupul zilnic și, ideal, o destinație externă (vedeți `BACKUP_RESTORE_GUIDE.md`).
3. Sistem → Setări: date firmă, e-mail, securitate (autentificare în doi pași).
4. Opțional, în `public/.htaccess` puteți activa (ștergând `#`) redirecționarea HTTPS și forma canonică a domeniului (cu/fără `www`).
   Aplicația face oricum aceste redirecționări în producție.
5. Verificați în browser că `https://domeniu/.env` și `https://domeniu/storage/logs/laravel.log` răspund cu 403/404.

## 5. Probleme frecvente

| Simptom | Cauză / rezolvare |
|---|---|
| Pagină albă sau „500” imediat după dezarhivare | versiune PHP greșită sau `vendor/` lipsă; vedeți tabelul de la pasul 2 |
| Imaginile încărcate nu apar | găzduirea nu permite legături simbolice; aplicația le servește oricum printr-o rută internă – verificați că `storage/app/public` are permisiunea 755 |
| „419 Pagina a expirat” în instalare | sesiunea a expirat; reîncărcați pagina și reintroduceți codul de instalare |
| „Prea multe cereri” | așteptați un minut |
| Site-ul redirecționează la `/install` după instalare | fișierul `storage/app/installed.lock` a fost șters; NU reinstalați – restaurați fișierul dintr-un backup sau creați unul gol |
| Ați pierdut `.env` | nu se generează unul nou (datele criptate ar deveni ilizibile); restaurați-l din backup (arhivele criptate îl conțin în `env/.env`) |
| Reinstalare completă de la zero | goliți baza de date, ștergeți `.env`, `storage/app/installed.lock`, `storage/app/install-state.json` și deschideți din nou site-ul |

## 6. Pentru dezvoltatori

- Poarta de instalare este activă doar când `APP_ENV=production` (o arhivă proaspăt dezarhivată). În dezvoltare locală și în teste nu
  există redirecționare; se poate forța cu `PLATFORM_ENFORCE_INSTALL=true|false` în `.env`.
- SQLite este oferit în instalator doar în `local`/`testing` (`PLATFORM_INSTALL_ALLOW_SQLITE`).
- Arhiva se construiește cu `php artisan platform:package` (necesită `public/build` existent; `composer install --no-dev` rulează într-o copie de lucru).
