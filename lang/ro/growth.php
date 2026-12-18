<?php

// Growth module: B2B prospecting + e-mail marketing.

return [

    'industries' => [
        'unknown' => 'Necunoscut',
        'fleet' => 'Flote auto',
        'transport' => 'Transport',
        'courier' => 'Curierat',
        'distribution' => 'Distribuție',
        'logistics' => 'Logistică',
        'rent_a_car' => 'Rent-a-car',
        'car_dealer' => 'Dealeri auto',
        'car_park' => 'Parcuri auto',
        'leasing' => 'Leasing',
        'insurance_broker' => 'Brokeri de asigurări',
        'construction' => 'Construcții',
        'commercial_vehicles' => 'Vehicule comerciale',
        'auto_service' => 'Alte service-uri auto',
    ],

    'evidence' => [
        'source' => 'Sursa datelor',
        'generic_email' => 'Adresă generală de e-mail publicată pe site',
        'phone' => 'Telefon publicat pe site',
        'locality' => 'Localitate menționată pe site',
        'name' => 'Denumire publicată pe site',
        'types' => [
            'source' => 'Sursă',
            'contact' => 'Contact',
            'locality' => 'Localitate',
            'name' => 'Denumire',
            'industry' => 'Domeniu de activitate',
            'vehicle_usage' => 'Utilizare autovehicule',
        ],
    ],

    'enrich' => [
        'no_website' => 'Prospectul nu are un site web.',
        'unavailable' => 'Site-ul nu a putut fi citit (cod :status).',
        'ok' => 'Date verificate pe site (:pages pagini citite).',
    ],

    'import' => [
        'errors' => [
            'name_required' => 'Lipsește denumirea companiei.',
            'bad_email' => 'Adresă de e-mail invalidă.',
            'bad_website' => 'Adresă web invalidă.',
        ],
    ],

    'sources' => [
        'test' => [
            'manual' => 'Sursa manuală nu necesită configurare: prospectele se adaugă din lista „Prospecte”.',
            'csv' => 'Importul CSV se face din lista „Prospecte” → „Importă CSV”.',
            'website_ok' => 'Configurație validă: :count site-uri vor fi citite (cu respectarea robots.txt).',
            'no_items' => 'Nu a fost găsită nicio companie cu această configurație.',
            'items_found' => 'Conexiune reușită: :count companii găsite în eșantion.',
        ],
        'errors' => [
            'no_urls' => 'Adăugați cel puțin o adresă de site.',
            'bad_url' => 'Adresă invalidă: :url.',
            'not_configured' => 'Sursa „:source” nu este configurată complet.',
            'api_response' => 'API-ul a răspuns cu un cod neașteptat (:status) sau fără JSON valid.',
            'endpoint_https' => 'Adresa API trebuie să fie o adresă https:// validă.',
            'mapping_name' => 'Completați maparea pentru denumirea companiei.',
            'no_pages' => 'Adăugați cel puțin o pagină cu listă publică.',
            'bad_regex' => 'Expresia regulată este invalidă sau nu conține grupul (?<name>…).',
            'no_selectors' => 'Completați selectorul pentru element și pentru denumire.',
            'bad_selector' => 'Selector neacceptat: „:selector” (sunt permise doar tag, .clasă, #id, [atribut], spațiu și >).',
            'page_unavailable' => 'Pagina :url nu a putut fi citită (cod :status).',
        ],
    ],

    'score' => [
        'criteria' => [
            'industry' => 'Relevanța domeniului',
            'proximity' => 'Proximitatea geografică',
            'vehicle_evidence' => 'Dovezi privind utilizarea autovehiculelor',
            'service_fit' => 'Compatibilitatea serviciilor',
            'data_quality' => 'Calitatea datelor',
            'recurring' => 'Potențialul colaborării recurente',
        ],
        'data' => [
            'website' => 'site web',
            'email' => 'e-mail general eligibil',
            'phone' => 'telefon',
            'cui' => 'CUI',
            'verified' => 'sursă și dată de verificare',
        ],
        'explain' => [
            'keywords' => 'Cuvinte-cheie găsite: :keywords.',
            'industry_unknown' => 'Domeniul de activitate nu este cunoscut.',
            'industry_target' => 'Domeniul „:industry” se află pe lista de domenii țintă.',
            'industry_other' => 'Domeniul „:industry” nu se află pe lista de domenii țintă.',
            'proximity_locality' => 'Compania este în :locality, localitate țintă.',
            'proximity_county' => 'Compania este în județul țintă :county.',
            'proximity_nearby' => 'Compania este în județul învecinat :county.',
            'proximity_unknown' => 'Localitatea și județul nu sunt cunoscute.',
            'proximity_far' => 'Locația (:place) este în afara zonei țintă.',
            'vehicle_found' => ':count mențiuni publice pe site-ul companiei: :phrases (sursa: :url).',
            'vehicle_by_industry' => 'Nu există dovezi verificate pe site; domeniul declarat („:industry”) presupune utilizarea autovehiculelor.',
            'vehicle_none' => 'Nu există dovezi privind utilizarea autovehiculelor.',
            'services_none' => 'Niciun serviciu publicat nu corespunde domeniului companiei.',
            'services_found' => 'Servicii publicate potrivite: :services.',
            'data_quality' => 'Date disponibile: :present. Lipsesc: :missing.',
            'recurring_unknown' => 'Potențialul nu poate fi estimat fără un domeniu de activitate cunoscut.',
            'recurring_high' => 'Domeniul „:industry” implică de regulă nevoi repetate de întreținere și reparații auto.',
            'recurring_medium' => 'Domeniul „:industry” poate genera nevoi periodice de reparații auto.',
            'recurring_low' => 'Domeniul „:industry” generează ocazional nevoi de reparații auto.',
        ],
        'reason' => [
            'total' => 'Scor de oportunitate :score din 100.',
            'strong' => 'Puncte forte: :criteria.',
            'services' => 'Servicii relevante: :services.',
            'no_contact' => 'Atenție: nu există o adresă generală de e-mail eligibilă – contactarea necesită alt canal sau acordul companiei.',
        ],
    ],

    'proposal' => [
        'subject' => 'Propunere de colaborare :sender – :company',
        'greeting' => 'Bună ziua,',
        'intro' => 'Vă scriem din partea :sender, service auto.',
        'intro_city' => 'Vă scriem din partea :sender, service auto din :city.',
        'industry' => 'Am văzut că :company activează în domeniul „:industry” și credem că o colaborare ar putea fi utilă ambelor părți.',
        'services' => 'Servicii care ar putea fi de interes pentru dumneavoastră:',
        'call_to_action' => 'Dacă subiectul vă interesează, vă stăm la dispoziție pentru o discuție și pentru o ofertă adaptată nevoilor dumneavoastră.',
        'phone' => 'Telefon: :phone',
        'email' => 'E-mail: :email',
        'signature' => "Cu stimă,\nEchipa :sender",
    ],

    'runs' => [
        'log' => [
            'started' => 'Rulare pornită (:trigger), :sources surse active.',
            'failed' => 'Rulare eșuată: :error',
            'chunk_paused' => 'Timpul alocat a expirat în etapa „:phase”; rularea continuă în următorul lot.',
            'source_error' => 'Sursa „:source” a fost sărită: :error',
            'source_batch' => 'Sursa „:source”: :count companii găsite (total prospecte noi: :created).',
            'enrich_start' => 'Verificare pe site-urile proprii pentru :count prospecte.',
            'scored' => ':count prospecte clasificate și evaluate.',
            'ai_fallback' => ':company: ciornă generată din șablon (AI indisponibil: :error).',
            'finished' => 'Rulare încheiată: :created prospecte noi, :duplicates duplicate ignorate, :scored evaluate, :proposals ciorne de propuneri. Niciun mesaj nu a fost trimis.',
            'notify_failed' => 'Notificarea administratorilor a eșuat: :error',
            'abandoned' => 'Rularea a fost întreruptă de server și nu a mai putut fi reluată.',
        ],
        'limits' => [
            'max_new_prospects' => 'Limita de prospecte noi pe rulare (sau pe zi) a fost atinsă.',
            'http_requests' => 'Limita de cereri HTTP a fost atinsă.',
            'ai_budget' => 'Limita de apeluri / cost AI a fost atinsă; restul ciornelor au fost generate din șablon.',
        ],
        'stats' => [
            'sources' => 'Surse interogate',
            'candidates' => 'Companii găsite',
            'created' => 'Prospecte noi',
            'duplicates_prospect' => 'Duplicate (prospecte existente)',
            'duplicates_customer' => 'Duplicate (clienți existenți)',
            'invalid' => 'Înregistrări invalide',
            'dropped_emails' => 'Adrese personale ignorate',
            'enriched' => 'Verificate pe site',
            'enrich_failed' => 'Site-uri necitite',
            'scored' => 'Prospecte evaluate',
            'proposals_ai' => 'Ciorne de propuneri (AI)',
            'proposals_template' => 'Ciorne de propuneri (șablon)',
            'http_requests' => 'Cereri HTTP',
            'ai_calls' => 'Apeluri AI',
            'chunks' => 'Loturi de execuție',
        ],
        'console' => [
            'resuming' => 'Se reia rularea #:id.',
            'already_running' => 'O rulare (#:id) este deja în curs.',
            'not_due' => 'Prospectarea automată este dezactivată sau nu au trecut încă ~48 de ore de la ultima rulare reușită.',
            'started' => 'Rularea #:id a fost pornită.',
        ],
        'notification' => [
            'title' => 'Prospectare B2B încheiată',
            'body' => ':created prospecte noi, :scored evaluate, :proposals ciorne de propuneri de verificat.',
            'view' => 'Vezi raportul',
        ],
        'mail' => [
            'subject' => 'Raport prospectare B2B – :date',
            'heading' => 'Raport prospectare B2B',
            'intro' => 'Rularea (:trigger) s-a încheiat la :date.',
            'limits' => 'Limite atinse:',
            'top' => 'Cele mai bune oportunități',
            'score' => 'scor :score',
            'footer' => 'Propunerile sunt ciorne. Niciun mesaj nu a fost trimis; contactarea unui prospect necesită aprobarea unui administrator.',
        ],
    ],

    'eligibility' => [
        'reasons' => [
            'malformed' => 'Adresă invalidă',
            'suppressed' => 'Pe lista de excludere',
            'unsubscribed' => 'Dezabonat',
            'bounced' => 'Adresă respinsă (bounce)',
            'complained' => 'Reclamație de spam',
            'pending' => 'Neconfirmat',
            'no_consent' => 'Fără temei legal',
            'b2b_not_eligible' => 'Contact B2B neeligibil',
            'duplicate' => 'Duplicat',
            'cancelled' => 'Campanie anulată',
        ],
    ],

    'checklist' => [
        'content' => [
            'label' => 'Subiect și conținut',
            'ok' => 'Subiectul și conținutul sunt completate.',
            'fail' => 'Completați subiectul și conținutul mesajului.',
        ],
        'unsubscribe' => [
            'label' => 'Link de dezabonare',
            'ok' => 'Linkul de dezabonare și antetele List-Unsubscribe (un singur clic) sunt prezente.',
            'fail' => 'Linkul de dezabonare nu a putut fi inserat în mesaj.',
        ],
        'identity' => [
            'label' => 'Identitatea expeditorului',
            'ok' => 'Identitate afișată în subsol: :identity.',
            'no_name' => 'Completați denumirea companiei în Setări → Companie.',
            'no_address' => 'Adresa companiei lipsește din Setări → Companie; mesajele comerciale trebuie să indice clar expeditorul.',
        ],
        'from' => [
            'label' => 'Adresa expeditorului',
            'ok' => 'Mesajele vor fi trimise de la :from.',
            'fail' => 'Nu este configurată o adresă de expeditor validă pentru marketing.',
        ],
        'mailer' => [
            'label' => 'Serverul de e-mail pentru marketing',
            'ok' => 'Mailer-ul „marketing” este configurat (:transport).',
            'missing' => 'Mailer-ul „marketing” nu este configurat.',
            'not_real' => 'Mailer-ul „marketing” folosește transportul „:transport”: mesajele NU vor fi livrate real.',
        ],
        'dns' => [
            'label' => 'Autentificarea domeniului',
            'unavailable' => 'Înregistrările DNS ale domeniului :domain nu au putut fi verificate.',
            'ok' => ':record este configurat pentru :domain.',
            'problem' => ':record pentru :domain: :status. Livrabilitatea poate fi afectată.',
        ],
        'approval' => [
            'label' => 'Aprobare',
            'ok' => 'Aprobată de :user la :date.',
            'fail' => 'Campania nu este aprobată.',
        ],
        'recipients' => [
            'label' => 'Destinatari',
            'ok' => ':eligible destinatari eligibili din :total. Excluși: :skipped.',
            'none' => 'Niciun destinatar eligibil din :total. Excluși: :skipped.',
            'no_list' => 'Alegeți lista de destinatari.',
        ],
        'status' => [
            'ok' => 'În regulă',
            'warning' => 'Atenție',
            'blocker' => 'Blocant',
        ],
    ],

    'campaigns' => [
        'errors' => [
            'incomplete' => 'Completați subiectul, conținutul și lista înainte de a trimite campania la aprobare.',
            'four_eyes' => 'Campania trebuie aprobată de o altă persoană decât autorul ei.',
            'schedule_past' => 'Data programării trebuie să fie în viitor.',
            'not_due' => 'Campania nu a ajuns încă la data programată.',
            'not_approved' => 'Campania nu este aprobată.',
            'checklist' => 'Verificările dinaintea trimiterii nu sunt îndeplinite.',
            'forbidden' => 'Nu aveți permisiunea necesară pentru această acțiune.',
            'bad_status' => 'Acțiunea nu este posibilă în starea „:status”.',
        ],
        'ai' => [
            'unavailable' => 'Asistentul AI nu este configurat sau este dezactivat (Asistent AI → Setări). Puteți redacta mesajul manual.',
            'invalid' => 'Răspunsul AI nu a putut fi folosit. Încercați din nou sau redactați manual.',
        ],
    ],

    'contacts' => [
        'import' => [
            'basis_required' => 'Alegeți temeiul legal al contactelor importate.',
            'source_required' => 'Indicați sursa temeiului legal (de exemplu: formularul, evenimentul sau contractul).',
        ],
    ],

    'bounces' => [
        'imap' => [
            'unsupported' => 'Extensia PHP „imap” nu este instalată pe acest server; verificarea automată a căsuței de respingeri nu este disponibilă.',
            'not_configured' => 'Căsuța IMAP pentru respingeri nu este configurată.',
            'connect_failed' => 'Conectarea la căsuța IMAP a eșuat.',
            'done' => ':count respingeri procesate.',
        ],
    ],

    'unsubscribe' => [
        'title' => 'Dezabonare',
        'question' => 'Doriți să nu mai primiți mesaje comerciale la adresa :email?',
        'confirm' => 'Da, dezabonează-mă',
        'note' => 'Dezabonarea este imediată și gratuită. Veți primi în continuare doar mesajele legate de solicitările sau lucrările dumneavoastră.',
        'done_title' => 'Ați fost dezabonat',
        'done_text' => 'Adresa :email nu va mai primi mesaje comerciale de la noi.',
        'done_note' => 'Dacă v-ați dezabonat din greșeală, ne puteți scrie pentru a vă reabona.',
        'footer_reason' => 'Primiți acest mesaj deoarece sunteți în evidența noastră de comunicări comerciale.',
        'footer_link' => 'Dezabonare',
        'footer_text' => 'Dezabonare:',
    ],

    'legal_basis' => [
        'confirmation' => 'Confirm că am verificat temeiul legal ales, că adresa este o adresă generală a companiei (nu a unei persoane) și că mesajele vor conține identitatea expeditorului și un link de dezabonare.',
    ],

    'review' => [
        'lead_title' => 'Colaborare B2B – :company',
        'rejected_note' => 'Prospect respins. Motiv: :reason',
        'dnc_note' => 'Marcat „nu contacta”. Motiv: :reason',
        'errors' => [
            'forbidden' => 'Nu aveți permisiunea necesară pentru această acțiune.',
            'locked' => 'Prospectul este în starea „:status” și nu mai poate fi modificat astfel.',
            'convert_status' => 'Doar un prospect aprobat poate fi transformat în client.',
            'no_email' => 'Prospectul nu are o adresă de e-mail generală.',
            'not_approved' => 'Prospectul trebuie mai întâi aprobat.',
            'not_eligible' => 'Adresa nu este clasificată ca adresă generală de companie, deci nu poate fi folosită pentru comunicări comerciale.',
            'suppressed' => 'Adresa se află pe lista de excludere.',
            'opted_out' => 'Adresa a fost dezabonată sau respinsă anterior și nu poate fi reabonată.',
            'basis' => 'Alegeți un temei legal valid.',
            'confirmation' => 'Indicați sursa temeiului legal și bifați confirmarea.',
        ],
    ],

    'test_send' => [
        'bad_recipient' => 'Contul dumneavoastră nu are o adresă de e-mail validă.',
        'incomplete' => 'Completați subiectul și conținutul înainte de a trimite un test.',
    ],
];
