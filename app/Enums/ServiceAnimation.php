<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * Hero animation key of a service page.
 */
enum ServiceAnimation: string implements HasLabel
{
    use EnumHelpers;

    case Windshield = 'windshield';
    case Bumper = 'bumper';
    case Bodywork = 'bodywork';
    case Diagnostic = 'diagnostic';

    public static function langKey(): string
    {
        return 'enums.service_animation';
    }
}
