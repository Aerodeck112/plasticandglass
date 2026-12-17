<?php

namespace App\Services\EmailMarketing;

use App\Services\Prospecting\Support\AiGateway;

/**
 * AI draft of a campaign (subject + HTML body). The result is only ever a draft placed in the editor – it goes
 * through the same review / approval / checklist as any other campaign.
 */
class AiCampaignDrafter
{
    public const FEATURE = 'email_drafts';

    public function __construct(protected AiGateway $ai) {}

    public function isAvailable(): bool
    {
        return $this->ai->isConfigured();
    }

    /**
     * @return array{ok: bool, subject: ?string, html: ?string, error: ?string}
     */
    public function draft(string $brief, ?string $audience = null): array
    {
        if (! $this->isAvailable()) {
            return ['ok' => false, 'subject' => null, 'html' => null, 'error' => (string) __('growth.campaigns.ai.unavailable')];
        }

        $system = implode("\n", [
            'Redactezi e-mailuri comerciale în limba română pentru un service auto.',
            'Reguli obligatorii:',
            '- Folosește doar informațiile din brief. Nu inventa prețuri, reduceri, termene, garanții, recenzii, certificări sau parteneriate.',
            '- Fără afirmații absolute („cel mai bun”, „garantat”).',
            '- Poți folosi variabilele {{prenume}}, {{companie}} și {{expeditor}}. Nu adăuga link de dezabonare – este inserat automat.',
            '- HTML simplu: doar <p>, <h2>, <ul>, <li>, <strong>, <a>. Fără stiluri, scripturi sau imagini.',
            '- Maximum 180 de cuvinte.',
            'Format de răspuns, exact:',
            'SUBIECT: <o linie>',
            'HTML:',
            '<corpul mesajului>',
        ]);

        $user = "Brief: ".trim($brief).(filled($audience) ? "\nPublic țintă: ".trim((string) $audience) : '')
            ."\nExpeditor: ".settings('company.name', config('app.name'));

        $result = $this->ai->generate(self::FEATURE, $system, $user, ['max_tokens' => 900, 'temperature' => 0.5]);

        if (! $result['ok'] || ! preg_match('/SUBIECT:\s*(.+?)\s*\n+\s*HTML:\s*(.+)$/su', trim((string) $result['text']), $m)) {
            return ['ok' => false, 'subject' => null, 'html' => null, 'error' => $result['error'] ?: (string) __('growth.campaigns.ai.invalid')];
        }

        $html = HtmlSanitizer::clean(strip_tags(trim($m[2]), '<p><h2><h3><ul><ol><li><strong><em><a><br>'));

        return ['ok' => true, 'subject' => mb_substr(trim(strip_tags($m[1])), 0, 255), 'html' => $html, 'error' => null];
    }
}
