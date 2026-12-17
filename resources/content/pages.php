<?php

/**
 * Initial CMS pages (Romanian). `blocks` follow docs/internal/HOME_SECTIONS_CONTRACT.md (pages.blocks).
 * Facts: only those confirmed by the company (activity since 2002, warranty for the work performed, certified
 * materials, free consultation, direct settlement where the claim allows it). No insurer names, prices or durations.
 */
return [
    [
        'slug' => 'despre-noi',
        'title' => 'Despre Plastic and Glass',
        'template' => 'default',
        'meta_title' => 'Despre noi: atelier auto din 2002 | Plastic and Glass',
        'meta_description' => 'Plastic and Glass este un atelier auto din Târgu Mureș, activ din 2002: tinichigerie, vopsitorie, parbrize, bare de protecție și mecanică.',
        'excerpt' => 'Un atelier auto din Târgu Mureș, activ din 2002, în care caroseria, vopsitoria, parbrizele și mecanica se lucrează sub același acoperiș.',
        'body' => <<<'HTML'
<p>Plastic and Glass este un atelier auto din Târgu Mureș, înființat în 2002. De atunci reparăm mașini lovite, zgâriate sau uzate și le redăm proprietarilor în stare bună de drum: tinichigerie, vopsitorie, reparații de bare și piese din plastic, parbrize, mecanică și diagnoză.</p>
<h2>Ce facem</h2>
<p>Numele atelierului vine de la două dintre specializările cu care am pornit: repararea pieselor din plastic și lucrul cu geamurile auto. În timp, li s-au adăugat celelalte lucrări de care are nevoie o mașină după un accident, astfel încât astăzi o reparație completă – de la constatare până la vopsit și reglajele finale – se poate face în același loc. Lista completă este pe pagina <a href="/servicii">Servicii</a>.</p>
<h2>Cum lucrăm</h2>
<p>Suntem o echipă de tehnicieni pasionați de mașini și credem că o reparație bună începe cu o discuție clară. Îți explicăm ce am constatat, ce variante de reparație există și ce presupune fiecare. Nu începem o lucrare fără acordul tău, iar dacă pe parcurs apare ceva neprevăzut, afli înainte de a merge mai departe.</p>
<h2>Reparații prin asigurare</h2>
<p>O bună parte dintre mașinile care ajung la noi au un dosar de daună deschis. Cunoaștem pașii unui astfel de dosar și te ajutăm să îi parcurgi: ce documente se cer de obicei, cum decurge constatarea, ce se întâmplă când la demontare apar avarii suplimentare. Detalii găsești pe paginile <a href="/reparatii-prin-asigurare">Reparații prin asigurare</a> și <a href="/dosare-de-dauna">Dosare de daună</a>.</p>
<h2>Unde ne găsești</h2>
<p>Atelierul se află în Târgu Mureș, pe Strada Livezeni nr. 2. Pentru o evaluare, <a href="/cerere-oferta">trimite-ne fotografiile mașinii</a>, <a href="/programari">programează o vizită</a> sau folosește datele de pe pagina de <a href="/contact">contact</a>. Imagini din atelier găsești în <a href="/galerie-foto">galeria foto</a>.</p>
HTML,
        'blocks' => [
            [
                'type' => 'features',
                'title' => 'Ce înseamnă calitate pentru noi',
                'items' => [
                    ['title' => 'Experiență și competență', 'text' => 'Lucrăm din 2002 pe mașini de toate tipurile; fiecare lucrare este făcută de tehnicieni care cunosc meseria.', 'icon' => 'tools'],
                    ['title' => 'Materiale certificate', 'text' => 'Folosim materiale și echipamente potrivite fiecărei lucrări, de la adezivii de parbriz la vopsele și lacuri.', 'icon' => 'shield'],
                    ['title' => 'Transparență și comunicare', 'text' => 'Îți explicăm ce am găsit și ce variante ai. Consultanța inițială este gratuită.', 'icon' => 'document'],
                    ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Răspundem pentru munca noastră; condițiile de garanție îți sunt comunicate pentru fiecare lucrare.', 'icon' => 'check'],
                ],
            ],
            [
                'type' => 'cta',
                'title' => 'Ai o mașină de reparat?',
                'text' => 'Trimite-ne câteva fotografii și descrie pe scurt problema. Revenim cu o evaluare.',
                'cta_label' => 'Solicită o ofertă',
                'cta_url' => '/cerere-oferta',
            ],
        ],
    ],
    [
        'slug' => 'reparatii-prin-asigurare',
        'title' => 'Reparații auto prin asigurare (RCA și CASCO)',
        'template' => 'default',
        'meta_title' => 'Reparații prin asigurare RCA și CASCO | Plastic and Glass',
        'meta_description' => 'Cum decurge o reparație prin asigurare la Plastic and Glass, Târgu Mureș: RCA sau CASCO, documente necesare, pași și rolul asigurătorului.',
        'excerpt' => 'Ai o daună auto? Îți explicăm, pas cu pas, cum decurge reparația prin RCA sau CASCO, ce face atelierul și ce hotărăște asigurătorul.',
        'body' => <<<'HTML'
<p>După un accident, pe lângă stresul în sine, apare o întrebare practică: cine plătește reparația și ce am de făcut? Pe această pagină găsești o explicație generală a celor două situații obișnuite – RCA și CASCO – și a felului în care te putem ajuta. Regulile concrete țin de polița ta și de asigurător; informațiile de mai jos sunt orientative.</p>
<h2>RCA sau CASCO: pe ce poliță se repară mașina</h2>
<h3>Dauna pe RCA</h3>
<p>Asigurarea RCA este obligatorie și acoperă prejudiciile pe care șoferul vinovat le produce altor persoane. Dacă nu ești vinovat de accident, reparația mașinii tale se despăgubește, de regulă, din polița RCA a celui vinovat. Dacă polița ta RCA include clauza de decontare directă, te poți adresa propriului asigurător, în condițiile prevăzute de aceasta.</p>
<h3>Dauna pe CASCO</h3>
<p>CASCO este o asigurare facultativă, care acoperă daunele propriei mașini, în limitele și cu excluderile din contract – inclusiv atunci când ești vinovat sau când autorul nu este cunoscut. Contează ce riscuri sunt acoperite, dacă există franșiză și ce condiții pune asigurătorul privind unitatea reparatoare.</p>
<h2>Ce documente se cer de obicei</h2>
<ul>
<li>actul de identitate al proprietarului sau al utilizatorului mașinii;</li>
<li>certificatul de înmatriculare (talonul) și, uneori, cartea de identitate a vehiculului;</li>
<li>permisul de conducere al șoferului implicat;</li>
<li>documentul accidentului: constatarea amiabilă sau documentele eliberate de poliție;</li>
<li>polița de asigurare în baza căreia se deschide dosarul;</li>
<li>pentru firme: împuternicire și datele societății.</li>
</ul>
<p>Lista exactă este stabilită de fiecare asigurător și poate diferi de la un caz la altul.</p>
<h2>Ce face atelierul și ce hotărăște asigurătorul</h2>
<p><strong>Atelierul</strong> evaluează tehnic mașina, întocmește devizul de reparație, semnalează avariile descoperite la demontare, execută reparația și eliberează documentele lucrării.</p>
<p><strong>Asigurătorul</strong> deschide dosarul de daună, face constatarea oficială, stabilește dacă și în ce limite se acordă despăgubirea și efectuează plata. Aprobarea despăgubirii nu depinde de atelier și nu poate fi promisă de acesta.</p>
<h2>Decontarea reparației</h2>
<p>Reparația poate fi plătită de tine și recuperată ulterior de la asigurător sau poate fi decontată direct între atelier și asigurător. Decontarea directă este posibilă în condițiile aplicabile fiecărui dosar de daună, în funcție de asigurător și de tipul poliței. Îți spunem de la început ce variantă se aplică în situația ta.</p>
<p>Pașii unui dosar, în ordine, sunt descriși pe pagina <a href="/dosare-de-dauna">Dosare de daună</a>. Pentru lucrarea propriu-zisă vezi <a href="/servicii/reparatii-caroserie">reparații caroserie după accident</a> și <a href="/servicii/constatare-auto">constatare auto</a>.</p>
HTML,
        'blocks' => [
            [
                'type' => 'steps',
                'title' => 'Cum decurge o reparație prin asigurare',
                'items' => [
                    ['title' => 'Ne trimiți fotografiile și datele daunei', 'text' => 'Fotografii ale avariei, câteva date despre mașină și despre accident. Îți spunem ce urmează.', 'icon' => 'camera'],
                    ['title' => 'Se deschide dosarul de daună', 'text' => 'Avizezi dauna la asigurător și primești un număr de dosar. Îți explicăm ce documente se cer de obicei.', 'icon' => 'document'],
                    ['title' => 'Constatarea', 'text' => 'Asigurătorul constată avariile. Dacă la demontare apar piese afectate suplimentar, solicităm o constatare suplimentară.', 'icon' => 'claim'],
                    ['title' => 'Reparația', 'text' => 'După acceptul necesar, reparăm mașina: caroserie, vopsitorie, parbrize, mecanică.', 'icon' => 'tools'],
                    ['title' => 'Predarea și decontarea', 'text' => 'Primești mașina și documentele lucrării. Plata se face conform variantei stabilite pentru dosarul tău.', 'icon' => 'check'],
                ],
            ],
            [
                'type' => 'notice',
                'title' => 'Bine de știut',
                'text' => 'Informațiile de pe această pagină sunt generale. Drepturile și obligațiile tale rezultă din contractul de asigurare și din legislația în vigoare; pentru situația ta concretă, verifică polița sau întreabă asigurătorul.',
            ],
            [
                'type' => 'faq',
                'title' => 'Întrebări despre reparațiile prin asigurare',
                'items' => [
                    ['question' => 'Pot alege eu service-ul în care repar mașina?', 'answer' => 'Pe RCA, persoana păgubită își poate alege, de regulă, unitatea reparatoare. Pe CASCO, condițiile sunt cele din contractul tău. Verifică polița sau întreabă asigurătorul.'],
                    ['question' => 'Trebuie să plătesc eu reparația și să recuperez apoi banii?', 'answer' => 'Nu neapărat. Decontarea directă între atelier și asigurător este posibilă în condițiile aplicabile fiecărui dosar de daună, în funcție de asigurător și de tipul poliței. Îți spunem de la început ce variantă se aplică.'],
                    ['question' => 'Puteți garanta că asigurătorul aprobă reparația?', 'answer' => 'Nu. Decizia privind despăgubirea aparține exclusiv asigurătorului. Noi ne ocupăm de partea tehnică și de documentele reparației.'],
                    ['question' => 'Ce se întâmplă dacă la demontare apar și alte avarii?', 'answer' => 'Oprim lucrul pe zona respectivă, documentăm avariile și solicităm asigurătorului o constatare suplimentară, înainte de a continua.'],
                    ['question' => 'Pot începe fără să vin la atelier?', 'answer' => 'Da. Trimite fotografiile avariei și datele de bază prin formularul de daună; te contactăm pentru evaluare și programare.'],
                ],
            ],
            [
                'type' => 'cta',
                'title' => 'Ai o daună auto?',
                'text' => 'Trimite-ne fotografiile și solicită o evaluare.',
                'cta_label' => 'Trimite fotografiile avariei',
                'cta_url' => '/reparatii-prin-asigurare/solicitare',
            ],
        ],
    ],
    [
        'slug' => 'dosare-de-dauna',
        'title' => 'Dosare de daună: pașii, de la accident la reparație',
        'template' => 'default',
        'meta_title' => 'Dosar de daună auto: pașii de urmat | Plastic and Glass',
        'meta_description' => 'Pașii unui dosar de daună auto, de la avizare și constatare până la reparație și plată, explicați de atelierul Plastic and Glass din Târgu Mureș.',
        'excerpt' => 'De la avizarea daunei până la ridicarea mașinii reparate: pașii obișnuiți ai unui dosar de daună și locul atelierului în fiecare dintre ei.',
        'body' => <<<'HTML'
<p>Un dosar de daună are mai mulți pași și mai mulți participanți: tu, asigurătorul și atelierul. Mai jos sunt etapele obișnuite, în ordinea în care apar de regulă. Fiecare asigurător are propriile proceduri, așa că unele detalii pot fi diferite în cazul tău.</p>
<h2>Pașii unui dosar de daună</h2>
<ol>
<li><strong>Avizarea daunei.</strong> După accident, anunți dauna la asigurător: completezi cererea de despăgubire și oferi informații despre eveniment și despre avariile mașinii.</li>
<li><strong>Constatarea.</strong> Un reprezentant al asigurătorului examinează mașina sau fotografiile ei și consemnează avariile. În multe cazuri, constatarea se poate face și la atelier.</li>
<li><strong>Analiza dosarului.</strong> Asigurătorul verifică documentele și împrejurările și hotărăște dacă dauna se despăgubește și în ce limite.</li>
<li><strong>Alegerea atelierului.</strong> Stabilești unde se repară mașina. Poți veni la noi cu dosarul deschis sau chiar înainte, pentru îndrumare.</li>
<li><strong>Evaluarea reparației.</strong> Pe baza constatării, atelierul întocmește devizul: piesele și operațiunile necesare.</li>
<li><strong>Constatarea suplimentară.</strong> Dacă la demontare apar avarii care nu s-au văzut inițial, atelierul le documentează și cere asigurătorului acceptul pentru ele.</li>
<li><strong>Reparația.</strong> Mașina este reparată conform constatărilor: lucrări de caroserie, înlocuiri de piese, vopsitorie, reglaje.</li>
<li><strong>Verificarea și predarea.</strong> La final, mașina este verificată și predată proprietarului, împreună cu documentele lucrării.</li>
<li><strong>Documentele și plata.</strong> Atelierul emite factura și documentele reparației; plata se face de către asigurător sau de către tine, potrivit variantei stabilite pentru dosar.</li>
</ol>
<h2>Cu ce te ajutăm</h2>
<ul>
<li>îți explicăm pașii și documentele cerute de obicei, înainte să începi;</li>
<li>evaluăm mașina și pregătim devizul de reparație;</li>
<li>ținem legătura cu asigurătorul pentru constatările suplimentare;</li>
<li>te ținem la curent cu stadiul reparației.</li>
</ul>
<p>Decontarea directă cu asigurătorul este posibilă în condițiile aplicabile fiecărui dosar de daună, în funcție de asigurător și de tipul poliței. Hotărârea privind despăgubirea aparține asigurătorului.</p>
<p>Diferențele dintre RCA și CASCO sunt explicate pe pagina <a href="/reparatii-prin-asigurare">Reparații prin asigurare</a>, iar evaluarea tehnică a mașinii pe pagina <a href="/servicii/constatare-auto">Constatare auto</a>.</p>
HTML,
        'blocks' => [
            [
                'type' => 'cta',
                'title' => 'Ai deja un dosar de daună sau urmează să deschizi unul?',
                'text' => 'Trimite-ne fotografiile avariei și numărul dosarului, dacă există. Te contactăm pentru pașii următori.',
                'cta_label' => 'Trimite fotografiile avariei',
                'cta_url' => '/reparatii-prin-asigurare/solicitare',
            ],
        ],
    ],
    [
        'slug' => 'solutii-pentru-companii',
        'title' => 'Soluții de reparații auto pentru companii',
        'template' => 'default',
        'meta_title' => 'Reparații auto pentru companii | Plastic and Glass',
        'meta_description' => 'Reparații și întreținere pentru mașinile companiei tale în Târgu Mureș: un singur atelier pentru caroserie, parbrize, mecanică și daune.',
        'excerpt' => 'Un singur atelier pentru mașinile companiei: caroserie, vopsitorie, parbrize, mecanică și reparații pe dosar de daună, cu o persoană de contact.',
        'body' => <<<'HTML'
<p>Pentru o firmă, o mașină oprită înseamnă livrări amânate, întâlniri mutate sau un angajat fără instrument de lucru. Plastic and Glass lucrează din 2002 în Târgu Mureș și poate prelua reparațiile și întreținerea autovehiculelor companiei tale, indiferent dacă ai două mașini sau câteva zeci.</p>
<h2>Ce putem prelua</h2>
<ul>
<li>reparații de caroserie și vopsitorie după accidente sau daune de parcare;</li>
<li>reparații și înlocuiri de parbrize, inclusiv montaj la sediul firmei, în Târgu Mureș;</li>
<li>reparații de bare și piese din plastic;</li>
<li>mecanică, întreținere periodică și diagnosticare;</li>
<li>reparații pe dosare de daună RCA și CASCO.</li>
</ul>
<h2>Cum colaborăm</h2>
<p>Stabilim de la început cine solicită lucrările, cine le aprobă și cum se transmit documentele. Pentru fiecare mașină primești constatarea și oferta înainte de reparație, iar la final documentele lucrării, pentru evidența internă. Dacă mașinile sunt în leasing sau au condiții speciale de la finanțator ori asigurător, ținem cont de ele.</p>
<h2>Cui ne adresăm</h2>
<p>Firmelor cu autoturisme de serviciu, companiilor de distribuție și de servicii cu autoutilitare, firmelor de transport de persoane, școlilor de șoferi, companiilor de închirieri și oricărei organizații care are nevoie de mașini funcționale și arătând îngrijit.</p>
<p>Dacă administrezi un parc mai mare, vezi și pagina dedicată <a href="/flote-auto">flotelor auto</a>. Pentru o discuție, scrie-ne prin pagina de <a href="/contact">contact</a> și spune-ne câte vehicule ai și de ce lucrări ai nevoie.</p>
HTML,
        'blocks' => [
            [
                'type' => 'features',
                'title' => 'De ce un singur atelier',
                'items' => [
                    ['title' => 'O singură persoană de contact', 'text' => 'Știi cui te adresezi pentru orice mașină și orice lucrare.', 'icon' => 'phone'],
                    ['title' => 'Toate lucrările în același loc', 'text' => 'Caroserie, vopsitorie, parbrize și mecanică, fără drumuri între service-uri.', 'icon' => 'tools'],
                    ['title' => 'Documente pentru evidență', 'text' => 'Constatare, ofertă și documentele lucrării pentru fiecare vehicul.', 'icon' => 'document'],
                    ['title' => 'Dosare de daună', 'text' => 'Sprijin pentru daunele RCA și CASCO ale mașinilor firmei.', 'icon' => 'claim'],
                ],
            ],
            [
                'type' => 'cta',
                'title' => 'Hai să discutăm despre mașinile companiei tale',
                'text' => 'Spune-ne câte vehicule ai și ce tip de lucrări te interesează.',
                'cta_label' => 'Contactează-ne',
                'cta_url' => '/contact',
            ],
        ],
    ],
    [
        'slug' => 'flote-auto',
        'title' => 'Întreținere și reparații pentru flote auto',
        'template' => 'default',
        'meta_title' => 'Reparații și întreținere flote auto | Plastic and Glass',
        'meta_description' => 'Servicii pentru flote auto în Târgu Mureș: reparații de caroserie, parbrize, mecanică și întreținere preventivă, cu evidență pe fiecare vehicul.',
        'excerpt' => 'Pentru administratorii de flote: reparații rapide de organizat, întreținere preventivă și evidență pe fiecare vehicul.',
        'body' => <<<'HTML'
<p>O flotă bine întreținută înseamnă mai puține opriri neplanificate și costuri mai ușor de anticipat. Atelierul Plastic and Glass din Târgu Mureș preia lucrările de caroserie, parbrize și mecanică pentru flote de autoturisme și autoutilitare.</p>
<h2>Lucrări frecvente la mașinile de flotă</h2>
<ul>
<li><strong>Daune de caroserie:</strong> lovituri de parcare, zgârieturi, bare și oglinzi rupte – inevitabile la mașinile care circulă zilnic.</li>
<li><strong>Parbrize:</strong> ciobituri reparate la timp, înainte să devină fisuri, și înlocuiri atunci când este necesar.</li>
<li><strong>Întreținere periodică:</strong> revizii, frâne, suspensie, verificări înainte de sezonul rece.</li>
<li><strong>Diagnosticare:</strong> martori aprinși, funcționare neregulată, verificări după accident.</li>
<li><strong>Pregătirea pentru predare:</strong> remedierea daunelor la finalul unui contract de leasing sau înainte de revânzare.</li>
</ul>
<h2>Întreținere preventivă</h2>
<p>Costă mai puțin să previi decât să repari. O ciobitură de parbriz, o bară fisurată sau un zgomot la suspensie rezolvate din timp evită reparații mai ample și zile în care mașina stă pe loc. Putem stabili împreună un calendar de verificări pentru vehiculele tale, în funcție de rulaj și de modul de utilizare.</p>
<h2>Cum lucrăm cu administratorii de flote</h2>
<p>Programăm mașinile astfel încât să nu lipsească mai multe în același timp, comunicăm stadiul fiecărei lucrări și transmitem documentele pe fiecare vehicul. Pentru daunele asigurate, urmăm pașii descriși pe pagina <a href="/reparatii-prin-asigurare">Reparații prin asigurare</a>.</p>
<p>Vezi și <a href="/solutii-pentru-companii">soluțiile pentru companii</a> sau scrie-ne prin pagina de <a href="/contact">contact</a>.</p>
HTML,
        'blocks' => [
            [
                'type' => 'steps',
                'title' => 'Cum începem',
                'items' => [
                    ['title' => 'Ne spui despre flotă', 'text' => 'Numărul și tipul vehiculelor, rulajul și problemele recurente.', 'icon' => 'fleet'],
                    ['title' => 'Stabilim modul de lucru', 'text' => 'Cine solicită, cine aprobă, cum programăm mașinile.', 'icon' => 'calendar'],
                    ['title' => 'Preluăm lucrările', 'text' => 'Reparații la nevoie și verificări planificate.', 'icon' => 'tools'],
                    ['title' => 'Primești evidența', 'text' => 'Documentele fiecărei lucrări, pe vehicul.', 'icon' => 'document'],
                ],
            ],
            [
                'type' => 'cta',
                'title' => 'Administrezi o flotă auto?',
                'text' => 'Scrie-ne câteva detalii și revenim cu o propunere de colaborare.',
                'cta_label' => 'Contactează-ne',
                'cta_url' => '/contact',
            ],
        ],
    ],
];
