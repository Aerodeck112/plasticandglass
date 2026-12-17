<?php

/**
 * Homepage slides and sections, menus and general FAQs (Romanian).
 * Shapes follow docs/internal/HOME_SECTIONS_CONTRACT.md. Only owner-confirmed claims are used.
 */
return [
    'slides' => [
        [
            'title' => 'Tinichigerie și vopsitorie auto în Târgu Mureș',
            'subtitle' => 'Atelier de caroserie din 2002',
            'text' => 'Reparăm caroseria și refacem vopseaua după avarii mici sau mari. Trimite-ne câteva fotografii și primești o evaluare.',
            'cta_label' => 'Solicită o ofertă',
            'cta_url' => '/cerere-oferta',
            'secondary_cta_label' => 'Vezi serviciile',
            'secondary_cta_url' => '/servicii',
            'media' => 'autoturism-stand-redresare-caroserie.jpg',
            'service' => 'tinichigerie-auto',
        ],
        [
            'title' => 'Parbriz ciobit sau fisurat?',
            'subtitle' => 'Reparații și înlocuiri de parbrize',
            'text' => 'Evaluăm dacă parbrizul poate fi reparat sau trebuie înlocuit. Montajul se poate face și la locația ta.',
            'cta_label' => 'Repară parbrizul',
            'cta_url' => '/servicii/reparatii-parbrize',
            'secondary_cta_label' => 'Înlocuire parbriz',
            'secondary_cta_url' => '/servicii/inlocuire-parbrize',
            'media' => null,
            'service' => 'reparatii-parbrize',
        ],
        [
            'title' => 'Bare de protecție și elemente din plastic',
            'subtitle' => 'Reparăm atunci când se poate, înlocuim când este nevoie',
            'text' => 'Fisuri, zgârieturi, prinderi rupte: trimite fotografiile avariei și îți spunem ce soluție se potrivește.',
            'cta_label' => 'Trimite fotografiile avariei',
            'cta_url' => '/cerere-oferta',
            'secondary_cta_label' => 'Reparații bare',
            'secondary_cta_url' => '/servicii/reparatii-bare-protectie',
            'media' => 'autoturism-negru-bara-spate-demontata.jpg',
            'service' => 'reparatii-bare-protectie',
        ],
        [
            'title' => 'Mecanică și diagnosticare auto',
            'subtitle' => 'Aflăm cauza înainte de a schimba piese',
            'text' => 'Martor aprins în bord sau un zgomot nou? Programează o evaluare în atelier.',
            'cta_label' => 'Programează o evaluare',
            'cta_url' => '/programari',
            'secondary_cta_label' => 'Diagnosticare auto',
            'secondary_cta_url' => '/servicii/diagnosticare-auto',
            'media' => 'autoturism-gri-pe-elevator.jpg',
            'service' => 'diagnosticare-auto',
        ],
        [
            'title' => 'Ai o daună auto?',
            'subtitle' => 'Reparații prin asigurare RCA și CASCO',
            'text' => 'Trimite-ne fotografiile și documentele pe care le ai. Îți explicăm pașii dosarului de daună și ne ocupăm de reparație.',
            'cta_label' => 'Ai o daună auto?',
            'cta_url' => '/reparatii-prin-asigurare/solicitare',
            'secondary_cta_label' => 'Cum funcționează',
            'secondary_cta_url' => '/reparatii-prin-asigurare',
            'media' => 'autoturism-alb-avarie-frontala.jpg',
            'service' => null,
        ],
    ],

    'home_sections' => [
        'services' => [
            'title' => 'Servicii auto într-un singur atelier',
            'subtitle' => 'De la caroserie și vopsitorie la parbrize, mecanică și diagnosticare.',
            'content' => ['cta_label' => 'Toate serviciile', 'cta_url' => '/servicii'],
        ],
        'insurance' => [
            'title' => 'Ai o daună auto? Trimite-ne fotografiile și solicită o evaluare.',
            'subtitle' => null,
            'content' => [
                'text' => 'Reparăm autovehicule avariate pe dosare de daună RCA și CASCO. Îți spunem de ce documente este nevoie și te ținem la curent cu stadiul reparației.',
                'items' => [
                    ['title' => 'Trimiți fotografiile', 'text' => 'Câteva imagini cu avaria și, dacă le ai, documentele accidentului.', 'icon' => 'camera'],
                    ['title' => 'Primești pașii de urmat', 'text' => 'Te contactăm și îți explicăm ce presupune dosarul în situația ta.', 'icon' => 'document'],
                    ['title' => 'Reparăm mașina', 'text' => 'După constatare și acceptul asigurătorului, programăm reparația.', 'icon' => 'tools'],
                ],
                'cta_label' => 'Trimite fotografiile',
                'cta_url' => '/reparatii-prin-asigurare/solicitare',
                'secondary_cta_label' => 'Despre reparațiile prin asigurare',
                'secondary_cta_url' => '/reparatii-prin-asigurare',
                'note' => 'Decontarea directă este posibilă numai în condițiile aplicabile fiecărui dosar de daună, în funcție de asigurător și de tipul poliței.',
            ],
        ],
        'interactive' => [
            'title' => 'Ce s-a întâmplat cu mașina ta?',
            'subtitle' => 'Alege zona avariată și vezi cum te putem ajuta.',
            'content' => ['items' => ['windshield', 'bumper', 'bodywork', 'diagnostic']],
        ],
        'before_after' => [
            'title' => 'Înainte și după',
            'subtitle' => 'Fotografii reale din atelier.',
            'content' => ['limit' => 3, 'cta_label' => 'Vezi toate lucrările', 'cta_url' => '/inainte-si-dupa'],
        ],
        'workshop' => [
            'title' => 'Atelierul nostru din Târgu Mureș',
            'subtitle' => null,
            'content' => [
                'text' => 'Plastic and Glass repară autovehicule din 2002. În același atelier facem tinichigerie, vopsitorie, reparații de bare și de elemente din plastic, lucrări la parbrize, mecanică și diagnosticare.',
                'items' => [
                    ['title' => 'Stand de redresare a caroseriei', 'text' => 'Pentru lucrările de tinichigerie care cer readucerea structurii la cotele corecte.', 'icon' => 'bodywork'],
                    ['title' => 'Vopsitorie cu preparare a culorii', 'text' => 'Nuanța este pregătită în atelier, pe baza codului de culoare al mașinii.', 'icon' => 'paint'],
                    ['title' => 'Elevatoare și diagnoză', 'text' => 'Verificăm mașina și dedesubt, nu doar ce se vede.', 'icon' => 'diagnostic'],
                ],
                'cta_label' => 'Despre noi',
                'cta_url' => '/despre-noi',
            ],
        ],
        'process' => [
            'title' => 'Cum lucrăm',
            'subtitle' => 'Patru pași simpli, de la prima fotografie la predarea mașinii.',
            'content' => [
                'items' => [
                    ['title' => 'Ne trimiți o solicitare', 'text' => 'Descrii problema și adaugi câteva fotografii, direct din telefon.', 'icon' => 'camera'],
                    ['title' => 'Evaluăm și îți facem o ofertă', 'text' => 'Estimarea inițială se confirmă după constatarea mașinii în atelier.', 'icon' => 'document'],
                    ['title' => 'Programăm lucrarea', 'text' => 'Stabilim împreună ziua în care aduci mașina.', 'icon' => 'calendar'],
                    ['title' => 'Reparăm și predăm mașina', 'text' => 'Te anunțăm când este gata și îți explicăm ce am lucrat.', 'icon' => 'check'],
                ],
            ],
        ],
        'advantages' => [
            'title' => 'De ce Plastic and Glass',
            'subtitle' => null,
            'content' => [
                'items' => [
                    ['title' => 'Atelier înființat în 2002', 'text' => 'Reparăm autovehicule în Târgu Mureș din 2002.', 'icon' => 'clock'],
                    ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile îți sunt comunicate la predarea mașinii.', 'icon' => 'shield'],
                    ['title' => 'Consultanță gratuită', 'text' => 'Îți spunem ce se poate repara și ce presupune lucrarea, înainte să decizi.', 'icon' => 'phone'],
                    ['title' => 'Materiale certificate', 'text' => 'Folosim materiale certificate pentru reparații și vopsire.', 'icon' => 'check'],
                    ['title' => 'Montaj de parbrize la locația ta', 'text' => 'Pentru înlocuirea parbrizului ne putem deplasa la tine.', 'icon' => 'windshield'],
                    ['title' => 'Reparații pe dosar de daună', 'text' => 'Lucrăm pe dosare RCA și CASCO, în condițiile aplicabile fiecărui dosar.', 'icon' => 'claim'],
                ],
            ],
        ],
        'portfolio' => [
            'title' => 'Lucrări din atelier',
            'subtitle' => null,
            'content' => ['limit' => 4, 'cta_label' => 'Vezi portofoliul', 'cta_url' => '/portofoliu'],
        ],
        'fleets' => [
            'title' => 'Soluții pentru companii și flote auto',
            'subtitle' => null,
            'content' => [
                'text' => 'Dacă firma ta are autoturisme sau autoutilitare, putem prelua reparațiile de caroserie, parbrizele și întreținerea lor, cu o singură persoană de contact.',
                'items' => [
                    ['title' => 'Un singur atelier', 'text' => 'Caroserie, vopsitorie, parbrize și mecanică în același loc.', 'icon' => 'tools'],
                    ['title' => 'Evidență pe fiecare vehicul', 'text' => 'Ofertele și lucrările sunt urmărite pentru fiecare mașină din flotă.', 'icon' => 'document'],
                    ['title' => 'Daune pe dosar', 'text' => 'Preluăm și reparațiile făcute prin asigurare.', 'icon' => 'claim'],
                ],
                'cta_label' => 'Flote auto',
                'cta_url' => '/flote-auto',
                'secondary_cta_label' => 'Soluții pentru companii',
                'secondary_cta_url' => '/solutii-pentru-companii',
            ],
        ],
        'reviews' => [
            'title' => 'Ce spun clienții',
            'subtitle' => null,
            'content' => ['limit' => 6],
        ],
        'faq' => [
            'title' => 'Întrebări frecvente',
            'subtitle' => null,
            'content' => ['limit' => 6, 'category' => null, 'cta_label' => 'Toate întrebările', 'cta_url' => '/intrebari-frecvente'],
        ],
        'quick_quote' => [
            'title' => 'Solicită rapid o ofertă',
            'subtitle' => null,
            'content' => [
                'text' => 'Completează câteva date și te contactăm noi.',
                'items' => [
                    ['title' => 'Fără obligații', 'text' => 'Solicitarea nu te obligă la nimic.', 'icon' => 'check'],
                    ['title' => 'Fotografii direct din telefon', 'text' => 'Poți adăuga imagini cu avaria.', 'icon' => 'camera'],
                    ['title' => 'Răspuns de la un om', 'text' => 'Oferta este pregătită de personalul atelierului.', 'icon' => 'phone'],
                ],
            ],
        ],
        'contact_map' => [
            'title' => 'Unde ne găsești',
            'subtitle' => null,
            'content' => ['text' => 'Atelierul se află în Târgu Mureș. Sună-ne sau scrie-ne înainte de a veni, ca să îți rezervăm timp.'],
        ],
    ],

    'menus' => [
        'main' => [
            ['label' => 'Servicii', 'url' => '/servicii', 'children' => [
                ['label' => 'Tinichigerie auto', 'url' => '/servicii/tinichigerie-auto'],
                ['label' => 'Vopsitorie auto', 'url' => '/servicii/vopsitorie-auto'],
                ['label' => 'Reparații caroserie', 'url' => '/servicii/reparatii-caroserie'],
                ['label' => 'Reparații bare de protecție', 'url' => '/servicii/reparatii-bare-protectie'],
                ['label' => 'Reparații componente din plastic', 'url' => '/servicii/reparatii-componente-plastic'],
                ['label' => 'Reparații parbrize', 'url' => '/servicii/reparatii-parbrize'],
                ['label' => 'Înlocuire parbrize', 'url' => '/servicii/inlocuire-parbrize'],
                ['label' => 'Mecanică auto', 'url' => '/servicii/mecanica-auto'],
                ['label' => 'Diagnosticare auto', 'url' => '/servicii/diagnosticare-auto'],
                ['label' => 'Constatare auto', 'url' => '/servicii/constatare-auto'],
            ]],
            ['label' => 'Reparații prin asigurare', 'url' => '/reparatii-prin-asigurare'],
            ['label' => 'Companii și flote', 'url' => '/solutii-pentru-companii'],
            ['label' => 'Portofoliu', 'url' => '/portofoliu'],
            ['label' => 'Despre noi', 'url' => '/despre-noi'],
            ['label' => 'Contact', 'url' => '/contact'],
        ],
        'footer-1' => [
            ['label' => 'Tinichigerie auto', 'url' => '/servicii/tinichigerie-auto'],
            ['label' => 'Vopsitorie auto', 'url' => '/servicii/vopsitorie-auto'],
            ['label' => 'Reparații bare de protecție', 'url' => '/servicii/reparatii-bare-protectie'],
            ['label' => 'Reparații parbrize', 'url' => '/servicii/reparatii-parbrize'],
            ['label' => 'Înlocuire parbrize', 'url' => '/servicii/inlocuire-parbrize'],
            ['label' => 'Toate serviciile', 'url' => '/servicii'],
        ],
        'footer-2' => [
            ['label' => 'Reparații prin asigurare', 'url' => '/reparatii-prin-asigurare'],
            ['label' => 'Dosare de daună', 'url' => '/dosare-de-dauna'],
            ['label' => 'Flote auto', 'url' => '/flote-auto'],
            ['label' => 'Galerie foto', 'url' => '/galerie-foto'],
            ['label' => 'Înainte și după', 'url' => '/inainte-si-dupa'],
            ['label' => 'Întrebări frecvente', 'url' => '/intrebari-frecvente'],
            ['label' => 'Programări', 'url' => '/programari'],
        ],
        'footer-legal' => [
            ['label' => 'Politica de confidențialitate', 'url' => '/politica-de-confidentialitate'],
            ['label' => 'Politica de cookies', 'url' => '/politica-cookies'],
            ['label' => 'Termeni și condiții', 'url' => '/termeni-si-conditii'],
            ['label' => 'Drepturile tale GDPR', 'url' => '/drepturile-tale-gdpr'],
            ['label' => 'Setări cookie', 'url' => '#setari-cookie'],
            ['label' => 'ANPC', 'url' => 'https://anpc.ro/', 'target' => '_blank'],
            ['label' => 'ANPC – SAL', 'url' => 'https://reclamatiisal.anpc.ro/', 'target' => '_blank'],
            ['label' => 'Soluționarea online a litigiilor', 'url' => 'https://consumer-redress.ec.europa.eu/index_ro', 'target' => '_blank'],
        ],
    ],

    'faqs' => [
        ['category' => 'General', 'question' => 'Cum pot solicita o ofertă?', 'answer' => 'Completează formularul de cerere de ofertă de pe site, descrie pe scurt problema și adaugă câteva fotografii. Te contactăm pentru detalii și îți transmitem oferta. Ne poți și suna, la numărul afișat pe pagina de contact.'],
        ['category' => 'General', 'question' => 'Estimarea făcută pe baza fotografiilor este finală?', 'answer' => 'Nu. Estimarea pe baza fotografiilor este orientativă. Oferta fermă se stabilește după ce vedem mașina în atelier, pentru că unele avarii nu sunt vizibile în imagini.'],
        ['category' => 'General', 'question' => 'Consultanța este gratuită?', 'answer' => 'Da. Îți explicăm gratuit ce se poate repara, ce variante ai și ce presupune lucrarea, înainte să iei o decizie.'],
        ['category' => 'General', 'question' => 'Trebuie să fac programare?', 'answer' => 'Îți recomandăm să ceri o programare, ca să îți putem rezerva timp. Programarea devine fermă după ce ți-o confirmăm.'],
        ['category' => 'General', 'question' => 'Oferiți garanție pentru lucrări?', 'answer' => 'Da, acordăm garanție pentru lucrările efectuate. Condițiile îți sunt comunicate în scris, la predarea mașinii.'],
        ['category' => 'General', 'question' => 'Cât durează o reparație?', 'answer' => 'Durata depinde de amploarea avariei, de piesele necesare și, la reparațiile pe dosar de daună, de termenele asigurătorului. Îți comunicăm un termen estimat după constatarea mașinii.'],
        ['category' => 'Asigurări', 'question' => 'Reparați mașini pe dosar de daună RCA sau CASCO?', 'answer' => 'Da. Reparăm autovehicule avariate atât pe dosare RCA, cât și pe dosare CASCO. Deschiderea dosarului și aprobarea despăgubirii aparțin asigurătorului; noi îți explicăm pașii și ne ocupăm de reparație.'],
        ['category' => 'Asigurări', 'question' => 'Pot repara mașina fără să plătesc eu reparația?', 'answer' => 'Decontarea directă între atelier și asigurător este posibilă numai în condițiile aplicabile fiecărui dosar de daună, în funcție de asigurător și de tipul poliței. Spune-ne despre ce dosar este vorba și îți explicăm ce variante există în cazul tău.'],
        ['category' => 'Asigurări', 'question' => 'Ce documente sunt necesare pentru un dosar de daună?', 'answer' => 'De regulă: constatarea amiabilă sau documentul eliberat de poliție, polița de asigurare, certificatul de înmatriculare, permisul de conducere și actul de identitate. Lista exactă este stabilită de asigurător și poate diferi de la caz la caz.'],
        ['category' => 'Parbrize', 'question' => 'Un parbriz ciobit poate fi reparat sau trebuie înlocuit?', 'answer' => 'Depinde de mărimea, tipul și poziția loviturii. Ciobiturile mici, aflate în afara câmpului vizual al șoferului, pot fi adesea reparate; fisurile lungi sau loviturile de la marginea parbrizului cer de obicei înlocuirea. Stabilim soluția după ce vedem parbrizul sau o fotografie clară.'],
        ['category' => 'Parbrize', 'question' => 'Montați parbrizul și la domiciliu?', 'answer' => 'Da, înlocuirea parbrizului se poate face și la locația ta. Spune-ne unde se află mașina și verificăm împreună dacă sunt îndeplinite condițiile pentru montaj.'],
        ['category' => 'Companii', 'question' => 'Lucrați și cu firme care au mai multe mașini?', 'answer' => 'Da. Pentru companii și flote auto putem prelua reparațiile de caroserie, lucrările la parbrize și întreținerea, cu o evidență separată pentru fiecare vehicul. Scrie-ne prin pagina dedicată companiilor și stabilim detaliile.'],
    ],

    'post_categories' => [
        'caroserie-si-vopsitorie' => ['name' => 'Caroserie și vopsitorie', 'description' => 'Tinichigerie, vopsitorie, bare de protecție și elemente din plastic, explicate pe înțelesul șoferilor.'],
        'parbrize' => ['name' => 'Parbrize', 'description' => 'Când se repară și când se înlocuiește un parbriz și ce ai de făcut după o lovitură.'],
        'asigurari-si-daune' => ['name' => 'Asigurări și daune', 'description' => 'Pașii unui dosar de daună RCA sau CASCO și documentele de care ai nevoie.'],
        'mecanica-si-intretinere' => ['name' => 'Mecanică și întreținere', 'description' => 'Diagnosticare, martori de bord și întreținerea mașinii.'],
        'flote-auto' => ['name' => 'Flote auto', 'description' => 'Sfaturi pentru firmele care administrează mai multe autovehicule.'],
    ],
];
