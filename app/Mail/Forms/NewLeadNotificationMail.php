<?php

namespace App\Mail\Forms;

use App\Mail\BaseTransactionalMail;
use App\Models\Lead;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Internal notification about a new lead created by a public form (or, with a custom `$intro`, by another source such
 * as the AI chat or the API – see App\Services\Crm\NewLeadStaffNotifier). Carries only what staff need to open the lead
 * in the CRM (reference, type, form, service) – customer contact data and documents stay behind the login.
 */
class NewLeadNotificationMail extends BaseTransactionalMail implements ShouldQueue
{
    /**
     * @param  array<int, string>  $duplicateOf
     */
    public function __construct(
        public Lead $lead,
        public string $requestReference,
        public string $formName,
        public array $duplicateOf = [],
        public ?string $intro = null,
    ) {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forms.mail.staff.subject', [
            'reference' => $this->lead->reference,
            'urgent' => $this->lead->priority?->value === 'urgent' ? __('forms.mail.staff.urgent_prefix') : '',
        ]));
    }

    public function content(): Content
    {
        $url = url('/admin');

        try {
            if (class_exists(\App\Filament\Resources\Crm\Leads\LeadResource::class)) {
                $url = \App\Filament\Resources\Crm\Leads\LeadResource::getUrl('view', ['record' => $this->lead], panel: 'admin');
            }
        } catch (\Throwable) {
            // keep the panel home link
        }

        return new Content(view: 'emails.forms.staff-notification', with: [
            'heading' => __('forms.mail.staff.heading', ['reference' => $this->lead->reference]),
            'adminUrl' => $url,
            'attachmentsCount' => $this->lead->attachments()->count(),
        ]);
    }
}
