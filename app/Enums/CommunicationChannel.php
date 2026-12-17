<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Channel of a logged communication.
 */
enum CommunicationChannel: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Email = 'email';
    case Phone = 'phone';
    case Sms = 'sms';
    case Whatsapp = 'whatsapp';
    case Portal = 'portal';
    case Chat = 'chat';
    case InPerson = 'in_person';
    case System = 'system';

    public static function langKey(): string
    {
        return 'enums.communication_channel';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Email => 'info',
            self::Phone => 'primary',
            self::Sms => 'gray',
            self::Whatsapp => 'success',
            self::Portal => 'info',
            self::Chat => 'gray',
            self::InPerson => 'primary',
            self::System => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
