<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Insurance type of a claim file.
 */
enum InsuranceType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case RCA = 'RCA';
    case CASCO = 'CASCO';
    case Other = 'other';

    public static function langKey(): string
    {
        return 'enums.insurance_type';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::RCA => 'info',
            self::CASCO => 'primary',
            self::Other => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
