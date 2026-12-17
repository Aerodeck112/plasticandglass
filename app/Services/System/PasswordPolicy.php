<?php

namespace App\Services\System;

use Illuminate\Validation\Rules\Password;

/**
 * Password rules driven by Sistem → Setări → Securitate.
 */
class PasswordPolicy
{
    public const MIN_LENGTH_FLOOR = 8;

    public const DEFAULT_MIN_LENGTH = 10;

    public static function minLength(): int
    {
        return max(self::MIN_LENGTH_FLOOR, (int) settings('security.password_min_length', self::DEFAULT_MIN_LENGTH));
    }

    public static function rule(): Password
    {
        $rule = Password::min(self::minLength());

        if (settings('security.password_require_mixed', true)) {
            $rule->letters()->mixedCase()->numbers();
        }

        if (settings('security.password_require_symbols', false)) {
            $rule->symbols();
        }

        return $rule;
    }
}
