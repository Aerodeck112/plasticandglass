<?php

namespace App\Support;

/**
 * Money maths for quotes / work orders.
 *
 * Amounts are decimals with 2 places (never floats in the database, never integer "bani" columns).
 * Internally everything is converted to integer minor units, so there is no float drift and no bcmath
 * dependency. Rounding is "half up" (half away from zero) to 2 decimals.
 *
 * Conventions used by Money::totals():
 *  - unit prices are VAT-exclusive;
 *  - line_total   = quantity × unit_price − line discount (discount_percent), VAT-exclusive;
 *  - subtotal     = Σ line_total;
 *  - discount_total = global (document level) discount, VAT-exclusive, capped at subtotal and spread
 *                     proportionally over the lines so that VAT is computed per line / per rate;
 *  - vat_total    = Σ round(line net after global discount × line VAT rate);
 *  - total        = subtotal − discount_total + vat_total.
 */
class Money
{
    public const SCALE = 2;

    /**
     * Normalise any numeric input to a decimal string with 2 places ("1234.50").
     */
    public static function normalize(int|float|string|null $amount): string
    {
        return self::fromMinor(self::toMinor($amount));
    }

    /**
     * Round half up to 2 decimals and return a float (for casts / comparisons in views).
     */
    public static function round(int|float|string|null $amount): float
    {
        return (float) self::normalize($amount);
    }

    public static function add(int|float|string|null ...$amounts): string
    {
        return self::fromMinor(array_sum(array_map(self::toMinor(...), $amounts)));
    }

    public static function subtract(int|float|string|null $a, int|float|string|null $b): string
    {
        return self::fromMinor(self::toMinor($a) - self::toMinor($b));
    }

    /**
     * $amount × $factor (e.g. quantity × unit price), rounded half up to 2 decimals.
     */
    public static function multiply(int|float|string|null $amount, int|float|string|null $factor): string
    {
        // factor with 4 decimal places of precision
        return self::fromMinor(self::divRound(self::toMinor($amount) * self::toScaled($factor, 4), 10000));
    }

    /**
     * $percent % of $amount, rounded half up to 2 decimals.
     */
    public static function percentOf(int|float|string|null $amount, int|float|string|null $percent): string
    {
        return self::fromMinor(self::percentMinor(self::toMinor($amount), $percent));
    }

    /**
     * VAT amount for a VAT-exclusive net amount.
     */
    public static function vat(int|float|string|null $net, int|float|string|null $rate): string
    {
        return self::percentOf($net, $rate);
    }

    public static function withVat(int|float|string|null $net, int|float|string|null $rate): string
    {
        return self::add($net, self::vat($net, $rate));
    }

    /**
     * Line total (VAT-exclusive): quantity × unit_price − discount_percent.
     */
    public static function lineTotal(int|float|string|null $quantity, int|float|string|null $unitPrice, int|float|string|null $discountPercent = 0): string
    {
        return self::fromMinor(self::lineMinor($quantity, $unitPrice, $discountPercent)['net']);
    }

