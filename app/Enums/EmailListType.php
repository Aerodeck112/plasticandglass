<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * Kind of e-mail list.
 */
enum EmailListType: string implements HasLabel
{
    use EnumHelpers;

    case Newsletter = 'newsletter';
    case Customers = 'customers';
    case B2b = 'b2b';
    case Custom = 'custom';

    public static function langKey(): string
    {
        return 'enums.email_list_type';
    }
}
