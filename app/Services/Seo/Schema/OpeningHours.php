<?php

namespace App\Services\Seo\Schema;

/**
 * Turns the `company.schedule` setting into schema.org OpeningHoursSpecification rows.
 *
 * Accepted shapes (anything else yields no rows – opening hours are never guessed):
 *   [{"days": ["monday", "tuesday"], "opens": "08:00", "closes": "17:00"}, …]      (also "day": "luni", "open"/"close")
 *   {"monday": {"open": "08:00", "close": "17:00"}, "saturday": {"closed": true}}
 *   {"mon": "08:00-17:00", "sat": "closed"}
 */
final class OpeningHours
{
    private const DAYS = [
        'monday' => 'Monday', 'mon' => 'Monday', 'luni' => 'Monday', '1' => 'Monday',
        'tuesday' => 'Tuesday', 'tue' => 'Tuesday', 'marti' => 'Tuesday', 'marți' => 'Tuesday', '2' => 'Tuesday',
        'wednesday' => 'Wednesday', 'wed' => 'Wednesday', 'miercuri' => 'Wednesday', '3' => 'Wednesday',
        'thursday' => 'Thursday', 'thu' => 'Thursday', 'joi' => 'Thursday', '4' => 'Thursday',
        'friday' => 'Friday', 'fri' => 'Friday', 'vineri' => 'Friday', '5' => 'Friday',
        'saturday' => 'Saturday', 'sat' => 'Saturday', 'sambata' => 'Saturday', 'sâmbătă' => 'Saturday', '6' => 'Saturday',
        'sunday' => 'Sunday', 'sun' => 'Sunday', 'duminica' => 'Sunday', 'duminică' => 'Sunday', '7' => 'Sunday', '0' => 'Sunday',
    ];

    /**
     * @return array<int, JsonLdNode>
     */
    public static function specifications(mixed $schedule): array
    {
        if (! is_array($schedule) || $schedule === []) {
            return [];
        }

        /** @var array<string, array<int, string>> $byHours "08:00|17:00" => [days] */
        $byHours = [];

        $add = function (mixed $day, mixed $opens, mixed $closes) use (&$byHours): void {
            $day = self::DAYS[mb_strtolower(trim((string) $day))] ?? null;
            $opens = self::time($opens);
            $closes = self::time($closes);

            if ($day !== null && $opens !== null && $closes !== null && $opens !== $closes) {
                $byHours[$opens.'|'.$closes][] = $day;
            }
        };

        foreach ($schedule as $key => $entry) {
            // Site shapes: {"Luni–Vineri": "08:00–17:00"} and [{"days": "Luni–Vineri", "hours": "08:00–17:00"}].
            if (is_array($entry) && isset($entry['hours']) && is_string($entry['hours'])) {
                $key = $entry['days'] ?? $entry['day'] ?? $key;
                $entry = $entry['hours'];
            }

            if (is_string($entry)) {
                if (preg_match('/^\s*(\d{1,2}[:.]\d{2})\s*[-–—]\s*(\d{1,2}[:.]\d{2})\s*$/u', $entry, $m)) {
                    foreach (self::expandDays($key) as $day) {
                        $add($day, $m[1], $m[2]);
                    }
                }

                continue;
            }

            if (! is_array($entry) || ! empty($entry['closed'])) {
                continue;
            }

            $opens = $entry['opens'] ?? $entry['open'] ?? $entry['from'] ?? null;
            $closes = $entry['closes'] ?? $entry['close'] ?? $entry['to'] ?? null;
            $days = $entry['days'] ?? $entry['day'] ?? (is_string($key) ? $key : null);

            foreach ((array) $days as $day) {
                $add($day, $opens, $closes);
            }
        }

        $rows = [];

        foreach ($byHours as $hours => $days) {
            [$opens, $closes] = explode('|', $hours);
            $days = array_values(array_unique($days));

            $rows[] = JsonLdNode::make('OpeningHoursSpecification')
                ->set('dayOfWeek', array_map(fn (string $day): string => 'https://schema.org/'.$day, $days))
                ->set('opens', $opens)
                ->set('closes', $closes);
        }

        return $rows;
    }

    /**
     * "Luni–Vineri" → [luni … vineri]; "Sâmbătă" → [sâmbătă]; "Luni, Miercuri" → both; arrays pass through.
     *
     * @return array<int, string>
     */
    private static function expandDays(mixed $days): array
    {
        if (is_array($days)) {
            return array_map('strval', $days);
        }

        $order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $out = [];

        foreach (preg_split('/\s*[,;]\s*|\s+și\s+|\s+si\s+/u', trim((string) $days)) ?: [] as $part) {
            $range = preg_split('/\s*[-–—]\s*/u', $part) ?: [];
            $from = self::DAYS[mb_strtolower(trim((string) ($range[0] ?? '')))] ?? null;
            $to = self::DAYS[mb_strtolower(trim((string) ($range[1] ?? '')))] ?? null;

            if ($from !== null && $to !== null && count($range) === 2) {
                $i = array_search($from, $order, true);
                $j = array_search($to, $order, true);

                if ($i <= $j) {
                    array_push($out, ...array_slice($order, $i, $j - $i + 1));
                }
            } elseif ($from !== null && count($range) === 1) {
                $out[] = $from;
            }
        }

        return array_map(fn (string $day): string => strtolower($day), $out);
    }

    private static function time(mixed $value): ?string
    {
        if (! is_scalar($value) || ! preg_match('/^\s*(\d{1,2})[:.](\d{2})/', (string) $value, $m)) {
            return null;
        }

        $hour = (int) $m[1];
        $minute = (int) $m[2];

        return $hour > 24 || $minute > 59 ? null : sprintf('%02d:%02d', $hour, $minute);
    }
}
