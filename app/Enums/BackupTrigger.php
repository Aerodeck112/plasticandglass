<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * What started a backup.
 */
enum BackupTrigger: string implements HasLabel
{
    use EnumHelpers;

    case Manual = 'manual';
    case Scheduled = 'scheduled';
    case PreUpdate = 'pre_update';

    public static function langKey(): string
    {
        return 'enums.backup_trigger';
    }
}
