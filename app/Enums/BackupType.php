<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * What a backup contains.
 */
enum BackupType: string implements HasLabel
{
    use EnumHelpers;

    case Full = 'full';
    case Database = 'database';
    case Files = 'files';

    public static function langKey(): string
    {
        return 'enums.backup_type';
    }
}
