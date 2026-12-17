<?php

namespace App\Services\Prospecting\Extraction;

use App\Enums\ContactEligibility;

/**
 * Classifies an e-mail address by its local part:
 *  - generic  → a role / department mailbox of a company (info@, office@, contact@ …) – may be stored;
 *  - personal → looks like a named person (ion.popescu@, maria@) – never harvested;
 *  - unknown  → cannot tell; treated like personal (not harvested, consent needed).
 *
 * NOTE: a generic address published on a website is still NOT marketing consent. `eligible_b2b_generic` only
 * means the address is a company-level mailbox; contacting it remains an explicit, documented admin decision.
 */
class EmailClassifier
{
    public const GENERIC = 'generic';

    public const PERSONAL = 'personal';

    public const UNKNOWN = 'unknown';

    protected const GENERIC_LOCAL_PARTS = [
        'info', 'office', 'contact', 'contacte', 'birou', 'secretariat', 'receptie', 'reception', 'sales', 'vanzari', 'comercial',
        'comenzi', 'orders', 'rezervari', 'booking', 'reservations', 'suport', 'support', 'help', 'hello', 'salut', 'marketing',
        'achizitii', 'procurement', 'flota', 'fleet', 'service', 'dispecerat', 'dispecer', 'transport', 'logistica', 'logistics',
        'facturare', 'facturi', 'contabilitate', 'financiar', 'billing', 'clienti', 'relatiiclienti', 'customer', 'customercare',
        'customerservice', 'ofertare', 'oferte', 'firma', 'companie', 'company', 'admin', 'administrativ', 'mail', 'email', 'general',
        'sediu', 'depozit', 'showroom', 'daune', 'asigurari', 'leasing', 'rent', 'rentacar', 'inchirieri', 'livrari', 'curierat',
        'pr', 'media', 'presa', 'cariere', 'jobs', 'hr',
    ];

    protected const FIRST_NAMES = [
        'adrian', 'alex', 'alexandra', 'alexandru', 'alin', 'alina', 'ana', 'anca', 'andra', 'andreea', 'andrei', 'attila', 'bogdan',
        'camelia', 'carmen', 'catalin', 'catalina', 'ciprian', 'claudia', 'claudiu', 'constantin', 'corina', 'cosmin', 'cristi',
        'cristian', 'cristina', 'dan', 'dana', 'daniel', 'daniela', 'diana', 'dorin', 'dragos', 'elena', 'emil', 'eugen', 'florin',
        'gabi', 'gabriel', 'gabriela', 'george', 'gheorghe', 'ioan', 'ioana', 'ion', 'ionut', 'istvan', 'iulia', 'iulian', 'janos',
        'laszlo', 'laura', 'levente', 'liviu', 'lucian', 'marian', 'maria', 'marius', 'mihaela', 'mihai', 'mircea', 'monica', 'nicolae',
        'nicoleta', 'oana', 'ovidiu', 'paul', 'petru', 'radu', 'raluca', 'razvan', 'robert', 'roxana', 'sandor', 'sergiu', 'silviu',
        'simona', 'sorin', 'stefan', 'tibor', 'tudor', 'valentin', 'vasile', 'victor', 'vlad', 'zoltan', 'zsolt',
    ];

    public function classify(?string $email): string
    {
        $email = mb_strtolower(trim((string) $email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return self::UNKNOWN;
        }

        $local = explode('+', strstr($email, '@', true) ?: '')[0];
        $tokens = array_values(array_filter(preg_split('/[._\-]+/', $local) ?: []));
        $compact = preg_replace('/[^a-z]/', '', $local) ?? '';
        $first = preg_replace('/\d+$/', '', $tokens[0] ?? '') ?? '';

        if ($compact === '') {
            return self::UNKNOWN;
        }

        // A first name anywhere among the tokens marks a named person ("ion.popescu", "office.maria").
        foreach ($tokens as $token) {
            if (in_array(preg_replace('/\d+$/', '', $token), self::FIRST_NAMES, true)) {
                return self::PERSONAL;
            }
        }

        if (in_array($compact, self::GENERIC_LOCAL_PARTS, true) || in_array($first, self::GENERIC_LOCAL_PARTS, true)) {
            return self::GENERIC;
        }

        // "j.smith", "popescu.i", two alphabetic words → person-like.
        if (count($tokens) >= 2 && preg_match('/^[a-z]+$/', implode('', $tokens))) {
            return self::PERSONAL;
        }

        return self::UNKNOWN;
    }

    public function isGeneric(?string $email): bool
    {
        return $this->classify($email) === self::GENERIC;
    }

    /**
     * Eligibility derived from the address alone.
     */
    public function eligibilityFor(?string $email): ContactEligibility
    {
        if (blank($email)) {
            return ContactEligibility::Unknown;
        }

        return $this->isGeneric($email) ? ContactEligibility::EligibleB2bGeneric : ContactEligibility::NeedsConsent;
    }

    /**
     * Keep only generic company mailboxes from a list of found addresses.
     *
     * @param  array<int, string>  $emails
     * @return array{generic: array<int, string>, rejected: int}
     */
    public function filterGeneric(array $emails): array
    {
        $generic = [];
        $rejected = 0;

        foreach (array_unique(array_map(fn ($e) => mb_strtolower(trim((string) $e)), $emails)) as $email) {
            if ($this->isGeneric($email)) {
                $generic[] = $email;
            } else {
                $rejected++;
            }
        }

        return ['generic' => $generic, 'rejected' => $rejected];
    }
}
