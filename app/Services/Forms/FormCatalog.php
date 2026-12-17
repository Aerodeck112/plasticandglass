<?php

namespace App\Services\Forms;

/**
 * Code-level default definitions of the public forms.
 *
 * `FormDefinitionsSeeder` copies these into `form_definitions` (where administrators edit labels, options and
 * steps); `FormRepository` falls back to them while a definition has not been seeded yet. Labels and options of
 * the two legacy forms are verbatim from migration/legacy-site/forms/*.json – see docs/internal/FORMS_REBUILD.md.
 *
 * Field keys: name, type (text|email|tel|number|date|textarea|select|radio|chips|file|consent|marketing|ocr),
 * label, required, required_if{field,in}, show_if{field,in}, placeholder, help, maxlength, min, max,
 * format (phone|plate|vin|year|cui|future_workday|past_date), options[{value,label,service?,lead_type?,contact?}],
 * options_source (services), width (half|full), autocomplete, inputmode, map (semantic role used by lead intake),
 * file fields: accept[image|pdf], min_files, max_files, max_size_mb, category, capture, ocr_source.
 */
class FormCatalog
{
    public const QUOTE = 'cerere-oferta';

    public const CLAIM = 'dauna-auto';

    public const APPOINTMENT = 'programare';

    public const CONTACT = 'contact';

    public const QUICK_QUOTE = 'oferta-rapida';

    public const SERVICE_SHORT = 'contact-serviciu';

    public const TIME_WINDOWS = ['Dimineața (8–12)', 'Prânz (12–16)', 'Seara (16–19)'];

