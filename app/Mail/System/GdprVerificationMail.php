<?php

namespace App\Mail\System;

use App\Mail\BaseTransactionalMail;
use App\Models\GdprRequest;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Asks the requester to confirm a GDPR request by opening the (single-use, hashed) verification link.
 */
class GdprVerificationMail extends BaseTransactionalMail
{
    public function __construct(public GdprRequest $gdprRequest, public string $url)
    {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('system.mail.gdpr_verify.subject', ['reference' => $this->gdprRequest->reference]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.system.gdpr-verify', with: [
            'preheader' => __('system.mail.gdpr_verify.preheader'),
        ]);
    }
}
