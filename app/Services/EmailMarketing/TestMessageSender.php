<?php

namespace App\Services\EmailMarketing;

use App\Mail\Growth\CampaignMail;
use DomainException;

/**
 * "Send a test to myself": renders the message with sample values (no tracking, placeholder unsubscribe link) and
 * sends it through the marketing mailer to ONE address – the logged-in admin's own.
 */
class TestMessageSender
{
    public function __construct(
        protected CampaignContentBuilder $content,
        protected MarketingMailer $mailer,
        protected EmailMarketingSettings $settings,
    ) {}

    public function send(string $to, ?string $subject, ?string $preheader, ?string $html, ?string $text = null, ?string $fromEmail = null, ?string $fromName = null): void
    {
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException((string) __('growth.test_send.bad_recipient'));
        }

        if (blank($subject) || blank($html)) {
            throw new DomainException((string) __('growth.test_send.incomplete'));
        }

        $from = $this->settings->fromAddress($fromEmail);

        if ($from === null) {
            throw new DomainException((string) __('growth.checklist.from.fail'));
        }

        $message = $this->content->preview($subject, $preheader, $html, $text);

        $this->mailer->mailer()->to($to)->send(new CampaignMail(
            '[TEST] '.$message['subject'],
            $message['html'],
            $message['text'],
            $from,
            $this->settings->fromName($fromName),
            [],
            settings('mail.reply_to') ?: null,
        ));
    }
}