    /**
     * Legacy service chips (verbatim) with candidate `services.slug` values; the first existing match wins.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function serviceOptions(): array
    {
        return [
            ['value' => 'Vopsitorie', 'label' => 'Vopsitorie', 'service' => ['vopsitorie-auto', 'vopsitorie']],
            ['value' => 'Tinichigerie', 'label' => 'Tinichigerie', 'service' => ['tinichigerie-auto', 'tinichigerie']],
            ['value' => 'Parbriz – înlocuire', 'label' => 'Parbriz – înlocuire', 'service' => ['inlocuire-parbriz', 'parbrize', 'parbrize-auto']],
            ['value' => 'Parbriz – reparat', 'label' => 'Parbriz – reparat', 'service' => ['reparatie-parbriz', 'reparatii-parbriz', 'parbrize', 'parbrize-auto']],
            ['value' => 'Mecanică', 'label' => 'Mecanică', 'service' => ['mecanica-auto', 'mecanica']],
            ['value' => 'Electrică auto', 'label' => 'Electrică auto', 'service' => ['electrica-auto', 'electrica']],
            ['value' => 'Bare de protecție', 'label' => 'Bare de protecție', 'service' => ['bare-de-protectie', 'reparatii-bare-de-protectie']],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            self::QUOTE => self::quote(),
            self::CLAIM => self::claim(),
            self::APPOINTMENT => self::appointment(),
            self::CONTACT => self::contact(),
            self::QUICK_QUOTE => self::quickQuote(),
            self::SERVICE_SHORT => self::serviceShort(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, array<string, string>>
     */
    protected static function options(array $values): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => $value], $values);
    }

    protected static function consent(string $label): array
    {
        return ['name' => 'gdpr', 'type' => 'consent', 'label' => $label, 'required' => true];
    }

    protected static function marketing(): array
    {
        return [
            'name' => 'marketing',
            'type' => 'marketing',
            'label' => 'Doresc să primesc pe e-mail noutăți și oferte Plastic and Glass. Opțional – mă pot dezabona oricând.',
            'required' => false,
        ];
    }

    protected static function quote(): array
    {
        return [
            'name' => 'Solicitare deviz – Service Auto',
            'description' => 'Selectează serviciile, completează datele și încarcă talonul. Formularul încearcă automat să extragă nr. de înmatriculare și VIN din talon/carte (beta, pentru imagini clare).',
            'success_message' => 'Am primit solicitarea ta de deviz. Un coleg Plastic & Glass te va contacta.',
            'settings' => [
                'lead_type' => 'quote',
                'submit_label' => 'Solicită deviz',
                'submit_note' => 'După trimitere, un angajat Plastic & Glass te va contacta curând.',
                'badge' => 'Plastic & Glass',
                'duplicate_check' => true,
                'track_event' => 'generate_lead',
                'legacy_key' => 'solicitare-serviciu',
            ],
            'schema' => ['steps' => [
                [
                    'key' => 'serviciu',
                    'title' => 'Serviciu',
                    'fields' => [
                        ['name' => 'services', 'type' => 'chips', 'label' => 'Ce serviciu solicitați?', 'required' => true, 'help' => 'Selectează una sau mai multe opțiuni.', 'options' => self::serviceOptions(), 'map' => 'services'],
                        ['name' => 'insurance_repair', 'type' => 'radio', 'label' => 'Reparație prin asigurare? (opțional)', 'required' => false, 'options' => self::options(['Nu', 'Da', 'Nu știu încă']), 'map' => 'via_insurance', 'help' => 'Dacă reparația se face pe un dosar de daună RCA sau CASCO, alege „Da”.'],
                    ],
                ],
                [
                    'key' => 'autovehicul',
                    'title' => 'Autovehicul',
                    'fields' => [
                        ['name' => 'car_doc', 'type' => 'file', 'label' => 'Încarcă talon / carte auto', 'required' => true, 'help' => 'Obligatoriu. Fără acest document formularul nu poate fi trimis. Acceptăm JPG / PNG / PDF, max 10MB.', 'button' => 'Încarcă talon', 'accept' => ['image', 'pdf'], 'min_files' => 1, 'max_files' => 1, 'max_size_mb' => 10, 'category' => 'registration', 'capture' => true, 'ocr_source' => true],
                        ['name' => 'ocr', 'type' => 'ocr', 'label' => 'OCR talon / carte auto (beta)', 'help' => 'După ce încarci o imagine clară a talonului sau cărții auto, formularul încearcă să completeze automat numărul de înmatriculare și VIN. Verifică datele înainte de trimitere. Pentru fișiere PDF, OCR-ul automat poate să nu funcționeze în browser.'],
                        ['name' => 'car_plate', 'type' => 'text', 'label' => 'Nr. înmatriculare', 'required' => true, 'placeholder' => 'B 123 ABC', 'maxlength' => 20, 'format' => 'plate', 'width' => 'half', 'map' => 'plate', 'autocapitalize' => 'characters'],
                        ['name' => 'vin', 'type' => 'text', 'label' => 'VIN (serie șasiu)', 'required' => false, 'placeholder' => 'WVWZZZ...', 'maxlength' => 40, 'format' => 'vin', 'width' => 'half', 'map' => 'vin', 'autocapitalize' => 'characters', 'help' => 'Opțional. 17 caractere, fără literele I, O și Q.'],
                        ['name' => 'car_make', 'type' => 'text', 'label' => 'Marcă auto (opțional)', 'required' => false, 'maxlength' => 60, 'width' => 'half', 'map' => 'make'],
                        ['name' => 'car_model', 'type' => 'text', 'label' => 'Model (opțional)', 'required' => false, 'maxlength' => 60, 'width' => 'half', 'map' => 'model'],
                        ['name' => 'car_year', 'type' => 'number', 'label' => 'An fabricație (opțional)', 'required' => false, 'format' => 'year', 'min' => 1950, 'width' => 'half', 'map' => 'year', 'inputmode' => 'numeric'],
                    ],
                ],
                [
                    'key' => 'detalii',
                    'title' => 'Detalii & fotografii',
                    'fields' => [
                        ['name' => 'request_desc', 'type' => 'textarea', 'label' => 'Descriere solicitare deviz', 'required' => true, 'maxlength' => 2000, 'map' => 'description'],
                        ['name' => 'photos', 'type' => 'file', 'label' => 'Atașează poze (opțional)', 'required' => false, 'help' => 'Până la 6 fișiere (JPG/PNG/PDF), max 10MB/fișier.', 'button' => 'Încarcă poze', 'accept' => ['image', 'pdf'], 'min_files' => 0, 'max_files' => 6, 'max_size_mb' => 10, 'category' => 'photo_damage', 'capture' => true],
                    ],
                ],
                [
                    'key' => 'contact',
                    'title' => 'Contact & confirmare',
                    'fields' => [
                        ['name' => 'last_name', 'type' => 'text', 'label' => 'Nume', 'required' => true, 'maxlength' => 60, 'width' => 'half', 'autocomplete' => 'family-name', 'map' => 'last_name'],
                        ['name' => 'first_name', 'type' => 'text', 'label' => 'Prenume', 'required' => true, 'maxlength' => 60, 'width' => 'half', 'autocomplete' => 'given-name', 'map' => 'first_name'],
                        ['name' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true, 'maxlength' => 120, 'width' => 'half', 'autocomplete' => 'email', 'map' => 'email'],
                        ['name' => 'phone', 'type' => 'tel', 'label' => 'Telefon', 'required' => false, 'required_if' => ['field' => 'contact_method', 'in' => ['Telefon', 'WhatsApp']], 'maxlength' => 30, 'format' => 'phone', 'width' => 'half', 'autocomplete' => 'tel', 'map' => 'phone'],
                        ['name' => 'contact_method', 'type' => 'radio', 'label' => 'Cum preferi să te contactăm? (opțional)', 'required' => false, 'options' => [['value' => 'Telefon', 'label' => 'Telefon', 'contact' => 'phone'], ['value' => 'E-mail', 'label' => 'E-mail', 'contact' => 'email'], ['value' => 'WhatsApp', 'label' => 'WhatsApp', 'contact' => 'whatsapp']], 'map' => 'preferred_contact'],
                        ['name' => 'contact_time', 'type' => 'select', 'label' => 'Interval preferat pentru contact (opțional)', 'required' => false, 'options' => self::options(self::TIME_WINDOWS), 'map' => 'contact_time', 'width' => 'half'],
                        self::consent('Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu solicitarea de deviz.'),
                        self::marketing(),
                    ],
                ],
            ]],
        ];
    }

    protected static function claim(): array
    {
        return [
            'name' => 'Daune auto – solicită programare',
            'description' => 'Completează formularul în 3 pași și atașează poze clare. Un angajat Plastic & Glass te contactează pentru confirmare și stabilirea programării.',
            'success_message' => 'Am primit solicitarea ta. Un coleg Plastic & Glass te va contacta pentru confirmare și stabilirea programării.',
            'settings' => [
                'lead_type' => 'claim',
                'submit_label' => 'Solicită programare',
                'submit_note' => 'După trimitere, un angajat Plastic & Glass te va contacta curând pentru confirmare și stabilirea programării.',
                'badge' => 'Plastic & Glass',
                'pill' => 'Programare rapidă',
                'track_event' => 'generate_lead',
                'legacy_key' => 'solicitare-dauna',
            ],
            'schema' => ['steps' => [
                [
                    'key' => 'contact',
                    'title' => 'Date de contact & mașină',
                    'hint' => '~30 sec',
                    'fields' => [
                        ['name' => 'last_name', 'type' => 'text', 'label' => 'Nume', 'required' => true, 'placeholder' => 'Popescu', 'maxlength' => 60, 'width' => 'half', 'autocomplete' => 'family-name', 'map' => 'last_name'],
                        ['name' => 'first_name', 'type' => 'text', 'label' => 'Prenume', 'required' => true, 'placeholder' => 'Andrei', 'maxlength' => 60, 'width' => 'half', 'autocomplete' => 'given-name', 'map' => 'first_name'],
                        ['name' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true, 'placeholder' => 'andrei@email.com', 'maxlength' => 120, 'width' => 'half', 'autocomplete' => 'email', 'map' => 'email'],
                        ['name' => 'phone', 'type' => 'tel', 'label' => 'Telefon', 'required' => true, 'placeholder' => '07xx xxx xxx', 'maxlength' => 30, 'format' => 'phone', 'width' => 'half', 'autocomplete' => 'tel', 'map' => 'phone'],
                        ['name' => 'car_make', 'type' => 'text', 'label' => 'Marcă auto', 'required' => true, 'placeholder' => 'VW', 'maxlength' => 60, 'width' => 'half', 'map' => 'make'],
                        ['name' => 'car_model', 'type' => 'text', 'label' => 'Model', 'required' => true, 'placeholder' => 'Golf 7', 'maxlength' => 60, 'width' => 'half', 'map' => 'model'],
                        ['name' => 'car_year', 'type' => 'number', 'label' => 'An fabricație (opțional)', 'required' => false, 'placeholder' => '2018', 'format' => 'year', 'min' => 1950, 'width' => 'half', 'map' => 'year', 'inputmode' => 'numeric'],
                        ['name' => 'car_plate', 'type' => 'text', 'label' => 'Nr. înmatriculare', 'required' => true, 'placeholder' => 'B 123 ABC', 'maxlength' => 20, 'format' => 'plate', 'width' => 'half', 'map' => 'plate', 'autocapitalize' => 'characters'],
                        ['name' => 'vin', 'type' => 'text', 'label' => 'VIN / Serie șasiu (opțional)', 'required' => false, 'placeholder' => 'Ex: WVWZZZ...', 'maxlength' => 40, 'format' => 'vin', 'width' => 'half', 'map' => 'vin', 'autocapitalize' => 'characters'],
                    ],
                ],
                [
                    'key' => 'dauna',
                    'title' => 'Detalii daună',
                    'hint' => 'recomandat: ansamblu + detaliu',
                    'fields' => [
                        ['name' => 'damage_area', 'type' => 'chips', 'label' => 'Zona afectată', 'required' => true, 'help' => 'Poți selecta mai multe opțiuni.', 'options' => self::options(['Față', 'Spate', 'Stânga', 'Dreapta', 'Parbriz / geamuri', 'Elemente plastic']), 'required_message' => 'Te rugăm să selectezi zona afectată.'],
                        ['name' => 'drivable', 'type' => 'select', 'label' => 'Mașina se poate deplasa?', 'required' => true, 'options' => self::options(['Da', 'Nu']), 'width' => 'half'],
                        ['name' => 'claim_open', 'type' => 'select', 'label' => 'Ai dosar de daună deschis?', 'required' => true, 'options' => self::options(['Da', 'Nu']), 'width' => 'half', 'map' => 'claim_open'],
                        ['name' => 'insurer', 'type' => 'text', 'label' => 'Asigurator (opțional)', 'required' => false, 'maxlength' => 80, 'width' => 'half', 'show_if' => ['field' => 'claim_open', 'in' => ['Da']], 'map' => 'insurer'],
                        ['name' => 'claim_number', 'type' => 'text', 'label' => 'Număr dosar (opțional)', 'required' => false, 'placeholder' => 'Ex: 1234567', 'maxlength' => 80, 'width' => 'half', 'show_if' => ['field' => 'claim_open', 'in' => ['Da']], 'map' => 'claim_number'],
                        ['name' => 'insurance_type', 'type' => 'radio', 'label' => 'Tip asigurare (opțional)', 'required' => false, 'options' => self::options(['RCA', 'CASCO', 'Nu știu']), 'map' => 'insurance_type'],
                        ['name' => 'event_date', 'type' => 'date', 'label' => 'Data evenimentului (opțional)', 'required' => false, 'format' => 'past_date', 'width' => 'half', 'map' => 'event_date'],
                        ['name' => 'damage_desc', 'type' => 'textarea', 'label' => 'Descriere daună', 'required' => true, 'placeholder' => 'Ex: lovitură bară față + far dreapta. Mașina se deplasează. Doresc constatare și programare reparație.', 'maxlength' => 2000, 'map' => 'description'],
                    ],
                ],
                [
                    'key' => 'programare',
                    'title' => 'Programare & poze',
                    'hint' => 'aproape gata',
                    'fields' => [
                        ['name' => 'request_type', 'type' => 'radio', 'label' => 'Tip solicitare', 'required' => true, 'options' => self::options(['Constatare / inspecție inițială', 'Programare reparație', 'Parbriz / geam – urgent'])],
                        ['name' => 'time_window', 'type' => 'select', 'label' => 'Interval preferat', 'required' => true, 'options' => self::options(self::TIME_WINDOWS), 'width' => 'half', 'map' => 'contact_time'],
                        ['name' => 'urgent', 'type' => 'select', 'label' => 'Urgent?', 'required' => true, 'options' => self::options(['Nu', 'Da']), 'width' => 'half', 'map' => 'urgent'],
                        ['name' => 'photos', 'type' => 'file', 'label' => 'Atașează poze cu mașina', 'required' => true, 'help' => 'Încarcă 3–8 poze clare (JPG/PNG/PDF), max 10MB/fișier. Tip: 1 ansamblu + 1 detaliu + 1 unghi lateral.', 'button' => 'Încarcă poze', 'accept' => ['image', 'pdf'], 'min_files' => 3, 'max_files' => 8, 'max_size_mb' => 10, 'category' => 'photo_damage', 'capture' => true],
                        self::consent('Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu programarea pentru daune auto.'),
                        self::marketing(),
                    ],
                ],
            ]],
        ];
    }

    protected static function appointment(): array
    {
        return [
            'name' => 'Solicită o programare',
            'description' => 'Alege serviciul și data preferată. Aceasta este o solicitare: programarea devine fermă doar după ce un coleg o confirmă.',
            'success_message' => 'Am primit solicitarea ta de programare. Te contactăm pentru confirmarea datei și a orei.',
            'settings' => [
                'lead_type' => 'appointment',
                'submit_label' => 'Trimite solicitarea',
                'creates_appointment' => true,
                'closed_weekdays' => [6, 0],
                'max_days_ahead' => 90,
                'track_event' => 'generate_lead',
            ],
            'schema' => ['steps' => [
                [
                    'key' => 'serviciu',
                    'title' => 'Serviciu & autovehicul',
                    'fields' => [
                        ['name' => 'service', 'type' => 'select', 'label' => 'Serviciul dorit', 'required' => true, 'options_source' => 'services', 'options' => self::serviceOptions(), 'map' => 'service'],
                        ['name' => 'car_make', 'type' => 'text', 'label' => 'Marcă auto', 'required' => true, 'maxlength' => 60, 'width' => 'half', 'map' => 'make'],
                        ['name' => 'car_model', 'type' => 'text', 'label' => 'Model', 'required' => true, 'maxlength' => 60, 'width' => 'half', 'map' => 'model'],
                        ['name' => 'car_year', 'type' => 'number', 'label' => 'An fabricație (opțional)', 'required' => false, 'format' => 'year', 'min' => 1950, 'width' => 'half', 'map' => 'year', 'inputmode' => 'numeric'],
                        ['name' => 'car_plate', 'type' => 'text', 'label' => 'Nr. înmatriculare (opțional)', 'required' => false, 'placeholder' => 'B 123 ABC', 'maxlength' => 20, 'format' => 'plate', 'width' => 'half', 'map' => 'plate', 'autocapitalize' => 'characters'],
                    ],
                ],
                [
                    'key' => 'data',
                    'title' => 'Data preferată',
                    'fields' => [
                        ['name' => 'preferred_date', 'type' => 'date', 'label' => 'Data preferată', 'required' => true, 'format' => 'future_workday', 'width' => 'half', 'map' => 'preferred_date', 'help' => 'Alege o zi lucrătoare. Data este orientativă până la confirmare.'],
                        ['name' => 'time_window', 'type' => 'select', 'label' => 'Interval preferat', 'required' => true, 'options' => self::options(self::TIME_WINDOWS), 'width' => 'half', 'map' => 'contact_time'],
                        ['name' => 'notes', 'type' => 'textarea', 'label' => 'Detalii (opțional)', 'required' => false, 'maxlength' => 2000, 'map' => 'description'],
                    ],
                ],
                [
                    'key' => 'contact',
                    'title' => 'Contact',
                    'fields' => [
                        ['name' => 'last_name', 'type' => 'text', 'label' => 'Nume', 'required' => true, 'maxlength' => 60, 'width' => 'half', 'autocomplete' => 'family-name', 'map' => 'last_name'],
                        ['name' => 'first_name', 'type' => 'text', 'label' => 'Prenume', 'required' => true, 'maxlength' => 60, 'width' => 'half', 'autocomplete' => 'given-name', 'map' => 'first_name'],
                        ['name' => 'phone', 'type' => 'tel', 'label' => 'Telefon', 'required' => true, 'maxlength' => 30, 'format' => 'phone', 'width' => 'half', 'autocomplete' => 'tel', 'map' => 'phone'],
                        ['name' => 'email', 'type' => 'email', 'label' => 'Email (opțional)', 'required' => false, 'maxlength' => 120, 'width' => 'half', 'autocomplete' => 'email', 'map' => 'email', 'help' => 'Pe e-mail primești numărul solicitării și linkul de urmărire.'],
                        self::consent('Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu solicitarea de programare.'),
                        self::marketing(),
                    ],
                ],
            ]],
        ];
    }

    protected static function contact(): array
    {
        return [
            'name' => 'Formular de contact',
            'description' => null,
            'success_message' => 'Am primit mesajul tău. Îți răspundem cât de curând putem.',
            'settings' => [
                'lead_type' => 'contact',
                'submit_label' => 'Trimite',
                'track_event' => 'contact',
                'legacy_key' => 'contact',
            ],
            'schema' => ['steps' => [[
                'key' => 'mesaj',
                'title' => 'Mesaj',
                'fields' => [
                    ['name' => 'name', 'type' => 'text', 'label' => 'Nume Prenume', 'required' => true, 'maxlength' => 120, 'width' => 'half', 'autocomplete' => 'name', 'map' => 'name'],
                    ['name' => 'email', 'type' => 'email', 'label' => 'Adresa de E-mail', 'required' => true, 'maxlength' => 120, 'width' => 'half', 'autocomplete' => 'email', 'map' => 'email'],
                    ['name' => 'phone', 'type' => 'tel', 'label' => 'Telefon (opțional)', 'required' => false, 'maxlength' => 30, 'format' => 'phone', 'width' => 'half', 'autocomplete' => 'tel', 'map' => 'phone'],
                    ['name' => 'reason', 'type' => 'select', 'label' => 'Motivul mesajului', 'required' => true, 'width' => 'half', 'map' => 'reason', 'options' => [
                        ['value' => 'Informații generale', 'label' => 'Informații generale', 'lead_type' => 'contact'],
                        ['value' => 'Cerere de ofertă', 'label' => 'Cerere de ofertă', 'lead_type' => 'quote'],
                        ['value' => 'Programare', 'label' => 'Programare', 'lead_type' => 'appointment'],
                        ['value' => 'Daună auto', 'label' => 'Daună auto', 'lead_type' => 'claim'],
                        ['value' => 'Colaborare B2B', 'label' => 'Colaborare B2B', 'lead_type' => 'b2b'],
                        ['value' => 'Flotă auto', 'label' => 'Flotă auto', 'lead_type' => 'fleet'],
                        ['value' => 'Alte solicitări', 'label' => 'Alte solicitări', 'lead_type' => 'other'],
                    ]],
                    ['name' => 'company_name', 'type' => 'text', 'label' => 'Denumirea firmei', 'required' => true, 'maxlength' => 160, 'width' => 'half', 'show_if' => ['field' => 'reason', 'in' => ['Colaborare B2B', 'Flotă auto']], 'autocomplete' => 'organization', 'map' => 'company_name'],
                    ['name' => 'cui', 'type' => 'text', 'label' => 'CUI (opțional)', 'required' => false, 'maxlength' => 12, 'format' => 'cui', 'width' => 'half', 'show_if' => ['field' => 'reason', 'in' => ['Colaborare B2B', 'Flotă auto']], 'map' => 'cui'],
                    ['name' => 'fleet_size', 'type' => 'text', 'label' => 'Dimensiunea flotei (opțional)', 'required' => false, 'maxlength' => 60, 'width' => 'half', 'show_if' => ['field' => 'reason', 'in' => ['Colaborare B2B', 'Flotă auto']]],
                    ['name' => 'message', 'type' => 'textarea', 'label' => 'Mesaj', 'required' => true, 'maxlength' => 3000, 'map' => 'description'],
                    self::consent('Sunt de acord cu prelucrarea datelor mele personale pentru a primi un răspuns la mesajul meu.'),
                    self::marketing(),
                ],
            ]]],
        ];
    }

    protected static function quickQuote(): array
    {
        return [
            'name' => 'Cere rapid o ofertă',
            'description' => null,
            'success_message' => 'Am primit solicitarea ta. Un coleg Plastic & Glass te va contacta.',
            'settings' => [
                'lead_type' => 'quote',
                'submit_label' => 'Cere ofertă',
                'track_event' => 'generate_lead',
                'compact' => true,
            ],
            'schema' => ['steps' => [[
                'key' => 'oferta',
                'title' => 'Cerere rapidă',
                'fields' => [
                    ['name' => 'name', 'type' => 'text', 'label' => 'Nume Prenume', 'required' => true, 'maxlength' => 120, 'width' => 'half', 'autocomplete' => 'name', 'map' => 'name'],
                    ['name' => 'phone', 'type' => 'tel', 'label' => 'Număr de telefon', 'required' => true, 'maxlength' => 30, 'format' => 'phone', 'width' => 'half', 'autocomplete' => 'tel', 'map' => 'phone'],
                    ['name' => 'service', 'type' => 'select', 'label' => 'Serviciu', 'required' => true, 'options_source' => 'services', 'options' => self::serviceOptions(), 'map' => 'service'],
                    ['name' => 'message', 'type' => 'textarea', 'label' => 'Mesaj (opțional)', 'required' => false, 'maxlength' => 2000, 'map' => 'description'],
                    ['name' => 'photos', 'type' => 'file', 'label' => 'Poze (opțional)', 'required' => false, 'help' => 'Până la 4 poze, max 10MB/fișier.', 'button' => 'Adaugă poze', 'accept' => ['image'], 'min_files' => 0, 'max_files' => 4, 'max_size_mb' => 10, 'category' => 'photo_damage', 'capture' => true],
                    self::consent('Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu solicitarea mea.'),
                ],
            ]]],
        ];
    }

    protected static function serviceShort(): array
    {
        return [
            'name' => 'Contactează-ne acum pentru o consultanță profesională',
            'description' => null,
            'success_message' => 'Solicitarea a fost trimisă',
            'settings' => [
                'lead_type' => 'contact',
                'submit_label' => 'Trimite',
                'track_event' => 'contact',
                'compact' => true,
                'legacy_key' => 'contact-scurt-servicii',
            ],
            'schema' => ['steps' => [[
                'key' => 'mesaj',
                'title' => 'Mesaj',
                'fields' => [
                    ['name' => 'name', 'type' => 'text', 'label' => 'Nume Prenume', 'required' => true, 'maxlength' => 120, 'autocomplete' => 'name', 'map' => 'name'],
                    ['name' => 'phone', 'type' => 'tel', 'label' => 'Număr de telefon', 'required' => true, 'maxlength' => 30, 'format' => 'phone', 'autocomplete' => 'tel', 'map' => 'phone'],
                    ['name' => 'message', 'type' => 'textarea', 'label' => 'Mesaj', 'required' => true, 'maxlength' => 2000, 'map' => 'description'],
                    self::consent('Sunt de acord cu prelucrarea datelor mele personale pentru a fi contactat(ă) în legătură cu solicitarea mea.'),
                ],
            ]]],
        ];
    }
}
