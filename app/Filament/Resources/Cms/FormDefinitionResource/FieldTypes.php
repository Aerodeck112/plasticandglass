<?php

namespace App\Filament\Resources\Cms\FormDefinitionResource;

/**
 * Field vocabulary of the public forms engine (App\Services\Forms\FormCatalog / FormSchema).
 */
class FieldTypes
{
    public const TYPES = [
        'text' => 'Text scurt',
        'textarea' => 'Text lung',
        'email' => 'E-mail',
        'tel' => 'Telefon',
        'number' => 'Număr',
        'date' => 'Dată',
        'select' => 'Listă derulantă',
        'radio' => 'Butoane radio',
        'chips' => 'Etichete selectabile (chips)',
        'file' => 'Încărcare fișiere',
        'consent' => 'Acord prelucrare date (obligatoriu)',
        'marketing' => 'Acord marketing (opțional)',
        'ocr' => 'Citire automată document (OCR)',
        'info' => 'Text informativ',
    ];

    public const WITH_OPTIONS = ['select', 'radio', 'chips'];

    public const ACCEPT = ['image' => 'Imagini', 'pdf' => 'PDF'];

    public const OPTION_SOURCES = ['services' => 'Serviciile publicate'];
}
