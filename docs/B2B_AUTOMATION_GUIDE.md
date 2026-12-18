# Ghid – Prospectare B2B automată

Modul: **Creștere → Prospecte / Surse prospecte / Rulări prospectare / Setări prospectare**.

> Acest ghid descrie funcționarea tehnică și o listă de verificare. **Nu reprezintă consultanță juridică.**
> Înainte de activare, regulile de mai jos trebuie validate de companie (administrator / responsabil GDPR / avocat).

## 1. Ce face și ce nu face

Face:
- caută companii în sursele configurate de dumneavoastră (pagini publice pe care aveți dreptul să le folosiți, site-urile proprii ale companiilor, un API oficial/licențiat, import CSV, adăugare manuală);
- verifică datele pe site-ul propriu al companiei (cel mult 3 pagini publice: prima pagină + contact/despre);
- elimină duplicatele (CUI, domeniu, e-mail, denumire + localitate), inclusiv față de clienții existenți;
- calculează un scor de oportunitate 0–100, explicat criteriu cu criteriu;
- pregătește **ciorne** de propuneri pentru cele mai bune prospecte;
- trimite administratorilor un raport al rulării.

Nu face, prin construcție:
- **nu trimite niciun mesaj către prospecte**. O ciornă este doar text; contactarea necesită aprobarea unui administrator;
- nu colectează date despre persoane: se păstrează doar date la nivel de companie și adrese generale (info@, office@, contact@ …). Adresele nominale (prenume.nume@…) sunt ignorate și numărate în raport;
- nu estimează și nu inventează nimic (dimensiunea flotei, cifra de afaceri etc.). Fiecare informație are sursa (`source_url`) și data verificării;
- nu folosește Google sau alte motoare de căutare ca sursă și nu are niciun site terț programat în cod;
- nu ocolește `robots.txt`, limitele de ritm sau protecțiile site-urilor.

## 2. Activare pas cu pas

1. **Setări prospectare**: verificați localitățile și județele țintă (implicit Târgu Mureș / Mureș + județe învecinate), domeniile țintă, limitele și ponderile scorului. Lăsați comutatorul „Activează prospectarea automată” oprit până la pasul 4.
2. **Surse prospecte → Sursă nouă**. Tipuri:
   - *Site-uri ale companiilor* – lista de adrese pe care doriți să le verificați;
   - *Pagini cu liste publice* – adresa paginii + selectori CSS simpli (`.membru`, `h3`, `a.site`) sau o expresie regulată cu grupul `(?<name>…)`;
   - *API (JSON)* – adresa `https://`, antetul de autentificare (valoarea este stocată criptat și nu mai este afișată), calea către listă și corespondența câmpurilor, paginare;
   - *Manual* și *CSV* – nu necesită configurare; se folosesc din lista „Prospecte”.
3. Apăsați **Testează** (o singură interogare de probă, fără salvare), apoi **Activează**. Activarea cere permisiunea `prospects.approve` și o configurație validă. O sursă nouă este întotdeauna dezactivată.
4. Porniți o rulare cu **Rulări prospectare → Rulează acum** și citiți raportul. Dacă rezultatul este corect, activați prospectarea automată.

Rularea automată pornește noaptea (01:00–05:59), cel mult o dată la intervalul configurat (implicit 48 de ore). Verificarea se face din oră în oră; o rulare pornește doar dacă au trecut cel puțin 47 de ore de la ultima rulare reușită și nu există alta în curs.

## 3. Cerințe de server (găzduire partajată)

- un singur cron: `* * * * * php /cale/artisan schedule:run` (cel din ghidul de instalare). Acesta golește și coada `database`;
- o rulare este împărțită în loturi scurte (implicit 40 s). Dacă serverul oprește un lot, rularea este reluată automat; o rulare blocată peste 6 ore este închisă ca eșuată;
- comenzi utile: `php artisan b2b:prospect-run --sync` (rulare completă în consolă), `php artisan b2b:prospect-run --if-due` (ce rulează planificatorul).

## 4. Protecții tehnice

| Protecție | Detalii |
|---|---|
| SSRF | Doar `http`/`https`, porturile 80/443. Adresa este rezolvată DNS și refuzată dacă duce către rețele private, loopback, link-local (inclusiv 169.254.169.254), rezervate, IPv4 sau IPv6, inclusiv formele zecimale/hexazecimale. Conexiunea este fixată pe IP-ul verificat. Cel mult 3 redirecționări, fiecare reverificată. |
| robots.txt | Citit și respectat pentru fiecare site (user-agent `plasticandglassbot`). Fără robots.txt accesibil din cauza unei erori de server → site-ul este sărit. |
| Ritm | Pauză între cererile către același site (implicit 2 s, sau `Crawl-delay` dacă este mai mare), limită de cereri pe rulare și pe zi. |
| Volum | Răspuns de cel mult ~1,5 MB, doar HTML / text / JSON, timeout scurt. |
| Identificare | User-Agent propriu care conține adresa site-ului companiei (Setări → Companie → Adresă site). Completați-o înainte de activare. |
| Limite | Prospecte noi pe rulare / pe zi, apeluri și cost AI pe rulare. La atingerea unei limite rularea se oprește curat și limita apare în raport. |