    /**
     * Full totals for a set of line items.
     *
     * Each item is an array or object (e.g. QuoteItem) exposing: quantity, unit_price,
     * discount_percent (optional), vat_rate (optional – falls back to $defaultVatRate, then 0).
     *
     * @param  iterable<int|string, array<string, mixed>|object>  $items
     * @param  int|float|string|null  $globalDiscount  amount (VAT-exclusive) or percent when $globalDiscountIsPercent
     * @return array{
     *     lines: array<int|string, array{gross: string, discount: string, line_total: string, global_discount: string, taxable: string, vat_rate: string, vat: string, total: string}>,
     *     gross_total: string,
     *     line_discount_total: string,
     *     subtotal: string,
     *     discount_total: string,
     *     taxable_total: string,
     *     vat_total: string,
     *     total: string,
     *     vat_breakdown: array<string, array{rate: string, taxable: string, vat: string}>
     * }
     */
    public static function totals(iterable $items, int|float|string|null $globalDiscount = 0, int|float|string|null $defaultVatRate = null, bool $globalDiscountIsPercent = false): array
    {
        $lines = [];

        foreach ($items as $key => $item) {
            $quantity = self::read($item, 'quantity', 1);
            $unitPrice = self::read($item, 'unit_price', 0);
            $discount = self::read($item, 'discount_percent', 0);
            $rate = self::read($item, 'vat_rate');
            $rate = ($rate === null || $rate === '') ? $defaultVatRate : $rate;

            $lines[$key] = self::lineMinor($quantity, $unitPrice, $discount) + [
                'rate' => self::toScaled($rate, 2),
            ];
        }

        $subtotal = array_sum(array_column($lines, 'net'));

        $global = $globalDiscountIsPercent
            ? self::percentMinor($subtotal, $globalDiscount)
            : self::toMinor($globalDiscount);
        $global = max(0, min($global, max(0, $subtotal)));

        $shares = self::allocate($global, array_map(fn (array $line): int => $line['net'], $lines));

        $out = [];
        $breakdown = [];
        $vatTotal = 0;
        $grossTotal = 0;
        $lineDiscountTotal = 0;

        foreach ($lines as $key => $line) {
            $share = $shares[$key] ?? 0;
            $taxable = $line['net'] - $share;
            $vat = self::divRound($taxable * $line['rate'], 10000);
            $rateKey = self::fromScaled($line['rate'], 2);

            $vatTotal += $vat;
            $grossTotal += $line['gross'];
            $lineDiscountTotal += $line['discount'];

            $breakdown[$rateKey] ??= ['taxable' => 0, 'vat' => 0];
            $breakdown[$rateKey]['taxable'] += $taxable;
            $breakdown[$rateKey]['vat'] += $vat;

            $out[$key] = [
                'gross' => self::fromMinor($line['gross']),
                'discount' => self::fromMinor($line['discount']),
                'line_total' => self::fromMinor($line['net']),
                'global_discount' => self::fromMinor($share),
                'taxable' => self::fromMinor($taxable),
                'vat_rate' => $rateKey,
                'vat' => self::fromMinor($vat),
                'total' => self::fromMinor($taxable + $vat),
            ];
        }

        ksort($breakdown, SORT_NUMERIC);

        $vatBreakdown = [];

        foreach ($breakdown as $rate => $row) {
            $vatBreakdown[(string) $rate] = [
                'rate' => (string) $rate,
                'taxable' => self::fromMinor($row['taxable']),
                'vat' => self::fromMinor($row['vat']),
            ];
        }

        return [
            'lines' => $out,
            'gross_total' => self::fromMinor($grossTotal),
            'line_discount_total' => self::fromMinor($lineDiscountTotal),
            'subtotal' => self::fromMinor($subtotal),
            'discount_total' => self::fromMinor($global),
            'taxable_total' => self::fromMinor($subtotal - $global),
            'vat_total' => self::fromMinor($vatTotal),
            'total' => self::fromMinor($subtotal - $global + $vatTotal),
            'vat_breakdown' => $vatBreakdown,
        ];
    }

    /**
     * Romanian display format: "1.234,50 RON" (currency omitted when null/empty).
     */
    public static function format(int|float|string|null $amount, ?string $currency = 'RON'): string
    {
        $formatted = number_format((float) self::normalize($amount), self::SCALE, ',', '.');

        return $currency ? $formatted.' '.$currency : $formatted;
    }

    // ---------------------------------------------------------------------
    // Internals (integer minor units)
    // ---------------------------------------------------------------------

    /**
     * @return array{gross: int, discount: int, net: int}
     */
    protected static function lineMinor(int|float|string|null $quantity, int|float|string|null $unitPrice, int|float|string|null $discountPercent): array
    {
        // quantity has 2 decimals in the schema; 4 are accepted here for safety
        $gross = self::divRound(self::toScaled($quantity, 4) * self::toMinor($unitPrice), 10000);
        $discount = self::percentMinor($gross, $discountPercent);

        return ['gross' => $gross, 'discount' => $discount, 'net' => $gross - $discount];
    }

