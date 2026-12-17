<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * AI conversation status incl. human handoff.
 */
enum AiConversationStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Open = 'open';
    case HandoffRequested = 'handoff_requested';
    case HandedOff = 'handed_off';
    case Closed = 'closed';

    public static function langKey(): string
    {
        return 'enums.ai_conversation_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::HandoffRequested => 'warning',
            self::HandedOff => 'primary',
            self::Closed => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
