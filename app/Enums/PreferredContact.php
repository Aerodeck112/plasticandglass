<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * Preferred contact channel of a customer.
 */
enum PreferredContact: string implements HasLabel
{
    use EnumHelpers;

    case Phone = 'phone';
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    case Sms = 'sms';

    public static function langKey(): string
    {
        return 'enums.preferred_contact';
    }
}
