<?php

namespace App\Mail\Crm;

use App\Models\Attachment as AttachmentModel;
use App\Models\Quote;
use App\Services\Crm\Support\CrmMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Quote sent to the customer: PDF attached + secure public link. The queued payload is encrypted because it
 * carries the plain public token (only its hash is stored in the database).
 */
class QuoteMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Quote $quote, public string $publicUrl, public ?int $pdfAttachmentId = null, public ?string $personalMessage = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('crm.mail.quote.subject', ['number' => $this->quote->number, 'company' => CrmMail::companyName()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.crm.quote', with: [
            'quote' => $this->quote,
            'publicUrl' => $this->publicUrl,
            'personalMessage' => $this->personalMessage,
            'company' => CrmMail::companyName(),
        ]);
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $pdf = $this->pdfAttachmentId ? AttachmentModel::query()->find($this->pdfAttachmentId) : null;

        if (! $pdf || ! $pdf->existsOnDisk()) {
            return [];
        }

        return [Attachment::fromStorageDisk($pdf->disk, $pdf->path)->as($pdf->original_name)->withMime('application/pdf')];
    }
}
