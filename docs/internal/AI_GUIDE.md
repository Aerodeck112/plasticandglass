# Ghid modul AI (Asistent AI)

Document intern pentru administratorii și dezvoltatorii platformei. Descrie configurarea, costurile și limitele,
regulile de siguranță, ce date părăsesc serverul și limitările cunoscute.

Aplicația funcționează complet **fără AI**: dacă nu există furnizor/cheie sau comutatorul general este oprit, chatul de
pe site răspunde din baza de cunoștințe și colectează date de contact, iar acțiunile rapide din „Asistent CRM” afișează
cifre calculate de sistem.

## 1. Ecrane (grupul „Asistent AI” din /admin)

| Ecran | Adresă | Permisiune |
|---|---|---|
| Asistent CRM | `/admin/ai/asistent-crm` | `ai_assistant.view` |
| Conversații (chat public, preluare de către operator) | `/admin/ai/conversatii` | `ai_assistant.view`; acțiunile de operator cer `ai_assistant.update` |
| Bază de cunoștințe | `/admin/ai/baza-de-cunostinte` | `ai_knowledge.view / create / update / delete` |
| Utilizare și costuri | `/admin/ai/utilizare` | `settings.manage` sau `ai_assistant.update` |
| Setări AI | `/admin/ai/setari` | `settings.manage` sau `ai_assistant.update` |

## 2. Configurare

Totul se face din **Setări AI** (grupul de setări `ai`):

1. **Furnizor**: `Anthropic (Claude)` sau `Compatibil OpenAI (URL propriu)` – pentru al doilea sunt obligatorii URL-ul de
   bază (https) și numele modelului.
2. **Cheie API**: se introduce o singură dată; este stocată criptat (`ai.api_key`), nu este afișată niciodată, nu ajunge
   în browser, în jurnale sau în mesajele de eroare. Câmpul gol la salvare păstrează cheia existentă. „Șterge cheia”
   o elimină.
3. **Model**: implicit pentru Anthropic `claude-opus-5-5`; se pot seta modele diferite pentru chatul public
   (`ai.model_public`) și pentru asistentul CRM (`ai.model_admin`).
4. **Testează conexiunea**: trimite un apel minim către furnizor (funcționează și cu comutatorul general oprit) și
   afișează rezultatul; apelul apare în jurnalul de utilizare ca `connection_test`.
5. **AI activ (comutator general)** – `ai.enabled`. Oprit = niciun apel către furnizor.
6. **Funcții** (fiecare se poate opri separat): asistent public, asistent CRM, analiză foto, extragere din documente,
   ciorne B2B, ciorne e-mail, ciorne blog.

Implicit după instalare: AI oprit, asistentul public AI oprit, analiza foto oprită, fereastra de chat **afișată** (în
modul ghidat, fără AI), „Trimite date personale către furnizorul AI” oprit.

Note tehnice:
- Modelele Claude actuale nu acceptă parametrul `temperature`; acesta este trimis doar furnizorilor compatibili OpenAI.
  Pentru Claude se folosește „Efort de raționament” (redus / mediu / ridicat).
- Timp maxim de așteptare configurabil (5–120 s); la eroare temporară (conexiune, 429, 5xx) se face **o singură**
  reîncercare.
- Nu se folosește niciun SDK; apelurile se fac cu clientul HTTP Laravel. Rulează pe găzduire partajată (fără procese
  de lungă durată; răspunsurile nu sunt transmise în flux – widgetul afișează un indicator „scrie…”).

### Baza de cunoștințe

Asistentul public răspunde **numai** din: intrările publicate din baza de cunoștințe, serviciile și întrebările
frecvente publicate pe site și datele firmei din setări (grupul `company`).

- **Importă din site** creează/actualizează intrări din serviciile, întrebările frecvente și paginile publicate (fără
  paginile legale) și din datele firmei. Intrările sunt marcate „Generat din site” și pot fi editate; o intrare
  editată manual nu mai este suprascrisă la importul următor. Conținutul retras de pe site este retras și din bază.
