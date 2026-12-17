<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * What started a prospecting run.
 */
enum RunTrigger: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Cron = 'cron';
    case Manual = 'manual';

    public static function langKey(): string
    {
        return 'enums.run_trigger';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Cron => 'gray',
            self::Manual => 'info',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
