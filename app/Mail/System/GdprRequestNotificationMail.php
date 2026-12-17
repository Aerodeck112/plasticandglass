<?php

namespace App\Mail\System;

use App\Mail\BaseTransactionalMail;
use App\Models\GdprRequest;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Internal alert: a verified GDPR request is waiting. Contains only the reference, type and deadline (no personal data).
 */
class GdprRequestNotificationMail extends BaseTransactionalMail
{
    public function __construct(public GdprRequest $gdprRequest, public string $url)
    {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('system.mail.gdpr_handler.subject', ['reference' => $this->gdprRequest->reference]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.system.gdpr-handler', with: [
            'preheader' => __('system.mail.gdpr_handler.preheader'),
        ]);
    }
}
