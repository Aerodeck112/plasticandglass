<?php

namespace App\Enums\Concerns;

/**
 * Shared behaviour of the string-backed enums in App\Enums.
 * Each enum implements `langKey()` (e.g. "enums.lead_type"); labels live in lang/<locale>/enums.php.
 * Enums also implement Filament's HasLabel (and HasColor where colours exist), so Filament selects,
 * badges and text columns render them automatically when the attribute is cast to the enum.
 */
trait EnumHelpers
{
    /**
     * Human readable (Romanian) label.
     */
    public function label(): string
    {
        return (string) __(static::langKey().'.'.$this->value);
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    /**
     * @return array<string, string> value => label (for selects)
     */
    public static function options(): array
    {
        $options = [];

        foreach (static::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(static::cases(), 'value');
    }
}
