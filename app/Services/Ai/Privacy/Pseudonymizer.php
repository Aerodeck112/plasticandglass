<?php

namespace App\Services\Ai\Privacy;

/**
 * Replaces personal data with stable placeholders before text is sent to the AI provider and restores it in the output.
 *
 *  - known values (names, e-mails, phones, plates, VINs taken from the records being discussed) → [NUME_1], [EMAIL_1] …
 *  - pattern detection for e-mail addresses, phone numbers, VINs and Romanian licence plates in free text.
 *
 * One instance = one mapping, so the same value always gets the same placeholder within a conversation/loop.
 */
class Pseudonymizer
{
    public const TYPES = ['name' => 'NUME', 'email' => 'EMAIL', 'phone' => 'TELEFON', 'plate' => 'NR_AUTO', 'vin' => 'VIN'];

    /** Romanian county codes used on licence plates (keeps the plate pattern from matching ordinary upper-case words). */
    public const PLATE_COUNTIES = 'AB|AR|AG|BC|BH|BN|BT|BV|BR|BZ|CS|CL|CJ|CT|CV|DB|DJ|GL|GR|GJ|HR|HD|IL|IS|IF|MM|MH|MS|NT|OT|PH|SM|SJ|SB|SV|TR|TM|TL|VS|VL|VN|B';

    /** @var array<string, string> placeholder => original */
    protected array $map = [];

    /** @var array<string, string> normalised original => placeholder */
    protected array $reverse = [];

    /** @var array<string, int> */
    protected array $counters = [];

    /**
     * Register known values: ['name' => ['Ion Popescu'], 'email' => [...], 'phone' => [...], 'plate' => [...], 'vin' => [...]].
     *
     * @param  array<string, array<int, string|null>|string|null>  $known
     */
    public function learn(array $known): static
    {
        foreach ($known as $type => $values) {
            if (! isset(self::TYPES[$type])) {
                continue;
            }

            foreach ((array) $values as $value) {
                $value = trim((string) $value);

                if (mb_strlen($value) >= 3) {
                    $this->placeholderFor($type, $value);
                }
            }
        }

        return $this;
    }

    /**
     * @param  array<string, array<int, string|null>|string|null>  $known
     */
    public function pseudonymize(string $text, array $known = []): string
    {
        $this->learn($known);

        // 1. Known values, longest first so "Ion Popescu" wins over "Ion".
        $originals = array_values($this->map);
        usort($originals, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($originals as $original) {
            $placeholder = $this->reverse[$this->normalise($original)];
            $text = (string) preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($original, '/').'(?![\p{L}\p{N}])/iu', $placeholder, $text);
        }

        // 2. Patterns in free text.
        $text = $this->replacePattern('/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.[\p{L}]{2,}/u', 'email', $text);
        $text = $this->replacePattern('/\b(?=[A-HJ-NPR-Z0-9]*[A-HJ-NPR-Z])(?=[A-HJ-NPR-Z0-9]*[0-9])[A-HJ-NPR-Z0-9]{17}\b/', 'vin', $text);
        $text = $this->replacePattern('/(?<![\p{L}\p{N}\[_])(?:'.self::PLATE_COUNTIES.')[\s\-]?\d{2,3}[\s\-]?[A-Z]{3}(?![\p{L}\p{N}_])/u', 'plate', $text);
        $text = $this->replacePattern(
            '/(?<![\p{L}\p{N}_\-.,])(?:(?:\+|00)[1-9]\d{0,2}(?:[\s\-\/]?\d){8,11}|0\d{3}\.\d{3}\.\d{3}|0\d(?:[\s\-\/]?\d){7,9})(?![\p{L}\p{N}_]|[.,]\d)/u',
            'phone',
            $text,
        );

        return $text;
    }

    public function restore(string $text): string
    {
        if ($this->map === []) {
            return $text;
        }

        return (string) preg_replace_callback('/\[(?:NUME|EMAIL|TELEFON|NR_AUTO|VIN)_\d+\]/i', function (array $match): string {
            return $this->map[strtoupper($match[0])] ?? $match[0];
        }, $text);
    }

    /**
     * Restore placeholders in every string of a nested array (tool arguments, proposals).
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function restoreArray(array $data): array
    {
        array_walk_recursive($data, function (&$value): void {
            if (is_string($value)) {
                $value = $this->restore($value);
            }
        });

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function map(): array
    {
        return $this->map;
    }

    protected function replacePattern(string $pattern, string $type, string $text): string
    {
        return (string) preg_replace_callback($pattern, fn (array $match): string => $this->placeholderFor($type, $match[0]), $text);
    }

    protected function placeholderFor(string $type, string $value): string
    {
        $key = $this->normalise($value);

        if (isset($this->reverse[$key])) {
            return $this->reverse[$key];
        }

        $this->counters[$type] = ($this->counters[$type] ?? 0) + 1;
        $placeholder = '['.self::TYPES[$type].'_'.$this->counters[$type].']';

        $this->map[$placeholder] = $value;
        $this->reverse[$key] = $placeholder;

        return $placeholder;
    }

    protected function normalise(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
