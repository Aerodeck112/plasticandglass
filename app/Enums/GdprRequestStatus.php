<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Data subject request status.
 */
enum GdprRequestStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case New = 'new';
    case Verifying = 'verifying';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Rejected = 'rejected';

    public static function langKey(): string
    {
        return 'enums.gdpr_request_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Verifying => 'warning',
            self::InProgress => 'primary',
            self::Completed => 'success',
            self::Rejected => 'danger',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
