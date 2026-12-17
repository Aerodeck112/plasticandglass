<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Customer legal type.
 */
enum CustomerType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Person = 'person';
    case Company = 'company';

    public static function langKey(): string
    {
        return 'enums.customer_type';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Person => 'info',
            self::Company => 'primary',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
