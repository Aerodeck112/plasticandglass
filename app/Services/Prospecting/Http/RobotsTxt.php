<?php

namespace App\Services\Prospecting\Http;

/**
 * Minimal robots.txt evaluator (RFC 9309): user-agent groups, Allow / Disallow with `*` and `$`,
 * longest-match wins (Allow wins ties), Crawl-delay.
 */
class RobotsTxt
{
    /** @var array<string, array{rules: array<int, array{allow: bool, path: string}>, delay: ?float}> */
    protected array $groups = [];

    public function __construct(string $content)
    {
        $agents = [];
        $inRules = false;

        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');

            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }

                $agents[] = strtolower($value);
                $this->groups[strtolower($value)] ??= ['rules' => [], 'delay' => null];

                continue;
            }

            if ($agents === []) {
                continue;
            }

            if ($field === 'allow' || $field === 'disallow') {
                $inRules = true;

                foreach ($agents as $agent) {
                    if ($value !== '') {
                        $this->groups[$agent]['rules'][] = ['allow' => $field === 'allow', 'path' => $value];
                    }
                }
            } elseif ($field === 'crawl-delay') {
                $inRules = true;

                foreach ($agents as $agent) {
                    $this->groups[$agent]['delay'] = is_numeric($value) ? (float) $value : null;
                }
            }
        }
    }

    public function isAllowed(string $path, string $userAgentToken): bool
    {
        $group = $this->groupFor($userAgentToken);

        if ($group === null) {
            return true;
        }

        $path = $path === '' ? '/' : $path;
        $best = null;

        foreach ($group['rules'] as $rule) {
            if (! $this->matches($rule['path'], $path)) {
                continue;
            }

            $length = strlen($rule['path']);

            if ($best === null || $length > $best['length'] || ($length === $best['length'] && $rule['allow'])) {
                $best = ['length' => $length, 'allow' => $rule['allow']];
            }
        }

        return $best === null ? true : $best['allow'];
    }

    public function crawlDelay(string $userAgentToken): ?float
    {
        return $this->groupFor($userAgentToken)['delay'] ?? null;
    }

    /**
     * @return array{rules: array<int, array{allow: bool, path: string}>, delay: ?float}|null
     */
    protected function groupFor(string $token): ?array
    {
        $token = strtolower($token);

        foreach ($this->groups as $agent => $group) {
            if ($agent !== '*' && $agent !== '' && str_contains($token, $agent)) {
                return $group;
            }
        }

        return $this->groups['*'] ?? null;
    }

    protected function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $pattern = $anchored ? substr($pattern, 0, -1) : $pattern;
        $regex = '#^'.str_replace('\*', '.*', preg_quote($pattern, '#')).($anchored ? '$' : '').'#';

        return (bool) preg_match($regex, $path);
    }
}
