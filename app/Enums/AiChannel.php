<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where an AI conversation takes place.
 */
enum AiChannel: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Public = 'public';
    case Admin = 'admin';

    public static function langKey(): string
    {
        return 'enums.ai_channel';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Public => 'info',
            self::Admin => 'primary',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
