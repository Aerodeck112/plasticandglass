<?php

// Romanian labels for App\Enums\* (see App\Enums\Concerns\EnumHelpers::label()).

return [

    'service_animation' => [
        'windshield' => 'Parbriz',
        'bumper' => 'Bară de protecție',
        'bodywork' => 'Caroserie',
        'diagnostic' => 'Diagnoză',
    ],

    'post_status' => [
        'draft' => 'Ciornă',
        'review' => 'În revizuire',
        'published' => 'Publicat',
    ],

    'form_submission_status' => [
        'new' => 'Nouă',
        'processed' => 'Procesată',
        'spam' => 'Spam',
        'archived' => 'Arhivată',
    ],

    'customer_type' => [
        'person' => 'Persoană fizică',
        'company' => 'Persoană juridică',
    ],

    'preferred_contact' => [
        'phone' => 'Telefon',
        'email' => 'E-mail',
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
    ],

    'lead_type' => [
        'quote' => 'Cerere de ofertă',
        'contact' => 'Contact',
        'appointment' => 'Programare',
        'claim' => 'Daună',
        'b2b' => 'B2B',
        'fleet' => 'Flotă',
        'other' => 'Altele',
    ],

    'priority' => [
        'low' => 'Scăzută',
        'normal' => 'Normală',
        'high' => 'Ridicată',
        'urgent' => 'Urgentă',
    ],

    'communication_channel' => [
        'email' => 'E-mail',
        'phone' => 'Telefon',
        'sms' => 'SMS',
        'whatsapp' => 'WhatsApp',
        'portal' => 'Portal client',
        'chat' => 'Chat',
        'in_person' => 'În persoană',
        'system' => 'Sistem',
    ],

    'communication_direction' => [
        'in' => 'Primit',
        'out' => 'Trimis',
    ],

    'attachment_category' => [
        'photo_damage' => 'Fotografie avarie',
        'photo_before' => 'Fotografie înainte',
        'photo_after' => 'Fotografie după',
        'document' => 'Document',
        'registration' => 'Talon / certificat de înmatriculare',
        'estimate' => 'Deviz',
        'quote_pdf' => 'Ofertă PDF',
        'other' => 'Altele',
    ],

    'uploaded_via' => [
        'admin' => 'Administrare',
        'form' => 'Formular public',
        'portal' => 'Portal client',
        'system' => 'Sistem',
    ],

    'quote_status' => [
        'draft' => 'Ciornă',
        'sent' => 'Trimisă',
        'viewed' => 'Vizualizată',
        'accepted' => 'Acceptată',
        'rejected' => 'Respinsă',
        'expired' => 'Expirată',
        'cancelled' => 'Anulată',
    ],

    'line_item_type' => [
        'service' => 'Serviciu',
        'material' => 'Material',
        'labor' => 'Manoperă',
        'other' => 'Altele',
    ],

    'appointment_status' => [
        'requested' => 'Solicitată',
        'confirmed' => 'Confirmată',
        'in_progress' => 'În desfășurare',
        'completed' => 'Finalizată',
        'cancelled' => 'Anulată',
        'no_show' => 'Neprezentare',
    ],

    'work_order_status' => [
        'open' => 'Deschisă',
        'waiting_parts' => 'În așteptare piese',
        'in_progress' => 'În lucru',
        'quality_check' => 'Control calitate',
        'ready' => 'Gata de predare',
        'delivered' => 'Predată',
        'cancelled' => 'Anulată',
    ],

    'insurance_type' => [
        'RCA' => 'RCA',
        'CASCO' => 'CASCO',
        'other' => 'Altele',
    ],

    'claim_status' => [
        'new' => 'Nou',
        'documents_pending' => 'Documente în așteptare',
        'submitted' => 'Depus la asigurător',
        'inspection' => 'Constatare',
        'estimate_sent' => 'Deviz transmis',
        'approved' => 'Aprobat',
        'partially_approved' => 'Aprobat parțial',
        'rejected' => 'Respins',
        'in_repair' => 'În reparație',
        'completed' => 'Finalizat',
        'closed' => 'Închis',
    ],

    'document_extraction_status' => [
        'pending' => 'În așteptare',
        'extracted' => 'Extras',
        'validated' => 'Validat',
        'rejected' => 'Respins',
        'failed' => 'Eșuat',
    ],

    'prospect_source_type' => [
        'manual' => 'Manual',
        'csv' => 'Import CSV',
        'api' => 'API',
        'directory' => 'Director de firme',
        'website' => 'Site web',
    ],

    'prospect_status' => [
        'new' => 'Nou',
        'reviewed' => 'Analizat',
        'approved' => 'Aprobat',
        'rejected' => 'Respins',
        'contacted' => 'Contactat',
        'replied' => 'A răspuns',
        'converted' => 'Convertit',
        'do_not_contact' => 'Nu contactați',
    ],

    'contact_eligibility' => [
        'unknown' => 'Necunoscut',
        'eligible_b2b_generic' => 'Eligibil (adresă generică B2B)',
        'needs_consent' => 'Necesită consimțământ',
        'blocked' => 'Blocat',
    ],

    'run_trigger' => [
        'cron' => 'Automat (cron)',
        'manual' => 'Manual',
    ],

    'run_status' => [
        'running' => 'În desfășurare',
        'completed' => 'Finalizată',
        'failed' => 'Eșuată',
    ],

    'email_list_type' => [
        'newsletter' => 'Newsletter',
        'customers' => 'Clienți',
        'b2b' => 'B2B',
        'custom' => 'Personalizată',
    ],

    'email_contact_status' => [
        'subscribed' => 'Abonat',
        'unsubscribed' => 'Dezabonat',
        'bounced' => 'Respins (bounce)',
        'complained' => 'Reclamație spam',
        'pending' => 'În așteptare',
    ],

    'consent_basis' => [
        'consent' => 'Consimțământ',
        'existing_customer' => 'Client existent',
        'b2b_legitimate_interest' => 'Interes legitim B2B',
        'none' => 'Fără temei',
    ],

    'email_template_type' => [
        'transactional' => 'Tranzacțional',
        'marketing' => 'Marketing',
    ],

    'email_campaign_status' => [
        'draft' => 'Ciornă',
        'pending_approval' => 'Așteaptă aprobare',
        'approved' => 'Aprobată',
        'scheduled' => 'Programată',
        'sending' => 'În curs de trimitere',
        'sent' => 'Trimisă',
        'paused' => 'În pauză',
        'cancelled' => 'Anulată',
    ],

    'email_send_status' => [
        'queued' => 'În coadă',
        'sent' => 'Trimis',
        'failed' => 'Eșuat',
        'bounced' => 'Respins (bounce)',
        'opened' => 'Deschis',
        'clicked' => 'Click',
        'unsubscribed' => 'Dezabonat',
        'skipped' => 'Omis',
    ],

    'ai_channel' => [
        'public' => 'Site public',
        'admin' => 'Administrare',
    ],

    'ai_conversation_status' => [
        'open' => 'Deschisă',
        'handoff_requested' => 'Preluare solicitată',
        'handed_off' => 'Preluată de operator',
        'closed' => 'Închisă',
    ],

    'ai_message_role' => [
        'system' => 'Sistem',
        'user' => 'Utilizator',
        'assistant' => 'Asistent',
        'tool' => 'Instrument',
    ],

    'consent_type' => [
        'processing_notice' => 'Informare prelucrare date',
        'marketing' => 'Comunicări de marketing',
        'cookies_analytics' => 'Cookie-uri de analiză',
        'cookies_marketing' => 'Cookie-uri de marketing',
        'cookies_preferences' => 'Cookie-uri de preferințe',
        'terms' => 'Termeni și condiții',
    ],

    'gdpr_request_type' => [
        'access' => 'Acces la date',
        'export' => 'Portabilitate (export)',
        'rectification' => 'Rectificare',
        'erasure' => 'Ștergere',
        'restriction' => 'Restricționare',
        'objection' => 'Opoziție',
    ],

    'gdpr_request_status' => [
        'new' => 'Nouă',
        'verifying' => 'În verificare',
        'in_progress' => 'În lucru',
        'completed' => 'Finalizată',
        'rejected' => 'Respinsă',
    ],

    'backup_type' => [
        'full' => 'Complet',
        'database' => 'Bază de date',
        'files' => 'Fișiere',
    ],

    'backup_trigger' => [
        'manual' => 'Manual',
        'scheduled' => 'Programat',
        'pre_update' => 'Înainte de actualizare',
    ],

    'backup_status' => [
        'pending' => 'În așteptare',
        'running' => 'În desfășurare',
        'completed' => 'Finalizat',
        'failed' => 'Eșuat',
    ],

    'update_status' => [
        'pending' => 'În așteptare',
        'running' => 'În desfășurare',
        'completed' => 'Finalizată',
        'failed' => 'Eșuată',
        'rolled_back' => 'Restaurată (rollback)',
    ],

    'cron_run_status' => [
        'running' => 'În desfășurare',
        'success' => 'Reușit',
        'failed' => 'Eșuat',
    ],

];
