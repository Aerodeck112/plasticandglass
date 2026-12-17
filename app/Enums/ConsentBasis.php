<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Legal basis for e-mailing a contact.
 */
enum ConsentBasis: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Consent = 'consent';
    case ExistingCustomer = 'existing_customer';
    case B2bLegitimateInterest = 'b2b_legitimate_interest';
    case None = 'none';

    public static function langKey(): string
    {
        return 'enums.consent_basis';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Consent => 'success',
            self::ExistingCustomer => 'info',
            self::B2bLegitimateInterest => 'warning',
            self::None => 'danger',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
