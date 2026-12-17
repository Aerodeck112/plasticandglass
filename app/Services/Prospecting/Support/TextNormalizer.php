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
        $plain = ' '.str_replace('-', ' ', self::plain(str_replace(['.', ','], ' ', (string) $name))).' ';
        $plain = preg_replace('/\s+/', ' ', $plain) ?? '';
        $plain = preg_replace('/ (s c|sc|s r l|srl|srl d|s a|sa|s c s|scs|s n c|snc|pfa|p f a|i i|ii|i f|if|s r l d|ra|r a) (?= |$)/', ' ', $plain.' ') ?? $plain;
        // run twice to catch adjacent tokens ("SC X SRL")
        $plain = preg_replace('/ (s c|sc|s r l|srl|s a|sa|pfa|ii|if) (?= |$)/', ' ', $plain.' ') ?? $plain;

        return trim(preg_replace('/\s+/', ' ', $plain) ?? '');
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
