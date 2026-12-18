<?php

namespace App\Support\Filament;

use Illuminate\Support\Str;

/**
 * Romanian headings are written in sentence case. Filament's default title-cases every word of a resource label
 * ("Dosare De Daună", "Creare Categorie De Blog"); with this trait list titles and breadcrumbs read
 * "Dosare de daună" and the create / edit / view titles "Creare dosar de daună".
 */
trait SentenceCaseLabels
{
    public static function getTitleCaseModelLabel(): string
    {
        return static::getModelLabel();
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
