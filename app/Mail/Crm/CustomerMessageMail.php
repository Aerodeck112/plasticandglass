<?php

namespace App\Mail\Crm;

use App\Services\Crm\Support\CrmMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Free-form e-mail written by an employee from the CRM (lead / customer / claim); stored as a Communication.
 */
class CustomerMessageMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $subjectLine, public string $bodyText, public ?string $reference = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.crm.message', with: [
            'bodyText' => $this->bodyText,
            'reference' => $this->reference,
            'company' => CrmMail::companyName(),
        ]);
    }
}
