<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Per-recipient delivery status.
 */
enum EmailSendStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Bounced = 'bounced';
    case Opened = 'opened';
    case Clicked = 'clicked';
    case Unsubscribed = 'unsubscribed';
    case Skipped = 'skipped';

    public static function langKey(): string
    {
        return 'enums.email_send_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Queued => 'gray',
            self::Sent => 'info',
            self::Failed => 'danger',
            self::Bounced => 'danger',
            self::Opened => 'success',
            self::Clicked => 'success',
            self::Unsubscribed => 'warning',
            self::Skipped => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
