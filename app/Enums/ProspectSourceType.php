<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * Type of a B2B prospect source.
 */
enum ProspectSourceType: string implements HasLabel
{
    use EnumHelpers;

    case Manual = 'manual';
    case Csv = 'csv';
    case Api = 'api';
    case Directory = 'directory';
    case Website = 'website';

    public static function langKey(): string
    {
        return 'enums.prospect_source_type';
    }
}
