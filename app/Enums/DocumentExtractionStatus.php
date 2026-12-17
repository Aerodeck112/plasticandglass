<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status of an AI/OCR document data extraction.
 */
enum DocumentExtractionStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Pending = 'pending';
    case Extracted = 'extracted';
    case Validated = 'validated';
    case Rejected = 'rejected';
    case Failed = 'failed';

    public static function langKey(): string
    {
        return 'enums.document_extraction_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Extracted => 'info',
            self::Validated => 'success',
            self::Rejected => 'danger',
            self::Failed => 'danger',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