    protected static function percentMinor(int $minor, int|float|string|null $percent): int
    {
        return self::divRound($minor * self::toScaled($percent, 2), 10000);
    }

    /**
     * Split $amount over $weights proportionally (largest remainder), so that the parts sum exactly to $amount.
     *
     * @param  array<int|string, int>  $weights
     * @return array<int|string, int>
     */
    protected static function allocate(int $amount, array $weights): array
    {
        $shares = array_map(fn (): int => 0, $weights);
        $totalWeight = array_sum(array_map(fn (int $w): int => max(0, $w), $weights));

        if ($amount <= 0 || $totalWeight <= 0) {
            return $shares;
        }

        $remainders = [];
        $allocated = 0;

        foreach ($weights as $key => $weight) {
            $weight = max(0, $weight);
            $shares[$key] = intdiv($amount * $weight, $totalWeight);
            $remainders[$key] = ($amount * $weight) % $totalWeight;
            $allocated += $shares[$key];
        }

        // hand out the remaining minor units to the largest remainders (stable for ties)
        $order = array_keys($remainders);
        usort($order, fn ($a, $b): int => $remainders[$b] <=> $remainders[$a]);

        foreach ($order as $key) {
            if ($allocated >= $amount) {
                break;
            }

            if ($shares[$key] < max(0, $weights[$key])) {
                $shares[$key]++;
                $allocated++;
            }
        }

        return $shares;
    }

    protected static function toMinor(int|float|string|null $amount): int
    {
        return self::toScaled($amount, self::SCALE);
    }

    /**
     * Parse a number into an integer scaled by 10^$scale, rounding half up (away from zero).
     * Strings are parsed digit by digit, so "0.145" → 15 (scale 2) without float artefacts.
     */
    protected static function toScaled(int|float|string|null $value, int $scale): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value * (10 ** $scale);
        }

        if (is_float($value)) {
            // shortest round-trip representation, never scientific notation for the ranges we handle
            $value = rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.');
        }

        $value = trim(str_replace(',', '.', (string) $value));

        if (! preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $value, $m) || ($m[2] === '' && ($m[3] ?? '') === '')) {
            throw new \InvalidArgumentException("Invalid numeric value [{$value}].");
        }

        $negative = $m[1] === '-';
        $int = $m[2] === '' ? '0' : $m[2];
        $frac = $m[3] ?? '';

        $kept = substr(str_pad($frac, $scale, '0'), 0, $scale);
        $scaled = (int) ($int.$kept);

        if (strlen($frac) > $scale && (int) $frac[$scale] >= 5) {
            $scaled++;
        }

        return $negative ? -$scaled : $scaled;
    }

    protected static function fromMinor(int $minor): string
    {
        return self::fromScaled($minor, self::SCALE);
    }

    protected static function fromScaled(int $scaled, int $scale): string
    {
        $negative = $scaled < 0;
        $digits = str_pad((string) abs($scaled), $scale + 1, '0', STR_PAD_LEFT);

        return ($negative ? '-' : '').substr($digits, 0, -$scale).'.'.substr($digits, -$scale);
    }

    /**
     * Integer division rounding half away from zero.
     */
    protected static function divRound(int $numerator, int $denominator): int
    {
        $negative = ($numerator < 0) !== ($denominator < 0);
        $numerator = abs($numerator);
        $denominator = abs($denominator);

        $result = intdiv(2 * $numerator + $denominator, 2 * $denominator);

        return $negative ? -$result : $result;
    }

    protected static function read(array|object $item, string $key, mixed $default = null): mixed
    {
        $value = is_array($item) ? ($item[$key] ?? null) : ($item->{$key} ?? null);

        return $value ?? $default;
    }
}
