<?php

namespace App\Mail\System;

use App\Mail\BaseTransactionalMail;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Invitation / forced password reset: link to the Filament "set a new password" page.
 * The link is never logged or stored; only the hashed broker token exists in `password_reset_tokens`.
 */
class UserInvitationMail extends BaseTransactionalMail
{
    public function __construct(
        public string $userName,
        public string $url,
        public bool $invitation = true,
        public int $expiresInMinutes = 60,
    ) {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->invitation ? 'system.mail.invitation.subject' : 'system.mail.password_reset.subject', [
            'app' => settings('company.name', config('app.name')),
        ]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.system.user-invitation', with: [
            'preheader' => __($this->invitation ? 'system.mail.invitation.preheader' : 'system.mail.password_reset.preheader'),
        ]);
    }
}
