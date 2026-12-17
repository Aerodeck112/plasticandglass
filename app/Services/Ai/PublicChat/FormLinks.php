<?php

namespace App\Services\Ai\PublicChat;

/**
 * Allow-list of intents → form URLs the public assistant may route visitors to.
 *
 * Configured in settings (`ai.intent_urls`); only keys from KEYS with a non-empty, same-site URL are offered.
 */
class FormLinks
{
    public const KEYS = ['quote', 'claim', 'appointment', 'contact'];

    /** Default paths; editable in Setări → Asistent AI. */
    public const DEFAULTS = [
        'quote' => '/cerere-oferta',
        'claim' => '/reparatii-prin-asigurare/solicitare',
        'appointment' => '/programari',
        'contact' => '/contact',
    ];

    /**
     * @return array<string, array{url: string, label: string}>
     */
    public function all(): array
    {
        $configured = settings('ai.intent_urls');
        $configured = is_array($configured) ? $configured : self::DEFAULTS;
        $out = [];

        foreach (self::KEYS as $key) {
            $url = $this->safeUrl($configured[$key] ?? null);

            if ($url !== null) {
                $out[$key] = ['url' => $url, 'label' => __('ai.forms.'.$key)];
            }
        }

        return $out;
    }

    /**
     * @return array{url: string, label: string}|null
     */
    public function get(?string $key): ?array
    {
        return $key === null ? null : ($this->all()[$key] ?? null);
    }

    /**
     * Only site-relative paths or absolute URLs on our own host(s) are accepted.
     */
    public function safeUrl(mixed $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $url = trim($url);

        if (preg_match('#^/(?!/)[^\s<>"\'\\\\]*$#', $url)) {
            return $url;
        }

        return OutputGuard::isOwnUrl($url) ? $url : null;
    }
}
