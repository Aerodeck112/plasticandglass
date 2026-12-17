<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Direction of a logged communication.
 */
enum CommunicationDirection: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case In = 'in';
    case Out = 'out';

    public static function langKey(): string
    {
        return 'enums.communication_direction';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::In => 'info',
            self::Out => 'success',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
