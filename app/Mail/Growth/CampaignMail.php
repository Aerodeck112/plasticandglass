<?php

namespace App\Mail\Growth;

use App\Services\EmailMarketing\MarketingMailer;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\HtmlString;

/**
 * A commercial (campaign) message, fully rendered beforehand by CampaignContentBuilder.
 * It refuses to be sent through any mailer other than `marketing`.
 */
class CampaignMail extends Mailable
{
    /**
     * @param  array<string, string>  $extraHeaders
     */
    public function __construct(
        public string $subjectLine,
        public string $htmlBody,
        public string $textBody,
        public string $fromAddress,
        public string $fromName,
        public array $extraHeaders = [],
        public ?string $replyToAddress = null,
    ) {
        $this->mailer = MarketingMailer::NAME;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->fromAddress, $this->fromName),
            replyTo: $this->replyToAddress ? [new Address($this->replyToAddress)] : [],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->htmlBody);
    }

    public function headers(): Headers
    {
        return new Headers(text: $this->extraHeaders);
    }

    /**
     * Guard: `Mail::mailer('transactional')->send($campaignMail)` sets $this->mailer to that name and ends up here.
     */
    public function send($mailer): ?SentMessage
    {
        MarketingMailer::assertMarketing($this->mailer);

        return parent::send($mailer);
    }

    /**
     * Queued sends are not used for campaigns (the batch job sends synchronously); still guarded.
     */
    public function queue($queue)
    {
        MarketingMailer::assertMarketing($this->mailer);

        return parent::queue($queue);
    }

    protected function buildView(): array|string
    {
        return ['html' => new HtmlString($this->htmlBody), 'text' => new HtmlString($this->textBody)];
    }
}