- Seeder-ul `AiKnowledgeSeeder` adaugă 4 intrări generice despre proces (cerere de ofertă, pașii unui dosar de daună,
  fotografii utile, parbriz: reparare/înlocuire). Sunt **nepublicate** și marcate „De verificat”: trebuie citite,
  adaptate și publicate de un om. Nu conțin prețuri, termene, garanții, nume de asigurători sau date despre firmă.
- Căutarea este locală (BM25 pe cuvinte-cheie, fără diacritice, cu cuvinte de legătură eliminate) – nu se trimite
  nimic în afara serverului pentru căutare și nu sunt necesare servicii suplimentare.

### Fereastra de chat de pe site

- Inclusă în șablonul site-ului cu `@include('ai.widget')`; resurse: `resources/js/ai-widget.js`,
  `resources/css/ai-widget.css` (intrări Vite). Până la primul clic se încarcă doar butonul de lansare.
- Culorile se pot adapta prin proprietăți CSS pe `.pg-ai`: `--pg-accent`, `--pg-accent-contrast`, `--pg-surface`,
  `--pg-surface-alt`, `--pg-text`, `--pg-muted`, `--pg-border`, `--pg-danger`, `--pg-radius`, `--pg-font`, `--pg-z`.
- Linkurile către formulare (ofertă, daună, programare, contact) se configurează în Setări AI; un link gol înseamnă
  că asistentul nu propune acel formular. Sunt acceptate doar căi de pe site sau URL-uri de pe domeniul propriu.
- „Afișează fereastra de chat pe site” (`ai.widget_enabled`) este comutatorul de oprire de urgență pentru tot chatul.

### Preluarea de către un operator

Când vizitatorul cere un operator, utilizatorii configurați în „Cine este notificat…” (sau, dacă lista e goală, toți
utilizatorii activi cu `ai_assistant.update`) primesc o notificare în panou. Din **Conversații** operatorul poate prelua
conversația, răspunde (vizitatorul vede mesajul cât timp are fereastra deschisă – actualizare la 5 secunde) și o poate
închide. După cererea de operator, modelul AI nu mai răspunde în acea conversație. Dacă vizitatorul a trimis
formularul de contact, conversația are link către solicitarea creată în CRM.

## 3. Costuri și limite

- Fiecare apel este înregistrat în `ai_usage_logs`: funcție, furnizor, model, utilizator (dacă există), tokeni intrare /
  ieșire, cost estimat, status (`ok`, `error`, `blocked`, `refused`). **Nu se salvează conținutul prompturilor.**
- Costul estimat = tokeni × prețul configurat per 1 milion de tokeni (intrare / ieșire). Pentru modelul implicit
  Anthropic sunt precompletate valorile 4 / 20 USD; pentru orice alt model introduceți prețurile furnizorului, altfel
  costul apare 0. Este o **estimare**; factura furnizorului este referința. Tokenii citiți din cache sunt socotiți la
  preț întreg (estimarea este acoperitoare).
- Limite (gol = fără limită), pe tokeni și pe cost, zilnic și lunar:
  - globale;
  - per funcție („Limite per funcție”);
  - per utilizator din administrare.
- La atingerea unei limite apelul este **refuzat înainte de a ajunge la furnizor**, cu un mesaj în limba română;
  chatul public trece automat pe răspunsul ghidat din baza de cunoștințe. Refuzurile apar în raport ca „blocate”.
- Limite anti-abuz pentru chatul public: mesaje/minut/conversație, mesaje/oră/vizitator, conversații noi/oră/vizitator,
  număr maxim de mesaje pe conversație, lungime maximă a mesajului, număr și mărime maximă de fotografii; câmp-capcană
  și verificare de timp la pornirea conversației.
- **Utilizare și costuri** arată totalurile pe perioadă, pe zile, pe funcții și pe utilizatori, plus barele de buget.

## 4. Reguli de siguranță

### Asistentul public

Regulile sunt impuse atât în instrucțiunile modelului, cât și **în cod** (răspunsul modelului este verificat înainte
de a fi afișat):

