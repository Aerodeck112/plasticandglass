<?php

namespace App\Services\EmailMarketing;

use App\Models\EmailContact;

/**
 * Strict merge-variable renderer for user-authored e-mail content.
 *
 * Only `{{ name }}` tokens with a name from the allow-list are replaced, in a single pass (a value that itself
 * contains "{{…}}" is never re-interpreted). Values are HTML-escaped in HTML mode. Nothing is evaluated: user
 * content never goes through Blade, PHP or any expression language. Unknown tokens are removed.
 */
class PlaceholderRenderer
{
    /** name => Romanian description (shown in the editor). */
    public const VARIABLES = [
        'prenume' => 'Prenumele contactului (primul cuvânt din nume)',
        'nume' => 'Numele complet al contactului',
        'companie' => 'Compania contactului',
        'email' => 'Adresa de e-mail a contactului',
        'localitate' => 'Localitatea contactului',
        'expeditor' => 'Numele companiei expeditoare',
        'link_dezabonare' => 'Link de dezabonare (obligatoriu în orice mesaj comercial)',
        'an' => 'Anul curent',
    ];

    public const PATTERN = '/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\}/';

    /**
     * @param  array<string, scalar|null>  $values
     */
    public function render(?string $template, array $values, bool $html = true): string
    {
        return (string) preg_replace_callback(self::PATTERN, function (array $match) use ($values, $html): string {
            $name = strtolower($match[1]);

            if (! array_key_exists($name, self::VARIABLES) || ! array_key_exists($name, $values)) {
                return '';
            }

            $value = (string) ($values[$name] ?? '');
            // Control characters / line breaks could be used for header injection in subjects.
            $value = $html ? $value : (preg_replace('/[\r\n\x00-\x08\x0B\x0C\x0E-\x1F]+/', ' ', $value) ?? '');

            return $html ? e($value) : $value;
        }, (string) $template);
    }

    /**
     * @return array<string, string>
     */
    public function valuesFor(EmailContact $contact, string $unsubscribeUrl): array
    {
        $name = trim((string) $contact->name);

        return [
            'prenume' => $name !== '' ? (string) (preg_split('/\s+/', $name)[0] ?? '') : '',
            'nume' => $name,
            'companie' => (string) $contact->company,
            'email' => (string) $contact->email,
            'localitate' => (string) $contact->locality,
            'expeditor' => (string) settings('company.name', config('app.name')),
            'link_dezabonare' => $unsubscribeUrl,
            'an' => now()->format('Y'),
        ];
    }

    /**
     * Sample values for previews / test sends.
     *
     * @return array<string, string>
     */
    public function sampleValues(string $unsubscribeUrl = '#'): array
    {
        return [
            'prenume' => 'Prenume',
            'nume' => 'Prenume Nume',
            'companie' => 'Companie Exemplu',
            'email' => 'destinatar@example.com',
            'localitate' => 'Localitate',
            'expeditor' => (string) settings('company.name', config('app.name')),
            'link_dezabonare' => $unsubscribeUrl,
            'an' => now()->format('Y'),
        ];
    }

    /**
     * Placeholder names used in a template that are NOT supported (to warn the author).
     *
     * @return array<int, string>
     */
    public function unknownVariables(?string $template): array
    {
        preg_match_all(self::PATTERN, (string) $template, $matches);

        return array_values(array_unique(array_filter(
            array_map('strtolower', $matches[1] ?? []),
            fn (string $name) => ! array_key_exists($name, self::VARIABLES),
        )));
    }
}