## 5. Scorul de oportunitate

Șase criterii, cu ponderi configurabile (normalizate la 100): relevanța domeniului, proximitatea geografică, dovezi privind utilizarea autovehiculelor, compatibilitatea cu serviciile publicate pe site, calitatea datelor, potențialul de colaborare recurentă. Scorul este determinist (aceleași date → același scor) și fiecare criteriu are o explicație în pagina prospectului. „Servicii relevante” sunt servicii reale din Conținut → Servicii.

## 6. Lucrul cu un prospect

| Acțiune | Permisiune | Efect |
|---|---|---|
| Aprobă / Respinge | `prospects.approve` | Schimbă starea. Nu trimite nimic. |
| Editează ciorna / Generează ciorna | `prospects.update` | Text salvat ca ciornă. Cu AI configurat se folosește asistentul (doar pe baza datelor verificate), altfel șablonul standard. |
| Verifică datele pe site | `prospects.update` | Recitește site-ul companiei și recalculează scorul. |
| Marchează „nu contacta” | `prospects.update` | Definitiv. Adresa de e-mail intră pe lista de excludere. |
| Transformă în client | `prospects.approve` + `customers.create` + `leads.create` | Creează clientul (companie) și o solicitare B2B în CRM; un client existent cu același CUI/e-mail este refolosit. Nu bifează acordul de marketing. |
| Adaugă în listă de e-mail | `prospects.approve` + `email_marketing.create` | Doar pentru prospect aprobat, cu adresă generală eligibilă, neexclusă. Cere temeiul legal, sursa lui și o confirmare explicită. Nu trimite nimic. |
| Comunicări / Note | `prospects.update` | Jurnal al contactelor avute (telefon, e-mail din căsuța companiei, întâlnire). Doar înregistrează. |

Trimiterea efectivă a unui mesaj către prospecte se face fie din căsuța de e-mail a companiei (și se notează la „Comunicări”), fie printr-o campanie de e-mail către o listă – cu fluxul de aprobare din `EMAIL_MARKETING_GUIDE.md`.

### Import CSV
Prospecte → Importă CSV: încărcați fișierul sau lipiți conținutul, indicați sursa datelor, verificați corespondența coloanelor și previzualizarea (rândurile invalide sunt marcate), apoi importați. Duplicatele și adresele nominale sunt ignorate și raportate.

## 7. Listă de verificare juridică (de validat de companie)

- [ ] **Temei pentru prelucrare (GDPR)**: datele despre persoane juridice nu sunt date personale, dar o adresă de e-mail sau un telefon pot fi, dacă identifică o persoană. Sistemul păstrează doar contacte generale; verificați periodic că așa este.
- [ ] **Comunicări comerciale (Legea 506/2004, art. 12)**: trimiterea de comunicări comerciale prin e-mail necesită, ca regulă, acordul prealabil al destinatarului. **O adresă publicată pe un site nu înseamnă acord.** Excepția pentru clienții existenți (produse/servicii similare, cu posibilitate de refuz) nu se aplică prospectelor. Stabiliți cu avocatul companiei dacă și cum pot fi contactate prospectele B2B (de exemplu prin telefon sau printr-un prim mesaj individual, necomercial, de solicitare a acordului) înainte de a folosi temeiul „interes legitim B2B”.
- [ ] **Dreptul de a folosi sursa**: citiți termenii de utilizare ai fiecărui site/liste și licența fiecărui API. Nu activați surse care interzic extragerea automată.
- [ ] **Informare**: politica de confidențialitate a site-ului trebuie să menționeze prelucrarea datelor de contact ale reprezentanților companiilor, sursa lor și dreptul de opoziție.
- [ ] **Opoziție**: orice cerere de a nu mai fi contactat se înregistrează imediat cu „Marchează «nu contacta»”.
- [ ] **Păstrare**: stabiliți un termen după care prospectele respinse / necontactate sunt șterse.
- [ ] **Evidență**: păstrați evaluarea interesului legitim (LIA), dacă folosiți acest temei, și notați referința ei la „Sursa / justificarea temeiului”.

## 8. Chei de configurare (grupul `b2b`)

`prospecting_enabled` (fals), `target_localities`, `target_counties`, `nearby_counties`, `target_industries`, `score_weights`, `run_interval_hours` (48), `max_new_prospects_per_run` (25), `daily_prospect_limit`, `max_http_requests_per_run` (60), `http_daily_budget` (300), `http_host_delay_ms` (2000), `max_ai_calls_per_run` (5), `max_ai_cost_per_run` (1.0), `max_runtime_seconds` (40), `proposals_top_n` (5), `min_score_for_proposal` (50).

## 9. Limitări cunoscute

- Paginile care își construiesc conținutul exclusiv prin JavaScript nu pot fi citite.
- Selectorii acceptați sunt simpli (tag, `.clasă`, `#id`, `[atribut]`, descendent, `>`).
- Costul AI din raport este o estimare (număr de apeluri × cost mediu configurat), nu o factură.
- Nu există un buton de trimitere individuală a propunerii din pagina prospectului – vezi secțiunea 6.
