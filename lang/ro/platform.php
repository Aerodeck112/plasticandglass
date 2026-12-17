<?php

return [

    'install' => [
        'not_installed' => 'Aplicația nu este încă instalată.',
        'token_invalid' => 'Codul de instalare nu este corect. Verificați fișierul storage/app/install-token.txt.',
        'token_throttled' => 'Prea multe încercări. Așteptați un minut și încercați din nou.',
    ],

    'throttle' => [
        'message' => 'Prea multe cereri într-un timp scurt. Încercați din nou peste un minut.',
    ],

    'maintenance' => [
        'title' => 'Revenim imediat',
        'heading' => 'Site-ul este în mentenanță',
        'body' => 'Efectuăm o actualizare scurtă. Vă rugăm să reveniți în câteva minute.',
        'retry' => 'Pagina se va reîncărca automat.',
    ],

    'upload' => [
        'missing' => 'Nu a fost primit niciun fișier.',
        'invalid' => 'Fișierul nu a putut fi încărcat. Încercați din nou.',
        'bad_name' => 'Numele fișierului conține caractere nepermise.',
        'extension' => 'Tip de fișier nepermis. Tipuri acceptate: :allowed.',
        'dangerous' => 'Fișierul a fost respins din motive de securitate.',
        'empty' => 'Fișierul este gol.',
        'too_large' => 'Fișierul este prea mare (maximum :max MB).',
        'mime_mismatch' => 'Conținutul fișierului nu corespunde extensiei sale.',
        'bad_image' => 'Imaginea este deteriorată sau nu poate fi citită.',
        'too_many_pixels' => 'Imaginea are o rezoluție prea mare.',
        'bad_pdf' => 'Documentul PDF este deteriorat sau invalid.',
    ],

    'backup' => [
        'title' => 'Backup',
        'unencrypted_warning' => 'Nu este setată o parolă de criptare: copiile de siguranță sunt salvate NECRIPTATE. Setați o parolă din „Setări backup”.',
        'restore_confirm_word' => 'RESTAUREAZA',
    ],

    'update' => [
        'title' => 'Actualizări',
        'rollback_confirm_word' => 'ROLLBACK',
    ],

    'health' => [
        'title' => 'Stare sistem',
    ],

    'pwa' => [
        'update_available' => 'Versiune nouă disponibilă',
        'update_action' => 'Actualizează',
        'offline_title' => 'Fără conexiune',
        'offline_body' => 'Nu există conexiune la internet. Datele CRM nu sunt păstrate pe dispozitiv; reconectați-vă pentru a continua.',
    ],

];
