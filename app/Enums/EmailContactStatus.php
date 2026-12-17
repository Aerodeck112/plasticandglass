<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Subscription status of an e-mail contact.
 */
enum EmailContactStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Subscribed = 'subscribed';
    case Unsubscribed = 'unsubscribed';
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Pending = 'pending';

    public static function langKey(): string
    {
        return 'enums.email_contact_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Subscribed => 'success',
            self::Unsubscribed => 'gray',
            self::Bounced => 'danger',
            self::Complained => 'danger',
            self::Pending => 'warning',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
