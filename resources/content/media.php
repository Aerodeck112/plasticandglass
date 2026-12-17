<?php

/**
 * Authentic photos taken from the legacy plasticandglass.ro media library (resources/content/media).
 * file => [alt, album]. Alt texts describe only what is visible in the photo.
 */
return [
    'folder' => 'continut-initial',
    'albums' => [
        'tinichigerie-si-caroserie' => [
            'title' => 'Tinichigerie și caroserie',
            'description' => 'Fotografii din atelier cu lucrări de tinichigerie și reparații de caroserie aflate în diferite etape.',
            'cover' => 'autoturism-stand-redresare-caroserie.jpg',
        ],
        'vopsitorie' => [
            'title' => 'Vopsitorie auto',
            'description' => 'Pregătirea suprafețelor, grunduirea și materialele folosite la vopsirea elementelor de caroserie.',
            'cover' => 'raft-vopsele-auto.jpg',
        ],
        'bare-si-elemente-din-plastic' => [
            'title' => 'Bare și elemente din plastic',
            'description' => 'Autovehicule cu barele de protecție demontate pentru reparație sau înlocuire.',
            'cover' => 'autoturism-negru-bara-spate-demontata.jpg',
        ],
        'in-atelier' => [
            'title' => 'În atelier',
            'description' => 'Imagini de zi cu zi din atelierul Plastic and Glass din Târgu Mureș.',
            'cover' => 'autoturism-gri-pe-elevator.jpg',
        ],
    ],
    'files' => [
        'autoturism-alb-avarie-frontala.jpg' => ['Autoturism alb cu avarii la partea frontală, înainte de reparație', 'tinichigerie-si-caroserie'],
        'autoutilitara-neagra-fata-demontata.jpg' => ['Autoutilitară neagră cu partea din față demontată pentru reparație', 'tinichigerie-si-caroserie'],
        'autoturism-alb-avarie-spate.jpg' => ['Autoturism alb cu avarii la partea din spate', 'tinichigerie-si-caroserie'],
        'caroserie-autoutilitara-pregatita-vopsire.jpg' => ['Caroseria unei autoutilitare pregătită pentru vopsire', 'vopsitorie'],
        'parbriz-autoturism-in-lucru.jpg' => ['Autoturism în atelier, în timpul unei lucrări la parbriz', 'in-atelier'],
        'autoutilitara-capota-ridicata-cabina.jpg' => ['Autoutilitară cu capota ridicată, în atelier', 'in-atelier'],
        'autoturism-albastru-usi-demontate.jpg' => ['Autoturism albastru cu ușile demontate pentru reparația caroseriei', 'tinichigerie-si-caroserie'],
        'slefuire-chit-usi-autoturism.jpg' => ['Șlefuirea chitului pe ușile unui autoturism, înainte de vopsire', 'vopsitorie'],
        'autoturism-negru-bara-spate-demontata.jpg' => ['Autoturism negru cu bara din spate demontată', 'bare-si-elemente-din-plastic'],
        'detaliu-caroserie-albastra.jpg' => ['Detaliu de caroserie albastră în timpul reparației', 'tinichigerie-si-caroserie'],
        'autoturism-capota-grund-bara-demontata.jpg' => ['Autoturism cu capota grunduită și bara din față demontată', 'vopsitorie'],
        'autoturism-albastru-capota-ridicata.jpg' => ['Autoturism albastru cu capota ridicată, în atelier', 'in-atelier'],
        'autoturism-rosu-bara-spate-demontata.jpg' => ['Autoturism roșu cu bara din spate demontată', 'bare-si-elemente-din-plastic'],
        'camioneta-bena-demontata.jpg' => ['Camionetă cu bena demontată, în lucru', 'tinichigerie-si-caroserie'],
        'autoturism-gri-pe-elevator.jpg' => ['Autoturism gri ridicat pe elevator în atelier', 'in-atelier'],
        'autoturism-alb-aripa-spate-reparatie.jpg' => ['Autoturism alb cu aripa din spate în reparație', 'tinichigerie-si-caroserie'],
        'autoturism-negru-stand-reparatii.jpg' => ['Autoturism negru pe standul de reparații', 'in-atelier'],
        'autoturism-argintiu-in-atelier.jpg' => ['Autoturism argintiu în atelier', 'in-atelier'],
        'oglinda-laterala-demontata.jpg' => ['Oglindă laterală demontată pentru reparație', 'bare-si-elemente-din-plastic'],
        'autoturism-stand-redresare-caroserie.jpg' => ['Autoturism pe standul de redresare a caroseriei, cu ușile mascate', 'tinichigerie-si-caroserie'],
        'autoutilitara-alba-dupa-reparatie.jpg' => ['Autoutilitară albă după reparația caroseriei', null],
        'autoutilitara-alba-inainte-de-reparatie.jpg' => ['Autoutilitară albă cu avarii de caroserie, înainte de reparație', null],
        'raft-vopsele-auto.jpg' => ['Raft cu baze de vopsea pentru prepararea culorilor', 'vopsitorie'],
    ],
    'before_after' => [
        'title' => 'Autoutilitară albă – reparație de caroserie',
        'description' => 'Aceeași autoutilitară, fotografiată în atelier înainte și după reparația caroseriei.',
        'before' => 'autoutilitara-alba-inainte-de-reparatie.jpg',
        'after' => 'autoutilitara-alba-dupa-reparatie.jpg',
        'service' => 'reparatii-caroserie',
    ],
    'portfolio' => [
        'slug' => 'reparatie-caroserie-autoutilitara-alba',
        'title' => 'Reparație de caroserie la o autoutilitară albă',
        'summary' => 'Autoutilitară adusă în atelier cu avarii de caroserie, fotografiată înainte și după reparație.',
        'body' => '<p>Autoutilitara a ajuns în atelier cu avarii de caroserie. Fotografiile arată starea vehiculului la primire și după finalizarea lucrării.</p><p>Ca la orice reparație de caroserie, am început cu constatarea avariilor, am stabilit împreună cu clientul lucrările necesare și abia apoi am trecut la reparație și la refacerea vopselei.</p><p>Ai o avarie asemănătoare? <a href="/cerere-oferta">Trimite-ne câteva fotografii</a> și revenim cu o evaluare.</p>',
        'vehicle_label' => 'Autoutilitară',
        'service' => 'reparatii-caroserie',
        'meta_title' => 'Reparație caroserie autoutilitară | Plastic and Glass',
        'meta_description' => 'Studiu de caz din atelierul Plastic and Glass Târgu Mureș: o autoutilitară albă, fotografiată înainte și după reparația caroseriei.',
        'cover' => 'autoutilitara-alba-dupa-reparatie.jpg',
        'gallery' => ['autoutilitara-alba-inainte-de-reparatie.jpg', 'autoutilitara-alba-dupa-reparatie.jpg'],
    ],
    'workshop' => ['autoturism-gri-pe-elevator.jpg', 'autoturism-stand-redresare-caroserie.jpg', 'raft-vopsele-auto.jpg', 'slefuire-chit-usi-autoturism.jpg'],
];
