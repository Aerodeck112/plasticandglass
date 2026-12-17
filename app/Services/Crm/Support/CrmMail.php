<?php

namespace App\Services\Crm\Support;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;

/**
 * Resolves the transactional mailer (configured at runtime by the System module) with a safe fallback to the default mailer.
 */
class CrmMail
{
    public static function name(): string
    {
        return config('mail.mailers.transactional') ? 'transactional' : (string) config('mail.default');
    }

    public static function mailer(): Mailer
    {
        return Mail::mailer(self::name());
    }

    public static function companyName(): string
    {
        return (string) (settings('company.name') ?: config('platform.name', config('app.name')));
    }
}
