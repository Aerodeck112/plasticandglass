<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Work order lifecycle.
 */
enum WorkOrderStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Open = 'open';
    case WaitingParts = 'waiting_parts';
    case InProgress = 'in_progress';
    case QualityCheck = 'quality_check';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public static function langKey(): string
    {
        return 'enums.work_order_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::WaitingParts => 'warning',
            self::InProgress => 'primary',
            self::QualityCheck => 'warning',
            self::Ready => 'success',
            self::Delivered => 'success',
            self::Cancelled => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
