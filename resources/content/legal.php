<?php

/**
 * Legal pages (Romanian). Tokens in double braces are replaced at seed time with the confirmed company identity
 * from settings: {{legal_name}} {{brand}} {{cui}} {{reg_com}} {{euid}} {{address}} {{email}} {{phone}} {{site}}
 * {{session_cookie}} {{updated}}.
 *
 * Drafted by the project team WITHOUT a lawyer, from the actual behaviour of the application. Seeded published with
 * needs_legal_review = true (an internal admin badge): a professional legal review is still recommended.
 */
return [
    [
        'slug' => 'politica-de-confidentialitate',
        'title' => 'Politica de confidențialitate',
        'meta_title' => 'Politica de confidențialitate | Plastic and Glass',
        'meta_description' => 'Cum prelucrează Plastic and Glass datele tale personale: ce date colectăm, în ce scopuri, cât timp le păstrăm și ce drepturi ai conform GDPR.',
        'excerpt' => 'Ce date personale prelucrăm, de ce, cât timp le păstrăm și cum îți poți exercita drepturile prevăzute de GDPR.',
        'body' => <<<'HTML'
<p><em>Ultima actualizare: {{updated}}</em></p>
<p>Această politică explică modul în care sunt prelucrate datele tale personale atunci când folosești site-ul {{site}}, ne trimiți o solicitare sau ești clientul nostru. Am scris-o cât mai clar; dacă ceva rămâne neclar, scrie-ne la <a href="mailto:{{email}}">{{email}}</a>.</p>

<h2>1. Cine este operatorul datelor</h2>
<p>Operatorul datelor cu caracter personal este <strong>{{legal_name}}</strong>, cu sediul în {{address}}, înregistrată la Registrul Comerțului sub nr. {{reg_com}}, cod unic de înregistrare {{cui}}, identificator unic la nivel european (EUID) {{euid}} (denumită în continuare „{{brand}}”, „noi”).</p>
<p>Date de contact pentru orice aspect legat de protecția datelor: e-mail <a href="mailto:{{email}}">{{email}}</a>, telefon {{phone}}, adresă de corespondență: {{address}}.</p>

<h2>2. Ce date prelucrăm și de unde le avem</h2>
<h3>2.1. Date pe care ni le transmiți prin formulare</h3>
<p>Prin formularele de pe site (cerere de ofertă, solicitare pentru o daună auto, programare, contact) ne transmiți, după caz:</p>
<ul>
<li>date de identificare și de contact: nume și prenume, număr de telefon, adresă de e-mail; pentru firme, denumirea și datele de identificare ale societății;</li>
<li>date despre vehicul: marcă, model, an de fabricație, număr de înmatriculare, serie de șasiu (VIN);</li>
<li>descrierea lucrării sau a daunei, intervalul preferat pentru programare;</li>
<li>date despre dosarul de daună: tipul asigurării, asigurătorul, numărul dosarului;</li>
<li>fotografii ale vehiculului și ale avariilor;</li>
<li>copii ale unor documente, dacă alegi să le încarci: certificatul de înmatriculare (talonul), polița de asigurare, constatarea amiabilă sau alte documente ale accidentului.</li>
</ul>
<p><strong>Despre documentele încărcate.</strong> Talonul și documentele accidentului conțin date personale (de exemplu nume, adresă, serie de șasiu) și pot conține date ale altor persoane, cum ar fi celălalt șofer implicat. Te rugăm să încarci numai documentele necesare solicitării tale și numai documente pe care ai dreptul să le transmiți. Fișierele sunt stocate într-un spațiu privat, inaccesibil publicului, și pot fi văzute doar de personalul autorizat.</p>
<h3>2.2. Date generate pe parcursul colaborării</h3>
<p>Dacă devii clientul nostru, în sistemul intern de evidență (CRM) păstrăm: solicitările și ofertele tale, programările, comenzile de lucru, stadiul dosarelor de daună, documentele lucrărilor, facturile și corespondența purtată cu tine (e-mailuri, note ale convorbirilor telefonice).</p>
<h3>2.3. Portalul clientului și ofertele online</h3>
<p>Îți putem trimite un link personal prin care vezi oferta, stadiul lucrării sau documentele tale. Accesul se face pe baza unui cod unic inclus în link, fără parolă; codul este păstrat de noi doar în formă criptografică (hash) și expiră. Când accepți sau refuzi o ofertă online, înregistrăm decizia, data și ora, precum și date tehnice ale acțiunii, ca dovadă a acordului tău.</p>
<h3>2.4. Asistentul virtual</h3>
<p>Dacă asistentul virtual este disponibil pe site și alegi să îl folosești, prelucrăm mesajele pe care le scrii și, dacă le oferi, datele de contact și fotografiile transmise în conversație. Răspunsurile sunt generate automat, cu ajutorul unui furnizor de servicii de inteligență artificială, și au caracter orientativ. Te rugăm să nu introduci în conversație date sensibile sau date care nu sunt necesare. Asistentul nu ia decizii cu efecte juridice asupra ta; orice ofertă sau programare este confirmată de un om.</p>
<h3>2.5. Comunicări comerciale</h3>
<p>Îți trimitem noutăți și oferte prin e-mail numai dacă ți-ai dat acordul sau, în cazul clienților existenți, pentru servicii similare celor de care ai beneficiat, în condițiile art. 12 alin. (2) din Legea nr. 506/2004. Fiecare mesaj conține un link de dezabonare. Pentru aceste mesaje prelucrăm adresa de e-mail, numele și informații despre livrarea mesajului (trimis, deschis, link accesat, dezabonare).</p>
<h3>2.6. Date ale reprezentanților unor companii (relații B2B)</h3>
<p>Pentru a propune servicii firmelor care dețin autovehicule, putem prelucra date de contact profesionale provenite din surse publice (site-ul companiei, registre și cataloage publice de firme): denumirea companiei, domeniul de activitate, adresa de e-mail și telefonul de contact, numele și funcția persoanei de contact, atunci când sunt publicate. Sursa din care provin datele este înregistrată și îți este comunicată la cerere. Primul mesaj se trimite numai după o verificare făcută de un om, iar orice destinatar se poate opune oricând, simplu și gratuit, prin linkul de dezabonare sau printr-un mesaj la {{email}}; după opoziție, adresa este trecută pe o listă de excludere și nu mai este contactată.</p>
<h3>2.7. Date tehnice și statistici</h3>
<ul>
<li>jurnale tehnice ale serverului (adresa IP, data și ora, pagina cerută, tipul browserului), necesare funcționării și securității site-ului;</li>
<li>statistici proprii, fără cookie-uri: înregistrăm evenimente precum vizualizarea unei pagini sau trimiterea unui formular, asociate unui identificator anonim care se schimbă zilnic și nu permite identificarea ta; aceste evenimente nu conțin nume, e-mailuri, numere de telefon sau numere de înmatriculare;</li>
<li>sursa vizitei (de exemplu campania sau site-ul de pe care ai ajuns la noi), fără identificatori publicitari individuali;</li>
<li>dacă îți dai acordul în bannerul de cookie-uri și numai dacă aceste servicii sunt activate pe site: date colectate prin instrumente de analiză și publicitate ale unor terți (Google Analytics, Google Ads, Meta). Detalii în <a href="/politica-cookies">Politica de cookies</a>.</li>
</ul>
<p>Nu colectăm în mod intenționat categorii speciale de date (de exemplu date despre sănătate) și te rugăm să nu ni le transmiți.</p>

<h2>3. În ce scopuri și pe ce temeiuri prelucrăm datele</h2>
<table>
<thead><tr><th>Scop</th><th>Temei juridic (Regulamentul (UE) 2016/679 – GDPR)</th></tr></thead>
<tbody>
<tr><td>Răspunsul la solicitări, evaluarea lucrării, întocmirea ofertei, programarea</td><td>art. 6 alin. (1) lit. b) – demersuri la cererea ta înainte de încheierea unui contract</td></tr>
<tr><td>Executarea reparațiilor, comunicarea stadiului lucrării, portalul clientului, garanția lucrărilor</td><td>art. 6 alin. (1) lit. b) – executarea contractului</td></tr>
<tr><td>Gestionarea reparațiilor pe dosar de daună, inclusiv transmiterea către asigurător a documentelor necesare</td><td>art. 6 alin. (1) lit. b) – executarea contractului și solicitarea ta; art. 6 alin. (1) lit. f) – interesul legitim de a deconta reparația</td></tr>
<tr><td>Facturare, evidențe contabile și fiscale, răspunsuri către autorități</td><td>art. 6 alin. (1) lit. c) – obligație legală</td></tr>
<tr><td>Comunicări comerciale prin e-mail către persoane fizice</td><td>art. 6 alin. (1) lit. a) – consimțământ; pentru clienții existenți, art. 6 alin. (1) lit. f) coroborat cu art. 12 alin. (2) din Legea nr. 506/2004</td></tr>
<tr><td>Propuneri comerciale către companii (B2B)</td><td>art. 6 alin. (1) lit. f) – interesul legitim de a ne promova serviciile către mediul de afaceri, cu drept de opoziție în orice moment</td></tr>
<tr><td>Asistentul virtual</td><td>art. 6 alin. (1) lit. b) – răspuns la solicitarea ta; art. 6 alin. (1) lit. f) – îmbunătățirea răspunsurilor</td></tr>
<tr><td>Securitatea site-ului, prevenirea abuzurilor și a mesajelor nesolicitate (spam), statistici proprii anonimizate</td><td>art. 6 alin. (1) lit. f) – interesul legitim de a avea un site sigur și funcțional</td></tr>
<tr><td>Cookie-uri și tehnologii de analiză sau marketing ale unor terți</td><td>art. 6 alin. (1) lit. a) – consimțământ, exprimat prin bannerul de cookie-uri</td></tr>
<tr><td>Păstrarea dovezilor privind consimțământul și solicitările tale privind datele</td><td>art. 6 alin. (1) lit. c) și f) – obligația de a putea demonstra conformitatea</td></tr>
<tr><td>Constatarea, exercitarea sau apărarea unui drept în justiție</td><td>art. 6 alin. (1) lit. f) – interes legitim</td></tr>
</tbody>
</table>
<p>Furnizarea datelor marcate ca obligatorii în formulare este necesară pentru a-ți putea răspunde; fără ele nu putem întocmi o ofertă sau face o programare. Consimțământul pentru comunicări comerciale și pentru cookie-urile opționale este liber: refuzul nu îți afectează accesul la servicii.</p>

