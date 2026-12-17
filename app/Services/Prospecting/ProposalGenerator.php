<?php

namespace App\Services\Prospecting;

use App\Models\Prospect;
use App\Services\Prospecting\Support\AiGateway;

/**
 * Writes a personalised Romanian commercial proposal DRAFT (subject + body) into the prospect.
 *
 * This class never sends anything: it has no mailer dependency at all. The draft must be reviewed, the prospect
 * approved, and any sending goes through the e-mail marketing approval flow.
 */
class ProposalGenerator
{
    public const AI_FEATURE = 'b2b_drafts';

    public function __construct(protected AiGateway $ai) {}

    public function aiConfigured(): bool
    {
        return $this->ai->isConfigured();
    }

    /**
     * @return array{subject: string, body: string, via: 'ai'|'template', ai_attempted: bool, error: ?string, cost: float}
     */
    public function generate(Prospect $prospect, bool $allowAi = true): array
    {
        $facts = $this->facts($prospect);
        $attempted = false;
        $error = null;
        $cost = 0.0;

        if ($allowAi && $this->ai->isConfigured()) {
            $attempted = true;
            $result = $this->ai->generate(self::AI_FEATURE, $this->systemPrompt(), $this->userPrompt($facts), ['max_tokens' => 700, 'temperature' => 0.4]);
            $parsed = $result['ok'] ? $this->parseAi((string) $result['text']) : null;

            if ($parsed !== null) {
                return $this->store($prospect, $parsed['subject'], $parsed['body'], 'ai', true, null, (float) $result['cost']);
            }

            $error = $result['error'] ?? 'răspuns AI invalid';
            $cost = (float) $result['cost'];
        }

        [$subject, $body] = $this->template($facts);

        return $this->store($prospect, $subject, $body, 'template', $attempted, $error, $cost);
    }

    /**
     * Verified facts only – exactly what may appear in a proposal.
     *
     * @return array<string, mixed>
     */
    public function facts(Prospect $prospect): array
    {
        $vehicle = [];

        foreach ((array) $prospect->evidence as $item) {
            if (($item['type'] ?? null) === 'vehicle_usage') {
                $vehicle[] = (string) ($item['label'] ?? '');
            }
        }

        return [
            'company_name' => (string) $prospect->company_name,
            'industry' => $prospect->industry_category ? IndustryCatalog::label($prospect->industry_category) : null,
            'locality' => $prospect->locality,
            'vehicle_evidence' => array_values(array_unique(array_filter($vehicle))),
            'services' => array_values(array_filter(array_column((array) $prospect->relevant_services, 'title'))),
            'sender_company' => (string) settings('company.name', config('app.name')),
            'sender_website' => settings('company.website'),
            'sender_phone' => settings('company.phone'),
            'sender_email' => settings('company.email'),
            'sender_city' => settings('company.city'),
        ];
    }

