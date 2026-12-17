<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Human-friendly, gap-tolerant, unique reference numbers backed by the `sequences` table.
 *
 *   ReferenceNumber::next('lead')        → PG-L-2027-000001
 *   ReferenceNumber::next('request')     → PG-C-2027-000001   (form submission / cerere; alias: 'submission')
 *   ReferenceNumber::next('quote')       → PG-O-2027-000001   (ofertă)
 *   ReferenceNumber::next('work_order')  → PG-W-2027-000001
 *   ReferenceNumber::next('claim')       → PG-D-2027-000001   (daună)
 *   ReferenceNumber::next('gdpr')        → PG-G-2027-000001
 *
 * One counter per type and calendar year (application timezone). The counter row is incremented and read
 * under an exclusive row lock inside a transaction (MySQL/MariaDB; SQLite serialises writers), so concurrent
 * requests can never receive the same number. Numbers are unique but not gap-free (a rolled-back caller
 * transaction burns its number).
 */
class ReferenceNumber
{
    /** @var array<string, string> */
    protected const ALIASES = [
        'submission' => 'request',
        'form_submission' => 'request',
        'workorder' => 'work_order',
        'gdpr_request' => 'gdpr',
    ];

    public static function next(string $type): string
    {
        $type = self::canonical($type);
        $year = (int) now()->format('Y');

        $counter = fn () => DB::table('sequences')->where('type', $type)->where('year', $year);

        // First use of a type in a year: create the counter row (outside the locking transaction, so the
        // common path below is a single exclusive row lock and cannot dead-lock).
        if (! $counter()->exists()) {
            DB::table('sequences')->insertOrIgnore([
                'type' => $type,
                'year' => $year,
                'last_value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $value = DB::transaction(function () use ($counter): int {
            // The UPDATE takes the exclusive row lock; the value read afterwards is ours until commit.
            $counter()->increment('last_value', 1, ['updated_at' => now()]);

            return (int) $counter()->lockForUpdate()->value('last_value');
        }, 5);

        return self::format($type, $year, $value);
    }

    public static function format(string $type, int $year, int $value): string
    {
        return sprintf(
            '%s-%s-%04d-%s',
            config('platform.reference.prefix', 'PG'),
            self::letter($type),
            $year,
            str_pad((string) $value, (int) config('platform.reference.pad', 6), '0', STR_PAD_LEFT),
        );
    }

    /**
     * The last issued value for a type in a year (0 when none) – for diagnostics only.
     */
    public static function current(string $type, ?int $year = null): int
    {
        return (int) DB::table('sequences')
            ->where('type', self::canonical($type))
            ->where('year', $year ?? (int) now()->format('Y'))
            ->value('last_value');
    }

    /**
     * @return array<string, string> type => letter
     */
    public static function types(): array
    {
        return (array) config('platform.reference.types', []);
    }

    protected static function canonical(string $type): string
    {
        $type = self::ALIASES[$type] ?? $type;

        if (! array_key_exists($type, self::types())) {
            throw new InvalidArgumentException("Unknown reference number type [{$type}].");
        }

        return $type;
    }

    protected static function letter(string $type): string
    {
        return self::types()[self::canonical($type)];
    }
}
