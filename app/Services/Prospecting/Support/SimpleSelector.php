<?php

namespace App\Services\Prospecting\Support;

/**
 * Converts a deliberately small CSS subset to XPath: `tag`, `.class`, `#id`, `[attr]`, `[attr=value]`,
 * compound (`div.card.active`), descendant (space) and child (`>`) combinators. Returns null for anything else.
 */
class SimpleSelector
{
    public static function toXPath(string $selector, bool $relative = false): ?string
    {
        $selector = trim(preg_replace('/\s*>\s*/', ' > ', trim($selector)) ?? '');

        if ($selector === '' || strlen($selector) > 200) {
            return null;
        }

        $xpath = $relative ? '.' : '';
        $axis = '//';

        foreach (preg_split('/\s+/', $selector) ?: [] as $part) {
            if ($part === '>') {
                $axis = '/';

                continue;
            }

            $step = self::compound($part);

            if ($step === null) {
                return null;
            }

            $xpath .= $axis.$step;
            $axis = '//';
        }

        return $xpath === '' || $xpath === '.' ? null : $xpath;
    }

    protected static function compound(string $part): ?string
    {
        if (! preg_match('/^([a-zA-Z][a-zA-Z0-9]*|\*)?((?:[.#][A-Za-z0-9_\-]+|\[[A-Za-z0-9_\-]+(?:=["\']?[^"\'\]]*["\']?)?\])*)$/', $part, $m) || $part === '') {
            return null;
        }

        $step = ($m[1] ?? '') !== '' ? strtolower($m[1]) : '*';

        preg_match_all('/([.#])([A-Za-z0-9_\-]+)|\[([A-Za-z0-9_\-]+)(?:=["\']?([^"\'\]]*)["\']?)?\]/', $m[2] ?? '', $tokens, PREG_SET_ORDER);

        foreach ($tokens as $token) {
            if (($token[1] ?? '') === '.') {
                $step .= '[contains(concat(" ", normalize-space(@class), " "), " '.$token[2].' ")]';
            } elseif (($token[1] ?? '') === '#') {
                $step .= '[@id="'.$token[2].'"]';
            } elseif (isset($token[4]) && array_key_exists(4, $token)) {
                $step .= '[@'.$token[3].'="'.str_replace('"', '', $token[4]).'"]';
            } else {
                $step .= '[@'.$token[3].']';
            }
        }

        return $step;
    }
}
