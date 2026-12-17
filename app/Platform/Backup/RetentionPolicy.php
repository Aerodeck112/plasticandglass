<?php

namespace App\Platform\Backup;

/**
 * Grandfather-father-son retention: keep the newest backup of each of the last N days,
 * N ISO weeks and N months. Pure function for easy testing.
 */
final class RetentionPolicy
{
    /**
     * @param  list<array{id: int, at: int}>  $backups  (any order)
     * @return list<int> ids to delete
     */
    public static function toDelete(array $backups, int $daily, int $weekly, int $monthly, int $now, int $graceSeconds = 86400): array
    {
        usort($backups, fn (array $a, array $b): int => [$b['at'], $b['id']] <=> [$a['at'], $a['id']]);

        $keep = [];

        foreach (['Y-m-d' => $daily, 'o-\WW' => $weekly, 'Y-m' => $monthly] as $format => $limit) {
            $buckets = [];

            foreach ($backups as $backup) {
                $bucket = date($format, $backup['at']);

                if (isset($buckets[$bucket])) {
                    continue; // a newer backup already represents this period
                }

                if (count($buckets) >= $limit) {
                    break;
                }

                $buckets[$bucket] = true;
                $keep[$backup['id']] = true;
            }
        }

        $delete = [];

        foreach ($backups as $backup) {
            if (! isset($keep[$backup['id']]) && $backup['at'] < $now - $graceSeconds) {
                $delete[] = $backup['id'];
            }
        }

        return $delete;
    }
}
