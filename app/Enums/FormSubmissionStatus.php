<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Processing status of a public form submission.
 */
enum FormSubmissionStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case New = 'new';
    case Processed = 'processed';
    case Spam = 'spam';
    case Archived = 'archived';

    public static function langKey(): string
    {
        return 'enums.form_submission_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Processed => 'success',
            self::Spam => 'danger',
            self::Archived => 'gray',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
