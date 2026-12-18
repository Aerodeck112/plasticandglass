# Backup și restaurare

Admin → Sistem → **Backup** (permisiuni: `backups.view`, `backups.create`, `backups.delete`, `backups.restore`; setările cer `settings.manage`).

## Ce conține o copie de siguranță

| Tip | Conținut |
|---|---|
| Complet | baza de date + fișierele încărcate (`storage/app/public`, `storage/app/private`) |
| Doar baza de date | export SQL generat în PHP (nu depinde de `mysqldump`) |
| Doar fișiere | fișierele încărcate |

- Tabelele `cache`, `cache_locks`, `sessions` sunt salvate doar ca structură.
- Opțional („Include și codul aplicației”) se adaugă `app`, `config`, `resources` etc. – fără `vendor`.
- Arhivele **criptate** conțin și fișierul `.env` (în `env/.env`); cele necriptate nu îl conțin niciodată.
- Fiecare arhivă are un `manifest.json` cu suma SHA-256 a fiecărui fișier și numărul de rânduri al fiecărui tabel.
- Locație: `storage/app/backups/` (protejat cu `.htaccess`, în afara directorului public). Lângă fiecare arhivă există un fișier
  `.meta.json`, din care lista se poate reconstrui („Rescanează directorul”).

## Criptare

Setați „Parolă de criptare” (minimum 12 caractere). Algoritm: XChaCha20-Poly1305 (libsodium secretstream), cheie derivată din parolă
cu Argon2id. **Fără parolă arhiva nu poate fi citită de nimeni** – păstrați parola separat de server. Dacă schimbați parola, arhivele
vechi rămân criptate cu parola veche: pentru a le restaura, repuneți temporar parola veche. Cât timp nu este setată o parolă, pagina
afișează un avertisment vizibil.

## Programare și retenție

- „Backup automat zilnic” + ora; rulează prin cron în felii scurte (reluabil), deci funcționează și pe găzduiri cu limită de timp.
- Retenție: se păstrează N copii zilnice, N săptămânale, N lunare; restul se șterg automat. Copiile mai noi de 24 h nu se șterg niciodată.
- La eșec, administratorii primesc o notificare (evenimentul `backup.failed`).

## Destinație externă

O copie aflată doar pe același server nu protejează împotriva pierderii serverului.

- **FTP / FTPS** (FTPS explicit recomandat) sau **stocare compatibilă S3** (Amazon S3, Backblaze B2, Wasabi, MinIO…; semnătură SigV4,
  încărcare în mai multe părți pentru fișiere mari).
- Butonul „Testează conexiunea” scrie și șterge un fișier de probă.
- **SFTP nu este disponibil** (ar necesita extensia `ssh2` sau o bibliotecă suplimentară).

## Crearea, verificarea, descărcarea

- „Creează backup acum” – păstrați pagina deschisă; progresul avansează în pași scurți.
- „Verifică” – recalculează suma de control, testează decriptarea și compară fiecare intrare cu manifestul.
- „Descarcă” – doar utilizatori autentificați cu drept `backups.create`; descărcarea este înregistrată în jurnalul de audit.

## Restaurare

1. „Restaurează” (doar `backups.restore`) → tastați `RESTAUREAZA` și bifați confirmarea.
2. Automat: verificare integritate → **copie de siguranță a stării actuale** („pre-restore-…”) → mod mentenanță → restaurare bază de date →
   restaurare fișiere (cele care nu existau în copie sunt eliminate) → verificări (tabele, număr de rânduri, sume de control) → ieșire din mentenanță.
3. Dacă ceva eșuează înainte de modificarea datelor (parolă greșită, arhivă coruptă), nu se schimbă nimic.
4. Dacă nu sunteți mulțumit de rezultat, restaurați copia „pre-restore-…”.

Din linia de comandă (dacă aveți Terminal): `php artisan platform:restore` (listă) / `php artisan platform:restore <id|fișier> --force`,
`php artisan platform:backup --type=full|database|files`.

### Recuperare după dezastru (server nou)
1. Instalați aceeași versiune a aplicației (ghidul de instalare) cu o bază de date goală.
2. Copiați arhiva și fișierul ei `.meta.json` în `storage/app/backups/`, apoi Backup → „Rescanează directorul”.
3. Setați parola de criptare cu care a fost creată arhiva, apoi „Restaurează”.
4. Dacă doriți și vechea cheie de aplicație (necesară pentru secretele criptate din setări – parole SMTP, chei AI), extrageți `env/.env`
   din arhivă și copiați valoarea `APP_KEY` în `.env`-ul nou **înainte** de restaurare.

## Limitări cunoscute

- Restaurarea rulează într-o singură cerere; pentru baze de date foarte mari (sute de MB) folosiți `platform:restore` din Terminal.
- Restaurarea între tipuri diferite de baze de date (SQLite ↔ MySQL) este refuzată.
- Pe MySQL/MariaDB instrucțiunile DDL nu sunt tranzacționale: dacă restaurarea bazei de date eșuează la mijloc, reveniți cu copia „pre-restore-…”.

## Ce a fost testat

- Automat (SQLite, fișier): backup complet criptat → verificare → date și fișiere stricate → restaurare → comparație identică; parolă greșită;
  arhivă modificată; backup în felii reluabile; permisiuni și confirmare tastată în pagină.
- Manual pe **MariaDB 10.11** (instalare reală din ZIP): backup complet criptat (84 fișiere media), apoi ștergere de rânduri, tabel șters,
  tabel străin adăugat, director media șters → restaurare cu parolă greșită (refuzată, nimic modificat) → restaurare corectă →
  `CHECKSUM TABLE` identic pentru tabelele comparate și SHA-256 identic pentru toate fișierele.
- Netestat cu un server real: încărcarea FTP/FTPS și S3 (semnătura S3 este verificată cu vectorii de test din documentația AWS).
