<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Kind of lead / request.
 */
enum LeadType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Quote = 'quote';
    case Contact = 'contact';
    case Appointment = 'appointment';
    case Claim = 'claim';
    case B2b = 'b2b';
    case Fleet = 'fleet';
    case Other = 'other';

    public static function langKey(): string
    {
        return 'enums.lead_type';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Quote => 'primary',
            self::Contact => 'gray',
            self::Appointment => 'info',
            self::Claim => 'warning',
            self::B2b => 'success',
            self::Fleet => 'success',
            self::Other => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
