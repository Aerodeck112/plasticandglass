<?php

/**
 * SEO, consent banner and tracking texts (public site).
 */
return [
    'home' => 'Acasă',
    'page_n' => 'pagina :page',

    'gone' => [
        'title' => 'Pagina nu mai există',
        'text' => 'Această adresă a aparținut versiunii vechi a site-ului și a fost retrasă definitiv.',
        'home' => 'Mergi la pagina principală',
    ],

    /*
     * Title / meta description for system pages that have no CMS record (listings, contact, forms).
     * Keys are normalised paths. Titles: 30–60 characters including the brand; descriptions: 70–160 characters.
     */
    'static' => [
        '/' => [
            'title' => 'Service auto Târgu Mureș: caroserie și parbrize | Plastic and Glass',
            'description' => 'Tinichigerie, vopsitorie, parbrize, bare de protecție, mecanică și diagnoză auto în Târgu Mureș. Trimite fotografiile avariei și solicită o ofertă.',
        ],
        '/servicii' => [
            'title' => 'Servicii auto în Târgu Mureș | Plastic and Glass',
            'description' => 'Toate serviciile atelierului Plastic and Glass din Târgu Mureș: tinichigerie, vopsitorie, parbrize, bare și plastic, mecanică, diagnoză și constatare.',
        ],
        '/blog' => [
            'title' => 'Blog auto: sfaturi despre reparații | Plastic and Glass',
            'description' => 'Articole practice despre reparații de caroserie, parbrize, daune și asigurări auto, scrise pe înțelesul șoferilor de echipa Plastic and Glass.',
        ],
        '/portofoliu' => [
            'title' => 'Portofoliu de lucrări auto | Plastic and Glass',
            'description' => 'Lucrări de tinichigerie, vopsitorie și reparații de caroserie realizate în atelierul Plastic and Glass din Târgu Mureș, prezentate pas cu pas.',
        ],
        '/galerie-foto' => [
            'title' => 'Galerie foto din atelier | Plastic and Glass',
            'description' => 'Fotografii reale din atelierul Plastic and Glass din Târgu Mureș: mașini avariate, lucrări de caroserie în desfășurare și etape de vopsitorie.',
        ],
        '/inainte-si-dupa' => [
            'title' => 'Înainte și după reparație | Plastic and Glass',
            'description' => 'Comparații înainte și după pentru reparații de caroserie realizate în atelierul Plastic and Glass din Târgu Mureș. Vezi cum arată o lucrare finalizată.',
        ],
        '/intrebari-frecvente' => [
            'title' => 'Întrebări frecvente despre reparații | Plastic and Glass',
            'description' => 'Răspunsuri la cele mai frecvente întrebări despre oferte, programări, reparații de caroserie, parbrize și reparații prin asigurare la Plastic and Glass.',
        ],
        '/contact' => [
            'title' => 'Contact service auto Târgu Mureș | Plastic and Glass',
            'description' => 'Contactează atelierul Plastic and Glass din Târgu Mureș, Strada Livezeni 2: telefon, e-mail și formular pentru oferte, programări și daune auto.',
        ],
        '/cerere-oferta' => [
            'title' => 'Solicită o ofertă de reparație | Plastic and Glass',
            'description' => 'Descrie lucrarea, adaugă fotografiile avariei și primești o ofertă de reparație de la atelierul Plastic and Glass din Târgu Mureș.',
        ],
        '/programari' => [
            'title' => 'Programează o evaluare în atelier | Plastic and Glass',
            'description' => 'Alege serviciul și intervalul preferat pentru o evaluare sau o reparație în atelierul Plastic and Glass din Târgu Mureș. Confirmăm programarea telefonic.',
        ],
        '/reparatii-prin-asigurare/solicitare' => [
            'title' => 'Ai o daună auto? Trimite fotografiile | Plastic and Glass',
            'description' => 'Trimite fotografiile avariei și datele dosarului de daună. Echipa Plastic and Glass din Târgu Mureș te contactează pentru evaluare și programare.',
        ],
    ],

    'consent' => [
        'title' => 'Respectăm confidențialitatea ta',
        'text' => 'Folosim cookie-uri necesare pentru funcționarea site-ului. Cu acordul tău, folosim și cookie-uri pentru preferințe, analiză și marketing. Poți accepta, respinge sau alege pe categorii; îți poți schimba oricând opțiunea din linkul „Setări cookie” din subsolul paginii.',
        'accept_all' => 'Acceptă toate',
        'reject_all' => 'Respinge toate',
        'customize' => 'Personalizează',
        'save' => 'Salvează opțiunile',
        'close' => 'Închide',
        'back' => 'Înapoi',
        'settings_title' => 'Setări cookie',
        'settings_intro' => 'Alege categoriile pe care le accepți. Cookie-urile necesare nu pot fi dezactivate, deoarece fără ele site-ul nu funcționează.',
        'reopen' => 'Setări cookie',
        'always_on' => 'Mereu active',
        'cookie_policy' => 'Politica de cookies',
        'privacy_policy' => 'Politica de confidențialitate',
        'region_label' => 'Consimțământ pentru cookie-uri',
        'categories' => [
            'necessary' => [
                'title' => 'Necesare',
                'text' => 'Sesiunea, protecția formularelor (CSRF) și memorarea opțiunii tale privind cookie-urile. Sunt esențiale și nu necesită consimțământ.',
            ],
            'preferences' => [
                'title' => 'Preferințe',
                'text' => 'Rețin alegeri care îți ușurează vizita, de exemplu date completate anterior într-un formular început.',
            ],
            'analytics' => [
                'title' => 'Analiză',
                'text' => 'Ne ajută să înțelegem cum este folosit site-ul și din ce surse ajung vizitatorii la noi, pentru a-l îmbunătăți. Datele sunt statistice.',
            ],
            'marketing' => [
                'title' => 'Marketing',
                'text' => 'Permit măsurarea campaniilor publicitare și afișarea de reclame relevante pe alte platforme.',
            ],
        ],
    ],
];
