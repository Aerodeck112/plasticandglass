<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status of a prospecting run.
 */
enum RunStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public static function langKey(): string
    {
        return 'enums.run_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Running => 'info',
            self::Completed => 'success',
            self::Failed => 'danger',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
