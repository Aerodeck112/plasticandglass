<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * B2B prospect review / outreach status.
 */
enum ProspectStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case New = 'new';
    case Reviewed = 'reviewed';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Contacted = 'contacted';
    case Replied = 'replied';
    case Converted = 'converted';
    case DoNotContact = 'do_not_contact';

    public static function langKey(): string
    {
        return 'enums.prospect_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Reviewed => 'primary',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Contacted => 'primary',
            self::Replied => 'success',
            self::Converted => 'success',
            self::DoNotContact => 'danger',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
