<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * Data subject request type (GDPR art. 15–21).
 */
enum GdprRequestType: string implements HasLabel
{
    use EnumHelpers;

    case Access = 'access';
    case Export = 'export';
    case Rectification = 'rectification';
    case Erasure = 'erasure';
    case Restriction = 'restriction';
    case Objection = 'objection';

    public static function langKey(): string
    {
        return 'enums.gdpr_request_type';
    }
}
