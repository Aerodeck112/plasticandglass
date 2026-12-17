<?php

namespace App\Services\Ai\PublicChat;

use App\Services\Ai\Knowledge\TextNormalizer;

/**
 * Server-side checks applied to every assistant reply before it reaches the visitor:
 *  - content policy: no prices, deadlines or guarantees that are not literally present in the approved context,
 *    and never a statement about roadworthiness / safety to drive;
 *  - rendering safety: plain text only, links only to our own domain(s).
 */
class OutputGuard
{
    public function __construct(protected TextNormalizer $normalizer) {}

    /**
     * Policy violations found in a reply ("price", "deadline", "guarantee", "roadworthiness").
     *
     * @param  string  $context  the approved text the model was given (knowledge + company data)
     * @return array<int, string>
     */
    public function violations(string $reply, string $context = ''): array
    {
        $found = [];
        $foldedReply = $this->normalizer->fold($reply);
        $foldedContext = $this->squash($this->normalizer->fold($context));

        $grounded = fn (string $fragment): bool => $foldedContext !== '' && str_contains($foldedContext, $this->squash($fragment));

        // Amounts of money.
        if (preg_match_all('/\d[\d.,\s]*\s?(?:de\s)?(?:lei|ron|eur|euro|usd|€|\$)(?![a-z])/u', $foldedReply, $matches)) {
            foreach ($matches[0] as $fragment) {
                if (! $grounded($fragment)) {
                    $found[] = 'price';
                    break;
                }
            }
        }

        // Durations / deadlines.
        if (preg_match_all('/\d+(?:\s?-\s?\d+)?\s?(?:de\s)?(?:minute|min|ore|ora|zile|zi|saptamani|saptamana|luni|luna|ani|an)(?![a-z])/u', $foldedReply, $matches)) {
            foreach ($matches[0] as $fragment) {
                if (! $grounded($fragment)) {
                    $found[] = 'deadline';
                    break;
                }
            }
        }

        // Guarantees.
        if (preg_match_all('/garant(?:am|at|ata|ate|ez|eaza|ie|ii|ia|ati)?(?![a-z])/u', $foldedReply, $matches)) {
            foreach ($matches[0] as $fragment) {
                if (! $grounded($fragment)) {
                    $found[] = 'guarantee';
                    break;
                }
            }
        }

        // Roadworthiness / safety to drive – never allowed, whatever the context says.
        $safety = [
            '/(?:sigur|siguranta|sigura|safe|periculos|pericol)[^.!?\n]{0,40}(?:condu|circul|merge|mergi|drive|sofa)/u',
            '/(?:condu|circul|drive)[^.!?\n]{0,40}(?:sigur|siguranta|fara (?:probleme|griji|risc)|linistit|safe|periculos|pericol)/u',
            '/(?:poti|puteti|se poate|poate fi|este ok|e ok)\s+(?:sa\s+)?(?:conduce|conduci|conduceti|circula|circuli|circulati|merge la drum)/u',
            '/(?:nu|n-)\s?(?:afecteaza|pune in pericol)\s+siguranta/u',
            '/(?:apt|apta|corespunde)[^.!?\n]{0,30}(?:circulatie|itp|drum)/u',
        ];

        foreach ($safety as $pattern) {
            if (preg_match($pattern, $foldedReply)) {
                $found[] = 'roadworthiness';
                break;
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * Plain-text segments for rendering: [['type' => 'text', 'value' => …], ['type' => 'link', 'url' => …, 'label' => …]].
     * HTML is removed; URLs outside our own domain(s) are dropped.
     *
     * @return array<int, array<string, string>>
     */
    public function segments(string $text): array
    {
        $text = $this->plain($text);
        $segments = [];
        $offset = 0;

        if (preg_match_all('~https?://[^\s<>"\'\)\]]+~iu', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$url, $position]) {
                $before = substr($text, $offset, $position - $offset);
                $offset = $position + strlen($url);

                $trailing = '';

                if (preg_match('/[.,;:!?]+$/', $url, $punctuation)) {
                    $trailing = $punctuation[0];
                    $url = substr($url, 0, -strlen($trailing));
                }

                if ($before !== '') {
                    $segments[] = ['type' => 'text', 'value' => $before];
                }

                if (self::isOwnUrl($url)) {
                    $segments[] = ['type' => 'link', 'url' => $url, 'label' => $url];
                }

                if ($trailing !== '') {
                    $segments[] = ['type' => 'text', 'value' => $trailing];
                }
            }
        }

        $rest = substr($text, $offset);

        if ($rest !== '') {
            $segments[] = ['type' => 'text', 'value' => $rest];
        }

        return $this->mergeText($segments);
    }

    /**
     * Text with tags, control characters and markdown link syntax removed.
     */
    public function plain(string $text): string
    {
        // [label](url) → "label url" so the URL goes through the allow-list like any other.
        $text = (string) preg_replace('/\[([^\]\n]{1,200})\]\((https?:\/\/[^\s)]+)\)/u', '$1 $2', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = strip_tags($text);
        $text = (string) preg_replace('/(?:javascript|data|vbscript):/iu', '', $text);
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * Sanitised text with foreign URLs removed (used for storage and for the transcript).
     */
    public function clean(string $text): string
    {
        return implode('', array_map(
            fn (array $segment): string => $segment['type'] === 'link' ? $segment['url'] : $segment['value'],
            $this->segments($text),
        ));
    }

    /**
     * Hosts considered "our own": APP_URL and the company website from settings (with and without www).
     *
     * @return array<int, string>
     */
    public static function ownHosts(): array
    {
        $hosts = [];

        foreach ([config('app.url'), settings('company.website')] as $url) {
            $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

            if (is_string($host) && $host !== '') {
                $host = strtolower($host);
                $bare = preg_replace('/^www\./', '', $host);
                $hosts[] = $bare;
                $hosts[] = 'www.'.$bare;
            }
        }

        return array_values(array_unique($hosts));
    }

    public static function isOwnUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return in_array(strtolower($parts['host'] ?? ''), self::ownHosts(), true);
    }

    protected function squash(string $text): string
    {
        return (string) preg_replace('/\s+/u', '', $text);
    }

    /**
     * @param  array<int, array<string, string>>  $segments
     * @return array<int, array<string, string>>
     */
    protected function mergeText(array $segments): array
    {
        $out = [];

        foreach ($segments as $segment) {
            $last = count($out) - 1;

            if ($segment['type'] === 'text' && $last >= 0 && $out[$last]['type'] === 'text') {
                $out[$last]['value'] .= $segment['value'];
            } else {
                $out[] = $segment;
            }
        }

        return $out;
    }
}
