<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Base class for every transactional e-mail (quotes, notifications, invitations, GDPR, portal links …).
 *
 * - always goes through the `transactional` mailer (configured at runtime from Sistem → Setări → E-mail);
 * - views should `@extends('emails.layouts.transactional')` and fill `@section('content')`; the layout reads the
 *   company footer from settings itself and hides empty values;
 * - optional layout variables (pass them with `->with([...])` or as public properties):
 *   `$preheader` (inbox preview text), `$accent` (hex colour; defaults to settings('site.brand_color')),
 *   `$heading` (title shown above the content).
 *
 * Example:
 *
 *   class QuoteSentMail extends BaseTransactionalMail
 *   {
 *       public function __construct(public Quote $quote) { parent::__construct(); }
 *       public function envelope(): Envelope { return new Envelope(subject: '…'); }
 *       public function content(): Content { return new Content(view: 'emails.crm.quote-sent'); }
 *   }
 *
 * Subclasses that define their own constructor must call `parent::__construct()`.
 * To queue: implement ShouldQueue on the subclass (the database queue is drained by cron).
 */
abstract class BaseTransactionalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct()
    {
        $this->mailer('transactional');
    }

    /**
     * Button helper for views: @include('emails.layouts.partials.button', ['url' => …, 'label' => …]).
     */
    public static function buttonView(): string
    {
        return 'emails.layouts.partials.button';
    }
}
