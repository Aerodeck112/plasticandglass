<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Kind of e-mail template.
 */
enum EmailTemplateType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Transactional = 'transactional';
    case Marketing = 'marketing';

    public static function langKey(): string
    {
        return 'enums.email_template_type';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Transactional => 'info',
            self::Marketing => 'primary',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