<h2>4. Cui dezvăluim datele</h2>
<p>Nu vindem datele tale. Le dezvăluim doar în măsura necesară, următoarelor categorii de destinatari:</p>
<ul>
<li>furnizorul de găzduire a site-ului și a aplicației și furnizorii de servicii IT și de mentenanță;</li>
<li>furnizorul serviciului de e-mail prin care îți trimitem mesajele;</li>
<li>societatea de asigurare care instrumentează dosarul tău de daună, atunci când reparația se face pe dosar și numai pentru documentele necesare acestuia;</li>
<li>furnizori de piese sau colaboratori tehnici, cărora le transmitem de regulă doar datele vehiculului;</li>
<li>furnizorul serviciilor de contabilitate și, dacă este cazul, consultanți juridici;</li>
<li>furnizorul de servicii de inteligență artificială, numai dacă asistentul virtual este activat și doar pentru conținutul conversației;</li>
<li>Google și Meta, numai dacă instrumentele lor sunt activate pe site și numai după consimțământul tău pentru cookie-urile de analiză sau marketing;</li>
<li>autorități și instituții publice, atunci când legea ne obligă.</li>
</ul>
<p>Furnizorii care prelucrează date în numele nostru acționează ca persoane împuternicite, pe baza unui contract și numai conform instrucțiunilor noastre.</p>

