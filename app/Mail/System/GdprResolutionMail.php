<?php

namespace App\Mail\System;

use App\Mail\BaseTransactionalMail;
use App\Models\GdprRequest;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the data subject that the request was resolved. The personal data archive itself is NOT attached;
 * the operator delivers it through a channel agreed with the verified requester.
 */
class GdprResolutionMail extends BaseTransactionalMail
{
    public function __construct(public GdprRequest $gdprRequest)
    {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('system.mail.gdpr_resolution.subject', ['reference' => $this->gdprRequest->reference]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.system.gdpr-resolution', with: [
            'preheader' => __('system.mail.gdpr_resolution.preheader'),
        ]);
    }
}
