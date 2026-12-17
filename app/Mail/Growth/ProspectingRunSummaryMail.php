<?php

namespace App\Mail\Growth;

use App\Models\ProspectingRun;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Internal summary of a finished prospecting run (operational mail for staff – not marketing).
 */
class ProspectingRunSummaryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ProspectingRun $run) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('growth.runs.mail.subject', ['date' => $this->run->finished_at?->format('d.m.Y H:i') ?? now()->format('d.m.Y H:i')]));
    }

    public function content(): Content
    {
        return new Content(view: 'growth.mail.run-summary', with: [
            'run' => $this->run,
            'stats' => $this->run->stats ?? [],
            'top' => $this->run->stats['report']['top'] ?? [],
        ]);
    }
}