- Spune că este un asistent AI; răspunde în română sau în limba vizitatorului.
- Nu inventează prețuri, termene, diagnostice sau condiții de asigurare. Un răspuns care conține o sumă, o durată sau
  o garanție care nu se regăsește în conținutul aprobat, ori o afirmație despre siguranța de a circula, este înlocuit
  cu un mesaj neutru și marcat pentru verificare (vizibil în Conversații).
- Analiza foto este orientativă: nu este diagnostic, nu spune dacă mașina poate circula și nu garantează costuri.
  Avertismentul fix este adăugat de server la **fiecare** răspuns foto, indiferent ce a scris modelul.
- Modelul **nu are unelte** și nu poate modifica nimic. Poate returna doar `{reply, suggested_action, form_key}`;
  acțiunea este validată față de lista permisă (`none`, `show_form`, `offer_handoff`, `collect_contact`) și față de
  formularele configurate. Orice altceva devine un răspuns de rezervă.
- Textul vizitatorului și conținutul bazei de cunoștințe sunt trimise ca date delimitate; caracterele `<` `>` sunt
  neutralizate, astfel încât datele nu pot închide delimitatorii. Instrucțiunile modelului nu sunt dezvăluite.
- Răspunsul este afișat ca text simplu; sunt păstrate doar linkurile către domeniul propriu.
- **O solicitare (lead) se creează numai** când vizitatorul completează și trimite formularul „Lăsați-ne datele dvs.”
  cu bifa de informare acceptată – niciodată pentru că „a spus modelul”. Consimțământul este înregistrat în jurnalul
  GDPR, transcrierea este atașată solicitării ca o comunicare de tip chat, sursa este `ai_chat`.
- Canalul public **nu are acces la datele din CRM**.
- Fiecare conversație este protejată de un cod secret de sesiune (în baza de date se păstrează doar hash-ul);
  identificatorul conversației nu este suficient pentru acces.
- Fotografiile sunt validate, re-codate ca JPEG (metadatele sunt eliminate), stocate pe discul privat și pot fi
  descărcate doar de personalul cu `ai_assistant.view`.

### Asistentul CRM

- Uneltele sunt doar de citire și respectă permisiunile utilizatorului: modelului i se oferă numai uneltele pentru
  care utilizatorul are drepturi (de exemplu fără `leads.view` nu primește nicio dată despre solicitări), iar
  verificarea se repetă la execuție.
- Cifrele (KPI, scoruri de prioritate, oportunități SEO) sunt calculate de cod; modelul doar le comentează.
- **Nicio scriere fără confirmare**: oferta, campania de e-mail și articolul de blog sunt doar *propuneri*; devin
  ciorne numai după „Creează draft”, cu permisiunea corespunzătoare (`quotes.create` + `leads.view`,
  `email_marketing.create`, `blog.create`). Nimic nu este trimis sau publicat. Ofertele sunt create fără prețuri
  (prețurile le completează personalul); articolele și campaniile sunt marcate „generat de AI”.
- Textele din CRM (descrieri, răspunsuri din formulare, fragmente de pe site-urile prospecților) sunt tratate ca date
  nesigure și trimise delimitat; bucla de unelte este limitată la 4 runde.

## 5. Ce date părăsesc serverul

Date trimise furnizorului AI configurat (și numai lui), doar când AI este activ:

| Funcție | Ce se trimite | Ce NU se trimite |
|---|---|---|
| Chat public | mesajul vizitatorului și ultimele replici, fragmentele relevante din baza de cunoștințe, datele publice ale firmei, lista formularelor | adresa IP, identificatorul conversației, date din CRM; e-mailurile / telefoanele / numerele auto scrise de vizitator sunt înlocuite cu marcaje |
| Analiză foto | fotografia re-codată (fără metadate) și nota vizitatorului | numele fișierului, IP, date de contact |
| Asistent CRM | întrebarea utilizatorului și rezultatele uneltelor apelate (câmpuri minime) | e-mailul, telefonul, numărul de înmatriculare și seria de șasiu nu fac parte din datele uneltelor |
| Test conexiune | cuvântul „ping” | – |