<h2>5. Transferuri în afara Spațiului Economic European</h2>
<p>De regulă, datele sunt stocate și prelucrate în Spațiul Economic European. Unii furnizori (de exemplu de servicii de e-mail, de inteligență artificială, de analiză sau de publicitate) pot prelucra date și în afara acestuia. În astfel de situații, transferul se face numai către țări care beneficiază de o decizie a Comisiei Europene privind caracterul adecvat al protecției (inclusiv furnizori certificați în Cadrul UE–SUA privind confidențialitatea datelor) sau pe baza clauzelor contractuale standard aprobate de Comisia Europeană. Poți solicita detalii la {{email}}.</p>

<h2>6. Cât timp păstrăm datele</h2>
<table>
<thead><tr><th>Categorie</th><th>Perioadă de păstrare</th></tr></thead>
<tbody>
<tr><td>Solicitări prin formulare care nu au dus la o colaborare</td><td>12 luni de la primire</td></tr>
<tr><td>Mesaje identificate ca nesolicitate (spam)</td><td>1 lună</td></tr>
<tr><td>Datele clienților, oferte, comenzi de lucru, dosare de daună, corespondență</td><td>pe durata colaborării și încă 3 ani de la ultima lucrare (termenul general de prescripție), dacă legea nu impune un termen mai lung</td></tr>
<tr><td>Facturi și documente financiar-contabile</td><td>pe durata prevăzută de legislația financiar-contabilă (de regulă 5 sau 10 ani, în funcție de document)</td></tr>
<tr><td>Conversații cu asistentul virtual</td><td>6 luni</td></tr>
<tr><td>Linkuri de acces în portalul clientului</td><td>până la expirare; evidența lor se șterge după încă 1 lună</td></tr>
<tr><td>Statistici proprii (evenimente anonimizate)</td><td>14 luni</td></tr>
<tr><td>Jurnale de audit ale aplicației</td><td>24 de luni</td></tr>
<tr><td>Abonați la comunicări comerciale</td><td>până la dezabonare; adresa rămâne apoi pe lista de excludere, pentru a nu mai fi contactată</td></tr>
<tr><td>Date de contact B2B</td><td>cât timp există un interes comercial actual și nu te-ai opus; după opoziție rămâne doar adresa, pe lista de excludere</td></tr>
<tr><td>Dovezi ale consimțământului și solicitări privind datele personale</td><td>3 ani de la retragerea consimțământului, respectiv de la soluționarea solicitării</td></tr>
</tbody>
</table>
<p>Perioadele de mai sus sunt termene maxime de păstrare. După împlinirea lor, ștergem sau anonimizăm datele, astfel încât să nu mai poți fi identificat. Eliminarea se face periodic – prin procese automate ale aplicației sau la revizuirea periodică a evidențelor de către personalul nostru –, astfel că unele date pot rămâne în sistem pentru scurt timp după împlinirea termenului, iar copiile de siguranță se elimină odată cu rotația lor. Poți cere oricând ștergerea datelor tale mai devreme, în condițiile descrise în secțiunea următoare.</p>

