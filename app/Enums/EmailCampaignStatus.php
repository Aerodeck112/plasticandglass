<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * E-mail campaign lifecycle (sending requires explicit approval).
 */
enum EmailCampaignStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';
    case Paused = 'paused';
    case Cancelled = 'cancelled';

    public static function langKey(): string
    {
        return 'enums.email_campaign_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::PendingApproval => 'warning',
            self::Approved => 'success',
            self::Scheduled => 'info',
            self::Sending => 'primary',
            self::Sent => 'success',
            self::Paused => 'warning',
            self::Cancelled => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
