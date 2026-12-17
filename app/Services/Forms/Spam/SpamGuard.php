<?php

namespace App\Services\Forms\Spam;

use App\Services\Forms\FormSchema;
use App\Services\Forms\Security\FormTokens;
use Illuminate\Http\Request;

/**
 * Captcha-free spam scoring. A submission whose score reaches the threshold is stored as spam (no lead, no
 * e-mail) and the visitor sees the normal success page, so a bot learns nothing.
 *
 * Signals: honeypot field filled (+100), missing / forged time token (+70), filled faster than the minimum time
 * (+70), links (+20 each, max 60), spam vocabulary (+35), text mostly in a non-Latin script (+35), URL in a name
 * field (+60), the same text in every field (+30).
 *
 * Optional third-party captcha: bind a CaptchaVerifier in FormsServiceProvider and set forms.captcha_provider –
 * off by default, see docs/internal/FORMS_REBUILD.md.
 */
class SpamGuard
{
    public const HONEYPOT = 'website_url';

    public const TOKEN = '_pg_ft';

    public const THRESHOLD = 60;

    public const KEYWORDS = [
        'viagra', 'cialis', 'casino', 'crypto', 'bitcoin', 'forex', 'backlink', 'seo service', 'seo expert', 'guest post', 'porn', 'escort',
        'loan offer', 'make money', 'earn money', 'web traffic', 'link building', 'telegram', 'whatsapp group', 'click here', 'investment opportunity',
    ];

    public function __construct(protected FormTokens $tokens) {}

    /**
     * @param  array<string, mixed>  $data  cleaned form data
     * @return array{score: int, reasons: array<int, string>, token_id: ?string}
     */
    public function assess(Request $request, FormSchema $schema, array $data): array
    {
        $score = 0;
        $reasons = [];
        $add = function (int $points, string $reason) use (&$score, &$reasons): void {
            $score += $points;
            $reasons[] = $reason;
        };

        if (filled($request->input(self::HONEYPOT))) {
            $add(100, 'honeypot');
        }

        // Optional captcha hook (off unless a verifier is bound AND forms.captcha_provider is set).
        if (filled(settings('forms.captcha_provider')) && app()->bound(CaptchaVerifier::class) && ! app(CaptchaVerifier::class)->verify($request)) {
            $add(100, 'captcha');
        }

        $token = $this->tokens->read($schema->key, $request->input(self::TOKEN));
        $minimum = max(0, (int) ($schema->setting('min_fill_seconds') ?? settings('forms.min_fill_seconds', 3)));

        if (! $token['valid']) {
            $add(70, 'time_token_invalid');
        } elseif ($token['age'] < $minimum) {
            $add(70, 'too_fast');
        }

        $texts = [];
        $names = [];

        foreach ($schema->valueFields() as $field) {
            $value = $data[$field['name']] ?? null;

            if (! is_string($value) || $value === '') {
                continue;
            }

            if ($field['type'] === 'textarea') {
                $texts[] = $value;
            } elseif (in_array($field['map'] ?? null, ['name', 'first_name', 'last_name', 'company_name'], true)) {
                $names[] = $value;
            }
        }

        $text = mb_strtolower(implode("\n", $texts));

        if ($text !== '') {
            $links = preg_match_all('#(https?://|www\.)\S+|\[url|<a\s#iu', $text);

            if ($links > 0) {
                $add(min(60, 20 * $links), 'links:'.$links);
            }

            foreach (self::KEYWORDS as $keyword) {
                if (str_contains($text, $keyword)) {
                    $add(35, 'keyword');
                    break;
                }
            }

            $letters = preg_match_all('/\pL/u', $text);
            $foreign = preg_match_all('/[\p{Cyrillic}\p{Han}\p{Arabic}\p{Hebrew}\p{Thai}\p{Hangul}\p{Hiragana}\p{Katakana}]/u', $text);

            if ($letters >= 10 && $foreign / $letters > 0.5) {
                $add(35, 'script');
            }
        }

        foreach ($names as $name) {
            if (preg_match('#https?://|www\.|\.(com|ru|cn|xyz|top|info)\b#i', $name)) {
                $add(60, 'url_in_name');
                break;
            }
        }

        if ($texts !== [] && $names !== [] && in_array(mb_strtolower($names[0]), array_map('mb_strtolower', $texts), true)) {
            $add(30, 'repeated_text');
        }

        return ['score' => min($score, 999), 'reasons' => $reasons, 'token_id' => $token['id']];
    }

    public function isSpam(int $score): bool
    {
        return $score >= max(1, (int) settings('forms.spam_threshold', self::THRESHOLD));
    }
}