<h2>7. Drepturile tale</h2>
<p>Conform GDPR, ai următoarele drepturi:</p>
<ul>
<li><strong>dreptul de acces</strong> – să afli dacă prelucrăm date despre tine și să primești o copie a lor;</li>
<li><strong>dreptul la rectificare</strong> – să ceri corectarea datelor inexacte sau completarea celor incomplete;</li>
<li><strong>dreptul la ștergere</strong> – să ceri ștergerea datelor, în situațiile prevăzute de lege;</li>
<li><strong>dreptul la restricționarea prelucrării</strong>;</li>
<li><strong>dreptul la portabilitatea datelor</strong> – să primești datele furnizate de tine într-un format structurat;</li>
<li><strong>dreptul la opoziție</strong> – să te opui prelucrărilor întemeiate pe interesul nostru legitim, inclusiv, oricând și fără justificare, celor în scop de marketing direct;</li>
<li><strong>dreptul de a-ți retrage consimțământul</strong> în orice moment, fără a afecta prelucrările făcute anterior;</li>
<li><strong>dreptul de a nu face obiectul unei decizii bazate exclusiv pe prelucrarea automată</strong> – nu luăm astfel de decizii cu efecte juridice asupra ta.</li>
</ul>
<h3>Cum îți exerciți drepturile</h3>
<p>Cel mai simplu este să folosești <a href="/gdpr/cerere">formularul pentru solicitări privind datele personale</a>. Ne poți scrie și la <a href="mailto:{{email}}">{{email}}</a> sau la adresa {{address}}. Pentru a proteja datele, îți putem cere să confirmi că ești titularul lor (de exemplu printr-un link trimis la adresa ta de e-mail). Îți răspundem în cel mult o lună de la primirea solicitării; în cazuri complexe, termenul poate fi prelungit cu cel mult două luni, situație despre care te informăm. Exercitarea drepturilor este gratuită.</p>
<h3>Dreptul de a depune o plângere</h3>
<p>Dacă apreciezi că prelucrarea datelor tale încalcă legea, te poți adresa Autorității Naționale de Supraveghere a Prelucrării Datelor cu Caracter Personal (ANSPDCP): B-dul G-ral. Gheorghe Magheru nr. 28–30, sector 1, București, <a href="https://www.dataprotection.ro" rel="noopener">www.dataprotection.ro</a>. Te poți adresa și instanțelor de judecată. Ne-am bucura să ne dai mai întâi ocazia de a lămuri situația.</p>

<h2>8. Cum protejăm datele</h2>
<ul>
<li>conexiunea cu site-ul este criptată (HTTPS);</li>
<li>documentele și fotografiile încărcate sunt păstrate într-un spațiu privat și sunt accesibile numai personalului autorizat;</li>
<li>accesul în sistemul intern se face pe conturi individuale, cu drepturi limitate la atribuțiile fiecărui angajat, iar acțiunile importante sunt jurnalizate;</li>
<li>codurile de acces din linkurile trimise clienților sunt păstrate numai în formă criptografică;</li>
<li>parolele și cheile de acces ale serviciilor conectate sunt stocate criptat;</li>
<li>către instrumentele de analiză nu sunt transmise nume, adrese de e-mail, numere de telefon, numere de înmatriculare sau serii de șasiu.</li>
</ul>

<h2>9. Minori</h2>
<p>Site-ul și serviciile noastre nu se adresează copiilor. Nu colectăm cu bună știință date ale persoanelor sub 16 ani. Dacă afli că un minor ne-a transmis date, scrie-ne și le vom șterge.</p>

