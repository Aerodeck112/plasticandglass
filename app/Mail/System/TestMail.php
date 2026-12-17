<?php

namespace App\Mail\System;

use App\Mail\BaseTransactionalMail;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Trimite e-mail de test" (Sistem → Setări → E-mail). Sent synchronously so the SMTP error can be shown.
 */
class TestMail extends BaseTransactionalMail
{
    public function __construct(public string $mailerName = 'transactional')
    {
        parent::__construct();

        $this->mailer($mailerName);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('system.mail.test.subject', ['app' => settings('company.name', config('app.name'))]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.system.test', with: [
            'mailerLabel' => __('system.mail.mailers.'.$this->mailerName),
            'preheader' => __('system.mail.test.preheader'),
        ]);
    }
}
