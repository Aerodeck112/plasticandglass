<?php

namespace App\Services\Prospecting\Support;

use Illuminate\Support\Str;

class TextNormalizer
{
    /**
     * Lower-case ASCII text without diacritics, punctuation collapsed to single spaces.
     */
    public static function plain(?string $value): string
    {
        $value = Str::ascii(mb_strtolower((string) $value));
        $value = preg_replace('/[^a-z0-9\-]+/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    /**
     * Company name without legal form (SRL, SA, PFA …) for fuzzy comparison.
     */
    public static function companyKey(?string $name): string
    {
        $tokens = preg_split('/\s+/', str_replace('-', ' ', self::plain(str_replace(['.', ','], ' ', (string) $name))), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // "S R L" (from "S.R.L.") → "srl": merge runs of single letters.
        $merged = [];
        $run = '';

        foreach ($tokens as $token) {
            if (strlen($token) === 1 && ctype_alpha($token)) {
                $run .= $token;

                continue;
            }

            if ($run !== '') {
                $merged[] = $run;
                $run = '';
            }

            $merged[] = $token;
        }

        if ($run !== '') {
            $merged[] = $run;
        }

        $legal = ['sc', 'srl', 'srld', 'sa', 'scs', 'snc', 'sca', 'pfa', 'ii', 'if', 'ra', 'd'];

        while ($merged !== [] && in_array($merged[0], $legal, true)) {
            array_shift($merged);
        }

        while ($merged !== [] && in_array(end($merged), $legal, true)) {
            array_pop($merged);
        }

        return implode(' ', $merged);
    }

    public static function localityKey(?string $locality): string
    {
        $plain = str_replace('-', ' ', self::plain($locality));
        $plain = preg_replace('/^(municipiul|mun|orasul|oras|comuna|com|sat|satul) /', '', $plain) ?? $plain;
        // "Tg. Mureș" / "Tg Mures" / "Tirgu Mures" → "targu mures"
        $plain = preg_replace('/^(tg|tirgu) /', 'targu ', $plain) ?? $plain;

        return trim($plain);
    }

    public static function cuiDigits(?string $cui): string
    {
        return ltrim(preg_replace('/\D/', '', (string) $cui) ?? '', '0');
    }
}