    public function systemPrompt(): string
    {
        return implode("\n", [
            'Ești asistentul comercial al unui service auto din România și redactezi propuneri de colaborare B2B în limba română.',
            'Reguli obligatorii:',
            '- Folosește EXCLUSIV faptele din lista „Date verificate”. Nu inventa nimic: fără mărimea flotei, cifre, prețuri, reduceri, termene, clienți, certificări, parteneriate cu asigurători sau garanții.',
            '- Dacă o informație lipsește, nu o menționa.',
            '- Ton profesionist, concis (maximum 160 de cuvinte), fără superlative și fără promisiuni.',
            '- Încheie cu o invitație la o discuție și cu datele de contact ale expeditorului, doar dacă sunt furnizate.',
            '- Textul este o ciornă care va fi verificată de un om înainte de orice trimitere.',
            'Format de răspuns, exact:',
            'SUBIECT: <o linie>',
            'MESAJ:',
            '<corpul mesajului, text simplu>',
        ]);
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    public function userPrompt(array $facts): string
    {
        $lines = ['Date verificate:'];
        $lines[] = '- Companie destinatară: '.$facts['company_name'];

        foreach ([
            'industry' => 'Domeniu de activitate',
            'locality' => 'Localitate',
        ] as $key => $label) {
            if (filled($facts[$key])) {
                $lines[] = "- {$label}: ".$facts[$key];
            }
        }

        if ($facts['vehicle_evidence'] !== []) {
            $lines[] = '- Mențiuni publice pe site-ul companiei legate de autovehicule: '.implode(', ', $facts['vehicle_evidence']);
        }

        if ($facts['services'] !== []) {
            $lines[] = '- Servicii ale expeditorului relevante pentru destinatar: '.implode(', ', $facts['services']);
        }

        $lines[] = '- Expeditor: '.$facts['sender_company'];

        foreach (['sender_city' => 'Localitate expeditor', 'sender_phone' => 'Telefon expeditor', 'sender_email' => 'E-mail expeditor', 'sender_website' => 'Site expeditor'] as $key => $label) {
            if (filled($facts[$key])) {
                $lines[] = "- {$label}: ".$facts[$key];
            }
        }

        $lines[] = '';
        $lines[] = 'Redactează propunerea de colaborare respectând regulile.';

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array{0: string, 1: string}
     */
    public function template(array $facts): array
    {
        $subject = (string) __('growth.proposal.subject', ['sender' => $facts['sender_company'], 'company' => $facts['company_name']]);

        $paragraphs = [(string) __('growth.proposal.greeting')];

        $paragraphs[] = filled($facts['sender_city'])
            ? (string) __('growth.proposal.intro_city', ['sender' => $facts['sender_company'], 'city' => $facts['sender_city']])
            : (string) __('growth.proposal.intro', ['sender' => $facts['sender_company']]);

        if (filled($facts['industry'])) {
            $paragraphs[] = (string) __('growth.proposal.industry', ['company' => $facts['company_name'], 'industry' => mb_strtolower((string) $facts['industry'])]);
        }

        if ($facts['services'] !== []) {
            $paragraphs[] = __('growth.proposal.services')."\n".implode("\n", array_map(fn ($s) => '- '.$s, $facts['services']));
        }

        $paragraphs[] = (string) __('growth.proposal.call_to_action');

        $contact = array_filter([
            filled($facts['sender_phone']) ? __('growth.proposal.phone', ['phone' => $facts['sender_phone']]) : null,
            filled($facts['sender_email']) ? __('growth.proposal.email', ['email' => $facts['sender_email']]) : null,
            filled($facts['sender_website']) ? (string) $facts['sender_website'] : null,
        ]);

        $paragraphs[] = trim(__('growth.proposal.signature', ['sender' => $facts['sender_company']])."\n".implode("\n", $contact));

        return [mb_substr($subject, 0, 255), implode("\n\n", $paragraphs)];
    }

    /**
     * @return array{subject: string, body: string}|null
     */
    protected function parseAi(string $text): ?array
    {
        $text = trim(strip_tags($text));

        if (! preg_match('/SUBIECT:\s*(.+?)\s*\n+\s*MESAJ:\s*(.+)$/su', $text, $m)) {
            return null;
        }

        $subject = trim(preg_replace('/\s+/', ' ', $m[1]) ?? '');
        $body = trim($m[2]);

        return $subject !== '' && mb_strlen($body) >= 40 ? ['subject' => mb_substr($subject, 0, 255), 'body' => $body] : null;
    }

    /**
     * @return array{subject: string, body: string, via: 'ai'|'template', ai_attempted: bool, error: ?string, cost: float}
     */
    protected function store(Prospect $prospect, string $subject, string $body, string $via, bool $attempted, ?string $error, float $cost = 0.0): array
    {
        $prospect->forceFill(['proposal_subject' => $subject, 'proposal_draft' => $body])->save();

        return ['subject' => $subject, 'body' => $body, 'via' => $via, 'ai_attempted' => $attempted, 'error' => $error, 'cost' => $cost];
    }
}
