<?php

namespace App\Mail\Forms;

use App\Mail\BaseTransactionalMail;
use App\Models\Lead;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Confirmation sent to the person who submitted a public form: request number, a short non-sensitive summary,
 * what happens next (no promised response time) and – when available – the link to follow the request in the portal.
 */
class LeadConfirmationMail extends BaseTransactionalMail implements ShouldQueue
{
    /**
     * @param  array<int, array{label: string, value: string}>  $summary
     */
    public function __construct(
        public Lead $lead,
        public string $requestReference,
        public string $formName,
        public array $summary = [],
        public ?string $portalUrl = null,
    ) {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forms.mail.confirmation.subject', ['reference' => $this->requestReference]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.forms.confirmation', with: [
            'heading' => __('forms.mail.confirmation.heading'),
            'preheader' => __('forms.mail.confirmation.preheader', ['reference' => $this->requestReference]),
            'firstName' => $this->lead->contact_name,
        ]);
    }
}
