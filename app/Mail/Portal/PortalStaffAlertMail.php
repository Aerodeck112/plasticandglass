<?php

namespace App\Mail\Portal;

use App\Mail\BaseTransactionalMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Client portal e-mail (staff_alert). Carries a link only – never message bodies, documents or other personal data.
 */
class PortalStaffAlertMail extends BaseTransactionalMail implements ShouldQueue
{
    public function __construct(public string $title, public string $url)
    {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.staff_alert.subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.portal.staff-alert', with: ['heading' => __('portal.mail.staff_alert.heading')]);
    }
}
