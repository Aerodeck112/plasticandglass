<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where an attachment was uploaded from.
 */
enum UploadedVia: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Admin = 'admin';
    case Form = 'form';
    case Portal = 'portal';
    case System = 'system';

    public static function langKey(): string
    {
        return 'enums.uploaded_via';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Admin => 'gray',
            self::Form => 'info',
            self::Portal => 'primary',
            self::System => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
