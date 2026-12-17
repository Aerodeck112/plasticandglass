<?php

namespace App\Services\Forms;

use App\Models\Vehicle;

/**
 * Normalisation / validation helpers for Romanian contact and vehicle data.
 */
class Normalizer
{
    /**
     * Returns the phone number in E.164 form (+40XXXXXXXXX for Romanian numbers) or null when it is not a plausible number.
     */
    public static function phone(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || preg_match('/[^0-9+\s().\/-]/', $value)) {
            return null;
        }

        $plus = str_starts_with($value, '+');
        $digits = (string) preg_replace('/\D/', '', $value);

        if (! $plus && str_starts_with($digits, '00')) {
            $plus = true;
            $digits = substr($digits, 2);
        }

        if (! $plus && strlen($digits) === 11 && str_starts_with($digits, '40')) {
            $plus = true;
        }

        if ($plus) {
            if (str_starts_with($digits, '40')) {
                $national = ltrim(substr($digits, 2), '0');

                return preg_match('/^[237]\d{8}$/', $national) ? '+40'.$national : null;
            }

            // Other countries: accept a plausible international number as typed.
            return preg_match('/^[1-9]\d{7,14}$/', $digits) ? '+'.$digits : null;
        }

        return preg_match('/^0[237]\d{8}$/', $digits) ? '+40'.substr($digits, 1) : null;
    }

    /**
     * Spellings under which the same phone number may already be stored (CRM-entered data is not normalised).
     *
     * @return array<int, string>
     */
    public static function phoneVariants(?string $normalized): array
    {
        if (blank($normalized)) {
            return [];
        }

        $variants = [$normalized, ltrim($normalized, '+')];

        if (str_starts_with($normalized, '+40')) {
            $national = '0'.substr($normalized, 3);
            $variants[] = $national;
            $variants[] = '0040'.substr($normalized, 3);
            $variants[] = substr($national, 0, 4).' '.substr($national, 4, 3).' '.substr($national, 7);
        }

        return array_values(array_unique($variants));
    }

    public static function plate(?string $value): ?string
    {
        return Vehicle::normalizePlate($value);
    }

    /** A plate is accepted when it has 4–10 letters/digits and at least one digit (Romanian, temporary and foreign plates). */
    public static function isPlausiblePlate(?string $normalized): bool
    {
        return is_string($normalized) && preg_match('/^(?=.*\d)[A-Z0-9]{4,10}$/', $normalized) === 1;
    }

    public static function vin(?string $value): ?string
    {
        return Vehicle::normalizeVin($value);
    }

    /** 17 characters, letters I, O and Q are never used in a VIN. */
    public static function isValidVin(?string $normalized): bool
    {
        return is_string($normalized) && preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $normalized) === 1;
    }

    public static function cui(?string $value): ?string
    {
        $value = strtoupper((string) preg_replace('/\s+/', '', (string) $value));
        $value = (string) preg_replace('/^RO/', '', $value);

        return preg_match('/^\d{2,10}$/', $value) ? $value : null;
    }

    public static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        // Strip control characters (keep new lines and tabs) and collapse the surrounding white space.
        $value = (string) preg_replace('/[^\P{C}\n\t]/u', '', str_replace(["\r\n", "\r"], "\n", (string) $value));
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