**Date personale**: cu opțiunea „Trimite date personale către furnizorul AI” **oprită** (implicit), numele, adresele
de e-mail, telefoanele, numerele de înmatriculare și seriile de șasiu sunt înlocuite cu marcaje (`[NUME_1]`,
`[EMAIL_1]`, `[TELEFON_1]`, `[NR_AUTO_1]`, `[VIN_1]`) înainte de trimitere și restaurate în răspunsul afișat.
Activați opțiunea doar dacă aveți un acord de prelucrare a datelor cu furnizorul.

Nu se trimit date către platforme de analiză. Widgetul nu face cereri către terți. Adresa IP a vizitatorului este
păstrată doar ca amprentă (hash cu cheie) pentru limitarea abuzului.

Date păstrate local: conversațiile și mesajele (`ai_conversations`, `ai_messages`), fotografiile din chat (disc
privat), jurnalul de utilizare (fără conținut). Ștergerea periodică este făcută de comanda de retenție a modulului
Sistem; modulul AI nu are sarcini programate proprii.

## 6. Limitări cunoscute

- Detectarea automată a datelor personale se bazează pe valori cunoscute din înregistrări și pe tipare (e-mail,
  telefon, număr auto românesc, VIN). Un nume scris liber de utilizator, fără legătură cu o solicitare menționată
  prin număr, **nu** poate fi recunoscut și va fi trimis ca atare. Nu introduceți date sensibile în întrebări.
- Verificarea din cod a răspunsurilor publice (prețuri, termene, garanții, siguranța de a circula) folosește tipare
  pentru limba română; reduce riscul, dar nu înlocuiește verificarea periodică a conversațiilor marcate și o bază de
  cunoștințe corectă. Răspunsurile în alte limbi sunt verificate mai slab.
- Căutarea în baza de cunoștințe este pe cuvinte-cheie, nu semantică: formulați titluri și cuvinte-cheie clare.
- Răspunsul operatorului ajunge la vizitator doar cât timp acesta are fereastra de chat deschisă; pentru rest
  folosiți datele de contact lăsate de vizitator.
- Răspunsurile nu sunt transmise în flux (cuvânt cu cuvânt); un răspuns poate dura câteva secunde.
- „Ciornă de răspuns pentru o solicitare” se obține din chat (de exemplu „Scrie un răspuns pentru PG-L-…”); textul
  este afișat pentru copiere, nu este trimis și nu este salvat ca e-mail.
- Costurile afișate sunt estimări pe baza prețurilor introduse manual.
- Funcția „extragere din documente” are doar comutatorul și contabilizarea în acest modul; folosirea ei aparține
  modulelor care apelează `AiManager`.

## 7. Pentru dezvoltatori

```php
$ai = app(\App\Services\Ai\AiManager::class);

if ($ai->isConfigured()) {
    $result = $ai->generate('blog_drafts', $system, $user, ['max_tokens' => 1500]);
    // $result->ok, $result->text, $result->error (mesaj în română), $result->errorCode
}
```

- `generate()` aplică singur comutatoarele, bugetele, jurnalizarea și pseudonimizarea. Numele funcției alege
  comutatorul (`public_assistant`, `admin_assistant`, `photo_analysis`, `document_extraction`, `b2b_drafts`,
  `email_drafts`, `blog_drafts`; sunt acceptate și prefixe precum `prospect_…`, `campaign_…`, `blog_…`).
- Opțiuni: `user_id`, `channel`, `model`, `max_tokens`, `history`, `images`, `json_schema`, `pii`, `pseudonymizer`,
  `pseudonymize`.
- Apelanții trebuie să aibă întotdeauna o variantă fără AI și să salveze rezultatul ca ciornă.
- Testele nu ating niciodată rețeaua: folosiți `Http::fake()` (vezi `tests/Feature/Ai`).