<h2>10. Modificări ale politicii</h2>
<p>Putem actualiza această politică atunci când se schimbă serviciile noastre sau legislația. Versiunea în vigoare este cea publicată pe această pagină, cu data ultimei actualizări menționată la început. Modificările importante vor fi semnalate pe site.</p>
HTML,
    ],
    [
        'slug' => 'politica-cookies',
        'title' => 'Politica de cookies',
        'meta_title' => 'Politica de cookies | Plastic and Glass',
        'meta_description' => 'Ce cookie-uri folosește site-ul Plastic and Glass, în ce scop, cât timp sunt păstrate și cum îți poți schimba oricând opțiunile.',
        'excerpt' => 'Lista cookie-urilor și a tehnologiilor similare folosite pe site, pe categorii, și modul în care îți poți gestiona opțiunile.',
        'body' => <<<'HTML'
<p><em>Ultima actualizare: {{updated}}</em></p>
<p>Această politică descrie cookie-urile și tehnologiile similare folosite pe site-ul {{site}}, operat de {{legal_name}} (CUI {{cui}}, {{address}}). Ea completează <a href="/politica-de-confidentialitate">Politica de confidențialitate</a>.</p>

<h2>1. Ce sunt cookie-urile</h2>
<p>Un cookie este un fișier text de mici dimensiuni pe care site-ul îl salvează în browserul tău. Tehnologii similare sunt stocarea locală și stocarea de sesiune ale browserului. Potrivit Legii nr. 506/2004, stocarea de informații pe dispozitivul tău este permisă fără acord numai dacă este strict necesară pentru furnizarea serviciului pe care l-ai cerut; pentru orice altceva avem nevoie de consimțământul tău.</p>

<h2>2. Cum îți exprimi și cum îți schimbi opțiunile</h2>
<p>La prima vizită afișăm un banner cu trei opțiuni la fel de vizibile: „Acceptă toate”, „Respinge toate” și „Personalizează”. Până faci o alegere, folosim doar cookie-urile necesare. Îți poți schimba oricând opțiunea din linkul <a href="#setari-cookie">Setări cookie</a>, aflat și în subsolul fiecărei pagini. Opțiunea este valabilă aproximativ 6 luni; după acest interval sau atunci când această politică se modifică, te întrebăm din nou.</p>
<p>Ca dovadă a alegerii tale, înregistrăm pe serverul nostru categoriile acceptate sau refuzate, data, versiunea politicii și date tehnice minime (tipul browserului și o amprentă criptografică a adresei IP, din care adresa nu poate fi reconstituită).</p>

<h2>3. Cookie-urile pe care le folosim</h2>
<h3>3.1. Necesare (mereu active)</h3>
<table>
<thead><tr><th>Denumire</th><th>Furnizor</th><th>Scop</th><th>Durată</th></tr></thead>
<tbody>
<tr><td><code>{{session_cookie}}</code></td><td>{{brand}}</td><td>Sesiunea de navigare: face legătura între pașii unui formular și păstrează, pe serverul nostru, sursa vizitei (campania sau site-ul de pe care ai venit)</td><td>2 ore de la ultima activitate</td></tr>
<tr><td><code>XSRF-TOKEN</code></td><td>{{brand}}</td><td>Securitate: protejează formularele împotriva trimiterilor frauduloase (CSRF)</td><td>2 ore de la ultima activitate</td></tr>
<tr><td><code>pg_consent</code></td><td>{{brand}}</td><td>Reține opțiunile tale privind cookie-urile și versiunea politicii</td><td>aproximativ 6 luni</td></tr>
<tr><td><code>pg-ai-chat</code> (stocare de sesiune)</td><td>{{brand}}</td><td>Numai dacă folosești asistentul virtual: păstrează conversația deschisă cât timp navighezi pe site</td><td>până la închiderea filei de browser</td></tr>
</tbody>
</table>
<h3>3.2. Preferințe</h3>
<p>În prezent, site-ul nu plasează cookie-uri din această categorie. Am păstrat-o în setări pentru funcții viitoare de confort (de exemplu reținerea unor date completate anterior); dacă vor fi introduse, vor fi enumerate aici și vor fi folosite numai cu acordul tău.</p>
<h3>3.3. Analiză</h3>
<table>
<thead><tr><th>Denumire</th><th>Furnizor</th><th>Scop</th><th>Durată</th></tr></thead>
<tbody>
<tr><td><code>pg_attr</code></td><td>{{brand}}</td><td>Reține prima și ultima sursă din care ai ajuns pe site (parametrii de campanie, site-ul de proveniență, pagina de intrare), pentru a ști ce canale ne aduc solicitări. Nu conține identificatori publicitari.</td><td>90 de zile</td></tr>
<tr><td><code>_ga</code>, <code>_ga_*</code></td><td>Google Ireland Limited (Google Analytics 4)</td><td>Statistici de utilizare a site-ului. Se folosesc numai dacă serviciul este activat pe site.</td><td>până la 2 ani</td></tr>
</tbody>
</table>
<p>Independent de cookie-uri, ținem o statistică proprie, fără stocare pe dispozitivul tău și fără date personale, descrisă în Politica de confidențialitate.</p>
<h3>3.4. Marketing</h3>
<table>
<thead><tr><th>Denumire</th><th>Furnizor</th><th>Scop</th><th>Durată</th></tr></thead>
<tbody>
<tr><td><code>_gcl_au</code>, <code>_gcl_aw</code></td><td>Google Ireland Limited (Google Ads)</td><td>Măsurarea rezultatelor campaniilor publicitare. Se folosesc numai dacă serviciul este activat pe site.</td><td>până la 90 de zile</td></tr>
<tr><td><code>_fbp</code>, <code>_fbc</code></td><td>Meta Platforms Ireland Limited (Meta Pixel)</td><td>Măsurarea campaniilor și afișarea de reclame relevante pe platformele Meta. Se folosesc numai dacă serviciul este activat pe site.</td><td>până la 90 de zile</td></tr>
</tbody>
</table>
<p>Dacă site-ul folosește Google Tag Manager, acesta doar încarcă instrumentele de mai sus și nu plasează cookie-uri proprii. Niciun script al Google sau Meta nu este solicitat de browserul tău înainte de a accepta categoria corespunzătoare. Folosim Google Consent Mode v2: până la acordul tău, toate semnalele de consimțământ sunt setate pe „refuzat”.</p>
<p>Instrumentele de analiză și marketing pot fi dezactivate pe acest site; în acest caz, cookie-urile terților enumerate mai sus nu sunt folosite deloc, indiferent de opțiunea ta. Dacă serviciile Meta sunt active și ți-ai dat acordul pentru categoria Marketing, putem transmite către Meta, de pe serverul nostru, confirmarea unei solicitări trimise, împreună cu adresa de e-mail și numărul de telefon transformate ireversibil (hash), pentru măsurarea campaniilor.</p>

<h2>4. Conținut de la terți</h2>
<p>Harta de pe pagina de contact este încărcată de la Google Maps numai după ce apeși butonul de afișare a hărții; din acel moment, Google poate plasa propriile cookie-uri, conform politicii sale. Linkurile către rețele sociale sunt simple legături: nu încarcă nimic de la acele rețele cât timp rămâi pe site-ul nostru.</p>

<h2>5. Cum controlezi cookie-urile din browser</h2>
<p>Pe lângă setările de pe site, poți șterge sau bloca cookie-urile din setările browserului tău. Blocarea cookie-urilor necesare poate face ca formularele să nu funcționeze corect.</p>

<h2>6. Contact</h2>
<p>Pentru întrebări despre această politică ne poți scrie la <a href="mailto:{{email}}">{{email}}</a>. Drepturile tale privind datele personale și modul de exercitare sunt descrise în <a href="/politica-de-confidentialitate">Politica de confidențialitate</a>.</p>
HTML,
    ],
    [
        'slug' => 'termeni-si-conditii',
        'title' => 'Termeni și condiții',
        'meta_title' => 'Termeni și condiții de utilizare | Plastic and Glass',
        'meta_description' => 'Termenii și condițiile de utilizare a site-ului Plastic and Glass: solicitări de ofertă, acceptarea ofertelor online, portalul clientului, răspundere.',
        'excerpt' => 'Regulile de utilizare a site-ului: solicitări și oferte, acceptarea online, portalul clientului, proprietate intelectuală, răspundere și soluționarea litigiilor.',
        'body' => <<<'HTML'
<p><em>Ultima actualizare: {{updated}}</em></p>

<h2>1. Cine suntem</h2>
<p>Site-ul {{site}} este operat de <strong>{{legal_name}}</strong>, cu sediul în {{address}}, înregistrată la Registrul Comerțului sub nr. {{reg_com}}, cod unic de înregistrare {{cui}}, EUID {{euid}}. Contact: e-mail <a href="mailto:{{email}}">{{email}}</a>, telefon {{phone}}.</p>
<p>Prin folosirea site-ului accepți acești termeni. Dacă nu ești de acord cu ei, te rugăm să nu folosești site-ul.</p>

<h2>2. Ce oferă site-ul</h2>
<p>Site-ul prezintă serviciile atelierului {{brand}} și îți permite să soliciți o ofertă, să transmiți datele unei daune auto, să ceri o programare, să ne contactezi și, dacă ești client, să vezi oferte și stadiul lucrărilor printr-un link personal. Informațiile despre servicii, articolele și răspunsurile la întrebări frecvente au caracter general și nu înlocuiesc evaluarea mașinii tale în atelier.</p>

<h2>3. Solicitări de ofertă și programări</h2>
<ul>
<li>Trimiterea unui formular nu reprezintă încheierea unui contract și nu te obligă la plată.</li>
<li>Estimările făcute pe baza fotografiilor și a descrierii sunt orientative. Oferta fermă se stabilește după constatarea mașinii în atelier și poate fi diferită de estimarea inițială.</li>
<li>O cerere de programare este o propunere; programarea devine fermă numai după ce ți-o confirmăm.</li>
<li>Ești răspunzător pentru corectitudinea datelor transmise și pentru dreptul de a ne transmite documentele și fotografiile încărcate.</li>
<li>Nu este permisă folosirea formularelor pentru mesaje nesolicitate, conținut ilegal ori ofensator sau fișiere dăunătoare; putem bloca astfel de trimiteri.</li>
</ul>

<h2>4. Ofertele transmise și acceptarea lor online</h2>
<p>Ofertele noastre îți sunt transmise în scris și pot fi consultate printr-un link personal. Fiecare ofertă precizează lucrările, prețul și perioada de valabilitate. Contractul de prestări servicii se consideră încheiat atunci când accepți oferta – prin butonul de acceptare din pagina ofertei, în scris sau la sediul nostru – în perioada ei de valabilitate. La acceptarea online înregistrăm data, ora și date tehnice ale acțiunii, ca dovadă a acordului tău.</p>
<p>Dacă pe parcursul lucrării apar defecte sau avarii care nu au putut fi constatate inițial, te informăm și continuăm numai după acordul tău asupra lucrărilor și costurilor suplimentare. La reparațiile pe dosar de daună, lucrările suplimentare pot depinde și de acceptul asigurătorului.</p>
<p><strong>Dreptul de retragere.</strong> Dacă ești consumator și ai acceptat oferta la distanță, ai dreptul să te retragi din contract în termen de 14 zile de la încheierea lui, fără a invoca un motiv, printr-o declarație transmisă la {{email}}. Dacă ai cerut expres ca lucrarea să înceapă în acest termen, datorezi contravaloarea serviciilor prestate până la momentul retragerii, iar după executarea completă a lucrării, începută cu acordul tău expres, dreptul de retragere nu mai poate fi exercitat (O.U.G. nr. 34/2014).</p>

<h2>5. Reparații prin asigurare</h2>
<p>Informațiile de pe site despre asigurările RCA și CASCO sunt generale. Deschiderea dosarului de daună, constatarea oficială, aprobarea și cuantumul despăgubirii aparțin exclusiv asigurătorului. Decontarea directă între atelier și asigurător este posibilă numai în condițiile aplicabile fiecărui dosar de daună, în funcție de asigurător și de tipul poliței. Nu putem promite acceptarea unei daune de către asigurător.</p>

<h2>6. Garanția lucrărilor și reclamații</h2>
<p>Pentru lucrările efectuate acordăm garanție, în condițiile comunicate în scris pentru fiecare lucrare, la predarea vehiculului. Consumatorii beneficiază, în toate cazurile, de drepturile prevăzute de legislația privind protecția consumatorilor. Reclamațiile privind o lucrare pot fi transmise la <a href="mailto:{{email}}">{{email}}</a>, la telefon {{phone}} sau la sediul nostru; îți răspundem în cel mult 30 de zile.</p>

<h2>7. Portalul clientului</h2>
<p>Linkul de acces la oferta sau la lucrarea ta este personal. Te rugăm să nu îl transmiți altor persoane: oricine deține linkul poate vedea informațiile respective. Linkurile expiră după o perioadă limitată; dacă ai nevoie de un link nou sau crezi că linkul tău a ajuns la altcineva, anunță-ne.</p>

<h2>8. Asistentul virtual</h2>
<p>Dacă este disponibil, asistentul virtual oferă răspunsuri generate automat, cu caracter informativ. Acestea pot conține erori și nu reprezintă o ofertă, un diagnostic sau o consultanță tehnică ori juridică. Informațiile obligatorii pentru noi sunt cele confirmate de personalul atelierului.</p>

<h2>9. Proprietate intelectuală</h2>
<p>Textele, fotografiile, elementele grafice, sigla și structura site-ului aparțin {{legal_name}} sau sunt folosite cu acordul titularilor și sunt protejate de legislația privind drepturile de autor și mărcile. Poți consulta și distribui linkuri către paginile site-ului; copierea, reproducerea sau folosirea conținutului în scop comercial fără acordul nostru scris nu este permisă.</p>

<h2>10. Răspundere</h2>
<p>Depunem eforturi ca informațiile de pe site să fie corecte și actuale și ca site-ul să funcționeze fără întreruperi, însă nu putem garanta lipsa oricărei erori sau disponibilitatea permanentă. În limitele permise de lege, nu răspundem pentru prejudicii rezultate din folosirea informațiilor generale de pe site în locul unei evaluări în atelier, din întreruperi temporare ale site-ului sau din conținutul site-urilor terțe către care trimitem. Nimic din acești termeni nu limitează răspunderea noastră pentru serviciile de reparații prestate și nici drepturile pe care legea le acordă consumatorilor.</p>

<h2>11. Date personale și cookie-uri</h2>
<p>Prelucrarea datelor personale este descrisă în <a href="/politica-de-confidentialitate">Politica de confidențialitate</a>, iar utilizarea cookie-urilor în <a href="/politica-cookies">Politica de cookies</a>.</p>

<h2>12. Protecția consumatorilor și soluționarea litigiilor</h2>
<p>Ne dorim să rezolvăm orice nemulțumire direct și pe cale amiabilă: scrie-ne la <a href="mailto:{{email}}">{{email}}</a>. Dacă ești consumator, ai și următoarele posibilități:</p>
<ul>
<li>te poți adresa Autorității Naționale pentru Protecția Consumatorilor (ANPC): <a href="https://anpc.ro" rel="noopener">anpc.ro</a>;</li>
<li>poți apela la soluționarea alternativă a litigiilor (SAL), procedură gestionată de ANPC: <a href="https://reclamatiisal.anpc.ro/" rel="noopener">reclamatiisal.anpc.ro</a>;</li>
<li>informații despre soluționarea online a litigiilor la nivelul Uniunii Europene găsești pe pagina Comisiei Europene: <a href="https://consumer-redress.ec.europa.eu/index_ro" rel="noopener">consumer-redress.ec.europa.eu</a>.</li>
</ul>

<h2>13. Legea aplicabilă</h2>
<p>Acești termeni sunt guvernați de legea română. Litigiile care nu pot fi rezolvate amiabil sunt de competența instanțelor române; consumatorii beneficiază de regulile de competență prevăzute de lege în favoarea lor.</p>

<h2>14. Modificări</h2>
<p>Putem actualiza acești termeni. Versiunea aplicabilă este cea publicată pe această pagină la data folosirii site-ului; ofertele deja acceptate rămân supuse condițiilor de la data acceptării.</p>
HTML,
    ],
    [
        'slug' => 'drepturile-tale-gdpr',
        'title' => 'Drepturile tale privind datele personale',
        'meta_title' => 'Drepturile tale GDPR și cum le exerciți | Plastic and Glass',
        'meta_description' => 'Ce drepturi ai asupra datelor tale personale prelucrate de Plastic and Glass și cum trimiți o cerere de acces, rectificare, ștergere sau opoziție.',
        'excerpt' => 'Acces, rectificare, ștergere, restricționare, portabilitate, opoziție: ce înseamnă fiecare drept și cum trimiți o solicitare.',
        'body' => <<<'HTML'
<p>Datele tale îți aparțin. Regulamentul general privind protecția datelor (GDPR) îți dă mai multe drepturi față de orice organizație care îți prelucrează datele, inclusiv față de {{legal_name}}. Mai jos le găsești explicate pe scurt, împreună cu modul în care le poți exercita.</p>
<h2>Ce poți solicita</h2>
<ul>
<li><strong>Acces:</strong> confirmarea că prelucrăm date despre tine și o copie a acestora.</li>
<li><strong>Rectificare:</strong> corectarea datelor greșite sau completarea celor incomplete.</li>
<li><strong>Ștergere:</strong> ștergerea datelor, atunci când nu mai există un temei pentru păstrarea lor. Unele date nu pot fi șterse imediat – de exemplu facturile, pe care legea ne obligă să le păstrăm.</li>
<li><strong>Restricționare:</strong> limitarea temporară a prelucrării, de pildă cât timp verificăm o contestație.</li>
<li><strong>Portabilitate:</strong> primirea datelor furnizate de tine într-un format structurat, care poate fi citit automat.</li>
<li><strong>Opoziție:</strong> încetarea prelucrărilor bazate pe interesul nostru legitim, inclusiv a oricărui mesaj de marketing.</li>
<li><strong>Retragerea consimțământului:</strong> pentru comunicări comerciale sau cookie-uri opționale, oricând.</li>
</ul>
<h2>Cum trimiți o solicitare</h2>
<ol>
<li>Completează <a href="/gdpr/cerere">formularul pentru solicitări privind datele personale</a> și alege tipul cererii.</li>
<li>Confirmă solicitarea din mesajul primit pe e-mail. Este o măsură de siguranță: ne asigurăm că cererea vine de la titularul datelor.</li>
<li>Primești răspunsul în cel mult o lună. În cazuri complexe, termenul poate fi prelungit cu cel mult două luni și te anunțăm despre aceasta.</li>
</ol>
<p>Dacă preferi, ne poți scrie la <a href="mailto:{{email}}">{{email}}</a> sau la adresa {{address}}. Exercitarea drepturilor este gratuită.</p>
<h2>Dezabonarea de la e-mailuri</h2>
<p>Fiecare mesaj comercial pe care îl trimitem conține un link de dezabonare, care funcționează imediat, fără alte formalități.</p>
<h2>Cookie-uri</h2>
<p>Opțiunile privind cookie-urile se pot schimba oricând din linkul <a href="#setari-cookie">Setări cookie</a>.</p>
<h2>Dacă nu ești mulțumit de răspuns</h2>
<p>Poți depune o plângere la Autoritatea Națională de Supraveghere a Prelucrării Datelor cu Caracter Personal (ANSPDCP), <a href="https://www.dataprotection.ro" rel="noopener">www.dataprotection.ro</a>. Informații complete despre prelucrarea datelor găsești în <a href="/politica-de-confidentialitate">Politica de confidențialitate</a>.</p>
HTML,
    ],
];
