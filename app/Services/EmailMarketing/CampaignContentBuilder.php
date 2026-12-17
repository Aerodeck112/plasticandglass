<?php

namespace App\Services\EmailMarketing;

use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailSend;

/**
 * Builds the final message for one recipient: merge variables → sanitised body → responsive layout (with the
 * mandatory footer: sender identity + unsubscribe link) → click / open tracking → RFC 8058 headers.
 */
class CampaignContentBuilder
{
    public function __construct(
        protected PlaceholderRenderer $renderer,
        protected LinkTracker $links,
        protected EmailMarketingSettings $settings,
    ) {}

    /**
     * @return array{subject: string, html: string, text: string, headers: array<string, string>, unsubscribe_url: string, links: array<int, string>}
     */
    public function build(EmailCampaign $campaign, EmailContact $contact, ?EmailSend $send, bool $tracking = true): array
    {
        $unsubscribeUrl = $this->unsubscribeUrl($contact, $send);
        $values = $this->renderer->valuesFor($contact, $unsubscribeUrl);

        return $this->compose($campaign->subject, $campaign->preheader, $campaign->html, $campaign->text, $values, $unsubscribeUrl, $contact, $send, $tracking);
    }

    /**
     * Preview / test rendering with sample values (no tracking, placeholder unsubscribe link).
     *
     * @return array{subject: string, html: string, text: string, headers: array<string, string>, unsubscribe_url: string, links: array<int, string>}
     */
    public function preview(?string $subject, ?string $preheader, ?string $html, ?string $text = null): array
    {
        $unsubscribeUrl = route('growth.unsubscribe.show', ['token' => str_repeat('0', 64)]);

        return $this->compose($subject, $preheader, $html, $text, $this->renderer->sampleValues($unsubscribeUrl), $unsubscribeUrl, null, null, false);
    }

    /**
     * Link targets a click on this send may legitimately redirect to.
     *
     * @return array<int, string>
     */
    public function allowedLinks(EmailCampaign $campaign, EmailContact $contact, EmailSend $send): array
    {
        $unsubscribeUrl = $this->unsubscribeUrl($contact, $send);
        $body = HtmlSanitizer::clean($this->renderer->render($campaign->html, $this->renderer->valuesFor($contact, $unsubscribeUrl), true));

        return array_values(array_diff($this->links->links($body), [$unsubscribeUrl]));
    }

    public function unsubscribeUrl(EmailContact $contact, ?EmailSend $send = null): string
    {
        return route('growth.unsubscribe.show', array_filter(['token' => $contact->unsubscribe_token, 'c' => $send?->tracking_token]));
    }

    public function oneClickUrl(EmailContact $contact, ?EmailSend $send = null): string
    {
        return route('growth.unsubscribe.one-click', array_filter(['token' => $contact->unsubscribe_token, 'c' => $send?->tracking_token]));
    }

    /**
     * @param  array<string, string>  $values
     * @return array{subject: string, html: string, text: string, headers: array<string, string>, unsubscribe_url: string, links: array<int, string>}
     */
    protected function compose(?string $subject, ?string $preheader, ?string $html, ?string $text, array $values, string $unsubscribeUrl, ?EmailContact $contact, ?EmailSend $send, bool $tracking): array
    {
        $subject = trim($this->renderer->render($subject, $values, false));
        $body = HtmlSanitizer::clean($this->renderer->render($html, $values, true));
        $bodyLinks = array_values(array_diff($this->links->links($body), [$unsubscribeUrl]));

        $textBody = filled($text)
            ? $this->renderer->render($text, $values, false)
            : HtmlSanitizer::toText($body);

        $pixelUrl = null;

        if ($tracking && $send !== null) {
            if ($this->settings->bool('track_clicks')) {
                $body = $this->links->rewrite($body, $send->tracking_token, [$unsubscribeUrl]);
            }

            if ($this->settings->bool('track_opens')) {
                $pixelUrl = route('growth.track.open', ['token' => $send->tracking_token]);
            }
        }

        $identity = $this->settings->senderIdentity();

        $fullHtml = view('emails.marketing.layout', [
            'subject' => $subject,
            'preheader' => $this->renderer->render($preheader, $values, false),
            'body' => $body,
            'identity' => $identity,
            'unsubscribeUrl' => $unsubscribeUrl,
            'pixelUrl' => $pixelUrl,
        ])->render();

        $footer = array_filter([
            $identity['legal_name'] ?: $identity['name'],
            $identity['address'],
            filled($identity['cui']) ? 'CUI '.$identity['cui'] : null,
        ]);

        $fullText = $textBody."\n\n--\n".implode("\n", $footer)."\n\n".__('growth.unsubscribe.footer_text').' '.$unsubscribeUrl."\n";

        $headers = [];

        if ($contact !== null) {
            $headers['List-Unsubscribe'] = '<'.$this->oneClickUrl($contact, $send).'>';
            $headers['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
            $headers['Precedence'] = 'bulk';
        }

        return ['subject' => $subject, 'html' => $fullHtml, 'text' => $fullText, 'headers' => $headers, 'unsubscribe_url' => $unsubscribeUrl, 'links' => $bodyLinks];
    }
}
