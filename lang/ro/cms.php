<?php

/**
 * Admin CMS module – messages produced by services, guards and imports.
 * (Field labels and helper texts are Filament labels defined next to the forms.)
 */
return [
    'media' => [
        'errors' => [
            'upload_failed' => 'Fișierul nu a putut fi încărcat. Încercați din nou.',
            'unreadable' => 'Fișierul nu poate fi citit.',
            'empty' => 'Fișierul este gol.',
            'too_large' => 'Fișierul este prea mare (maximum :max MB).',
            'type_not_allowed' => 'Tip de fișier neacceptat. Sunt permise doar imagini JPG, PNG, WebP, AVIF, GIF și SVG.',
            'not_an_image' => 'Fișierul nu este o imagine validă.',
            'too_many_pixels' => 'Imaginea are o rezoluție prea mare pentru a fi prelucrată. Micșorați-o și încercați din nou.',
            'avif_unsupported' => 'Imaginile AVIF nu pot fi prelucrate pe acest server. Încărcați imaginea ca JPG, PNG sau WebP.',
            'svg_rejected' => 'Fișierul SVG nu a putut fi validat și a fost respins.',
            'processing_failed' => 'Imaginea nu a putut fi prelucrată.',
            'write_failed' => 'Fișierul nu a putut fi salvat pe server.',
            'directory_missing' => 'Directorul indicat nu există.',
        ],
        'usage' => [
            'services' => 'Servicii',
            'pages' => 'Pagini',
            'slides' => 'Slideshow',
            'banners' => 'Bannere',
            'gallery_albums' => 'Galerie – copertă album',
            'gallery_items' => 'Galerie – imagine în album',
            'portfolio_items' => 'Portofoliu',
            'portfolio_gallery' => 'Portofoliu – galerie',
            'before_afters' => 'Înainte / După',
            'posts' => 'Blog',
            'settings' => 'Setări',
        ],
        'import_summary' => 'Import finalizat: :imported importate, :skipped sărite (existau deja), :failed respinse.',
    ],

    'posts' => [
        'ai_review_required' => 'Un articol generat cu AI poate fi publicat doar după ce un om îl verifică și îl aprobă (acțiunea „Aprobă și publică”).',
    ],

    'testimonials' => [
        'source_required' => 'O recenzie poate fi marcată ca verificată doar dacă are completate sursa și linkul către sursă.',
    ],

    'redirects' => [
        'import_summary' => 'Import redirecturi: :created create, :updated actualizate, :skipped sărite, :errors erori.',
        'errors' => [
            'from_required' => 'Calea veche este obligatorie.',
            'from_relative' => 'Calea veche trebuie să fie relativă la acest site și să înceapă cu „/” (fără domeniu).',
            'from_home' => 'Prima pagină („/”) nu poate fi redirecționată.',
            'from_reserved' => 'Această cale este rezervată aplicației și nu poate fi redirecționată.',
            'to_required' => 'Destinația este obligatorie.',
            'to_invalid' => 'Destinația trebuie să fie o cale care începe cu „/” sau un URL complet http(s). Nu sunt acceptate javascript:, data: sau adrese de tip „//…”.',
            'too_long' => 'Adresa este prea lungă.',
            'loop' => 'Redirectul ar crea o buclă (destinația duce înapoi la calea veche).',
            'exists' => 'Există deja un redirect pentru această cale.',
            'duplicate' => 'Calea veche apare de mai multe ori în fișier.',
            'line' => 'Linia :line: :message',
            'header' => 'Antet CSV nerecunoscut. Sunt necesare coloanele from_path și to_url (sau old_path și proposed_new_path).',
            'encoding' => 'Fișierul trebuie să fie codificat UTF-8.',
            'too_many' => 'Fișierul are prea multe rânduri (maximum :max).',
            'file_unreadable' => 'Fișierul CSV nu poate fi citit.',
        ],
    ],
];
