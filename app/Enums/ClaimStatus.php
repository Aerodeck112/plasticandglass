<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Insurance claim file lifecycle.
 */
enum ClaimStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case New = 'new';
    case DocumentsPending = 'documents_pending';
    case Submitted = 'submitted';
    case Inspection = 'inspection';
    case EstimateSent = 'estimate_sent';
    case Approved = 'approved';
    case PartiallyApproved = 'partially_approved';
    case Rejected = 'rejected';
    case InRepair = 'in_repair';
    case Completed = 'completed';
    case Closed = 'closed';

    public static function langKey(): string
    {
        return 'enums.claim_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::DocumentsPending => 'warning',
            self::Submitted => 'info',
            self::Inspection => 'primary',
            self::EstimateSent => 'primary',
            self::Approved => 'success',
            self::PartiallyApproved => 'warning',
            self::Rejected => 'danger',
            self::InRepair => 'primary',
            self::Completed => 'success',
            self::Closed => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
