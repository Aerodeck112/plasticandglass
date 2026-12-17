<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Whether a prospect may legally be contacted by e-mail.
 */
enum ContactEligibility: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Unknown = 'unknown';
    case EligibleB2bGeneric = 'eligible_b2b_generic';
    case NeedsConsent = 'needs_consent';
    case Blocked = 'blocked';

    public static function langKey(): string
    {
        return 'enums.contact_eligibility';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Unknown => 'gray',
            self::EligibleB2bGeneric => 'success',
            self::NeedsConsent => 'warning',
            self::Blocked => 'danger',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
