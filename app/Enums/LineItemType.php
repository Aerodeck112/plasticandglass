<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Type of a quote item / work order item.
 */
enum LineItemType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Service = 'service';
    case Material = 'material';
    case Labor = 'labor';
    case Other = 'other';

    public static function langKey(): string
    {
        return 'enums.line_item_type';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Service => 'primary',
            self::Material => 'info',
            self::Labor => 'warning',
            self::Other => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
