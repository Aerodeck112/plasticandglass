<?php

namespace App\Mail\Portal;

use App\Mail\BaseTransactionalMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Client portal e-mail (access_link). Carries a link only – never message bodies, documents or other personal data.
 */
class PortalAccessLinkMail extends BaseTransactionalMail implements ShouldQueue
{
    public function __construct(public string $url)
    {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.access_link.subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.portal.access-link', with: ['heading' => __('portal.mail.access_link.heading')]);
    }
}
