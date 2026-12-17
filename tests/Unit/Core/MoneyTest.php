<?php

namespace Tests\Unit\Core;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_normalize_rounds_half_up_to_two_decimals(): void
    {
        $this->assertSame('1.01', Money::normalize('1.005'));
        $this->assertSame('1.00', Money::normalize('1.004'));
        $this->assertSame('0.15', Money::normalize('0.145'));
        $this->assertSame('2.68', Money::normalize('2.675'));
        $this->assertSame('1234.50', Money::normalize(1234.5));
        $this->assertSame('10.00', Money::normalize(10));
        $this->assertSame('0.00', Money::normalize(null));
        $this->assertSame('0.00', Money::normalize(''));
        $this->assertSame('-1.01', Money::normalize('-1.005'));
        $this->assertSame('12.35', Money::normalize('12,345'));
        $this->assertSame('0.30', Money::normalize(0.1 + 0.2));
        $this->assertSame(1.01, Money::round('1.005'));
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::normalize('abc');
    }

    public function test_basic_arithmetic(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('6.00', Money::add(1, '2.5', 2.5));
        $this->assertSame('-0.50', Money::subtract('1.00', '1.50'));
        $this->assertSame('449.97', Money::multiply('149.99', 3));
        $this->assertSame('3.33', Money::multiply('9.99', '0.3333'));
        $this->assertSame('21.00', Money::percentOf('100', '21'));
        $this->assertSame('0.01', Money::percentOf('0.05', '10')); // 0.005 → half up
        $this->assertSame('121.00', Money::withVat('100', 21));
        $this->assertSame('19.00', Money::vat('100.00', '19.00'));
        $this->assertSame('0.00', Money::vat('100.00', null));
    }

    #[DataProvider('lineTotals')]
    public function test_line_total(string|int|float $quantity, string|int|float $price, string|int|float|null $discount, string $expected): void
    {
        $this->assertSame($expected, Money::lineTotal($quantity, $price, $discount));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function lineTotals(): array
    {
        return [
            'simple' => [2, '50.00', 0, '100.00'],
            'fractional quantity' => ['1.5', '33.33', 0, '50.00'],   // 49.995 → 50.00
            'with discount' => [1, '420.00', '10', '378.00'],
            'discount rounding' => [3, '19.99', '15', '50.97'],       // 59.97 − 9.00 (8.9955 → 9.00)
            'null discount' => [1, '10.00', null, '10.00'],
            'full discount' => [4, '25.00', 100, '0.00'],
            'float inputs' => [0.1, 0.7, 0, '0.07'],
        ];
    }

    public function test_totals_with_line_discounts_and_single_vat_rate(): void
    {
        $totals = Money::totals([
            ['quantity' => 3, 'unit_price' => '150.00'],
            ['quantity' => 1, 'unit_price' => '420.00', 'discount_percent' => '10'],
        ], 0, '21');

        $this->assertSame('870.00', $totals['gross_total']);
        $this->assertSame('42.00', $totals['line_discount_total']);
        $this->assertSame('828.00', $totals['subtotal']);
        $this->assertSame('0.00', $totals['discount_total']);
        $this->assertSame('173.88', $totals['vat_total']);
        $this->assertSame('1001.88', $totals['total']);
        $this->assertSame('450.00', $totals['lines'][0]['line_total']);
        $this->assertSame('378.00', $totals['lines'][1]['line_total']);
        $this->assertSame('79.38', $totals['lines'][1]['vat']);
        $this->assertSame(['21.00' => ['rate' => '21.00', 'taxable' => '828.00', 'vat' => '173.88']], $totals['vat_breakdown']);
    }

    public function test_global_discount_is_spread_proportionally_and_vat_is_computed_per_line(): void
    {
        $totals = Money::totals([
            'a' => ['quantity' => 1, 'unit_price' => '100.00', 'vat_rate' => '21'],
            'b' => ['quantity' => 1, 'unit_price' => '200.00', 'vat_rate' => '11'],
            'c' => ['quantity' => 1, 'unit_price' => '33.33', 'vat_rate' => '0'],
        ], '50.00');

        $this->assertSame('333.33', $totals['subtotal']);
        $this->assertSame('50.00', $totals['discount_total']);
        $this->assertSame('283.33', $totals['taxable_total']);

        // The shares always add up exactly to the global discount.
        $shares = array_column($totals['lines'], 'global_discount');
        $this->assertSame('50.00', Money::add(...$shares));
        $this->assertSame('15.00', $totals['lines']['a']['global_discount']);
        $this->assertSame('30.00', $totals['lines']['b']['global_discount']);
        $this->assertSame('5.00', $totals['lines']['c']['global_discount']);

        // VAT per line: 85.00 × 21% = 17.85; 170.00 × 11% = 18.70; 28.33 × 0% = 0
        $this->assertSame('17.85', $totals['lines']['a']['vat']);
        $this->assertSame('18.70', $totals['lines']['b']['vat']);
        $this->assertSame('0.00', $totals['lines']['c']['vat']);
        $this->assertSame('36.55', $totals['vat_total']);
        $this->assertSame('319.88', $totals['total']);
        $this->assertSame(['0.00', '11.00', '21.00'], array_keys($totals['vat_breakdown']));
        $this->assertSame('170.00', $totals['vat_breakdown']['11.00']['taxable']);
    }

    public function test_global_discount_remainder_allocation_is_exact(): void
    {
        $totals = Money::totals([
            ['quantity' => 1, 'unit_price' => '10.00'],
            ['quantity' => 1, 'unit_price' => '10.00'],
            ['quantity' => 1, 'unit_price' => '10.00'],
        ], '10.00', '19');

        $shares = array_column($totals['lines'], 'global_discount');
        sort($shares);

        $this->assertSame(['3.33', '3.33', '3.34'], $shares);
        $this->assertSame('20.00', $totals['taxable_total']);
        // VAT is rounded per line: 6.67 × 19% = 1.2673 → 1.27 (twice), 6.66 × 19% = 1.2654 → 1.27
        $this->assertSame('3.81', $totals['vat_total']);
        $this->assertSame('23.81', $totals['total']);
    }

    public function test_global_discount_as_percent_and_capping(): void
    {
        $items = [['quantity' => 2, 'unit_price' => '100.00']];

        $percent = Money::totals($items, 10, 0, true);
        $this->assertSame('20.00', $percent['discount_total']);
        $this->assertSame('180.00', $percent['total']);

        $capped = Money::totals($items, '500.00', '21');
        $this->assertSame('200.00', $capped['discount_total']);
        $this->assertSame('0.00', $capped['vat_total']);
        $this->assertSame('0.00', $capped['total']);

        $negative = Money::totals($items, '-5', '21');
        $this->assertSame('0.00', $negative['discount_total']);
    }

    public function test_totals_accepts_objects_and_missing_vat_defaults_to_zero(): void
    {
        $item = new \stdClass;
        $item->quantity = '2.00';
        $item->unit_price = '10.00';
        $item->discount_percent = '0.00';
        $item->vat_rate = null;

        $totals = Money::totals([$item]);

        $this->assertSame('20.00', $totals['subtotal']);
        $this->assertSame('0.00', $totals['vat_total']);
        $this->assertSame('20.00', $totals['total']);

        $empty = Money::totals([]);
        $this->assertSame('0.00', $empty['total']);
        $this->assertSame([], $empty['lines']);
    }

    public function test_format_uses_romanian_separators(): void
    {
        $this->assertSame('1.234,50 RON', Money::format('1234.5'));
        $this->assertSame('0,00', Money::format(null, null));
        $this->assertSame('99,99 EUR', Money::format(99.99, 'EUR'));
    }
}
