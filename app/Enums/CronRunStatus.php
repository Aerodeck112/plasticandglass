<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Scheduled command run status.
 */
enum CronRunStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Running = 'running';
    case Success = 'success';
    case Failed = 'failed';

    public static function langKey(): string
    {
        return 'enums.cron_run_status';
    }

    /**
     * Filament colour name (gray, primary, info, success, warning, danger).
     */
    public function color(): string
    {
        return match ($this) {
            self::Running => 'info',
            self::Success => 'success',
            self::Failed => 'danger',
        };
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
