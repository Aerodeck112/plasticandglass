<?php

namespace App\Mail\Portal;

use App\Mail\BaseTransactionalMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Client portal e-mail (new_message). Carries a link only – never message bodies, documents or other personal data.
 */
class PortalMessageNotificationMail extends BaseTransactionalMail implements ShouldQueue
{
    public function __construct(public string $url)
    {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.new_message.subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.portal.new-message', with: ['heading' => __('portal.mail.new_message.heading')]);
    }
}
