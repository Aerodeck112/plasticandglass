<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * Kind of consent / notice recorded in consent_logs.
 */
enum ConsentType: string implements HasLabel
{
    use EnumHelpers;

    case ProcessingNotice = 'processing_notice';
    case Marketing = 'marketing';
    case CookiesAnalytics = 'cookies_analytics';
    case CookiesMarketing = 'cookies_marketing';
    case CookiesPreferences = 'cookies_preferences';
    case Terms = 'terms';

    public static function langKey(): string
    {
        return 'enums.consent_type';
    }
}
