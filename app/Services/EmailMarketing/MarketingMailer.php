<?php

namespace App\Services\EmailMarketing;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use LogicException;

/**
 * The single door through which commercial e-mail leaves the application: always the `marketing` mailer,
 * never the transactional one (separate SMTP identity / reputation, separate legal regime).
 */
class MarketingMailer
{
    public const NAME = 'marketing';

    public function mailer(): Mailer
    {
        return Mail::mailer(self::NAME);
    }

    public static function assertMarketing(?string $mailer): void
    {
        if ($mailer !== self::NAME) {
            throw new LogicException('Mesajele comerciale pot fi trimise exclusiv prin mailer-ul "marketing" (primit: "'.($mailer ?? 'implicit').'").');
        }
    }
}
