<?php

namespace Tests\Unit\Platform;

use App\Platform\Backup\RetentionPolicy;
use PHPUnit\Framework\TestCase;

class RetentionPolicyTest extends TestCase
{
    public function test_keeps_daily_weekly_and_monthly_representatives(): void
    {
        $now = strtotime('2027-03-31 12:00:00 UTC');
        $backups = [];

        for ($i = 0; $i < 90; $i++) {
            $backups[] = ['id' => $i + 1, 'at' => $now - $i * 86400];
        }

        $delete = RetentionPolicy::toDelete($backups, 7, 4, 3, $now);
        $kept = array_values(array_diff(array_column($backups, 'id'), $delete));

        // 7 newest days are kept.
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_slice($kept, 0, 7));
        // Never more than daily + weekly + monthly representatives.
        $this->assertLessThanOrEqual(7 + 4 + 3, count($kept));
        $this->assertGreaterThanOrEqual(7 + 2, count($kept));
        // One backup from each of the last three months survives.
        $months = array_unique(array_map(fn (int $id): string => date('Y-m', $backups[$id - 1]['at']), $kept));
        $this->assertContains('2027-03', $months);
        $this->assertContains('2027-02', $months);
        $this->assertContains('2027-01', $months);
    }

    public function test_recent_backups_are_never_deleted_and_zero_limits_keep_only_the_grace_period(): void
    {
        $now = 1_800_000_000;
        $backups = [
            ['id' => 1, 'at' => $now - 100],
            ['id' => 2, 'at' => $now - 3600],
            ['id' => 3, 'at' => $now - 3 * 86400],
        ];

        $this->assertSame([3], RetentionPolicy::toDelete($backups, 0, 0, 0, $now));
        $this->assertSame([], RetentionPolicy::toDelete($backups, 5, 0, 0, $now));
        $this->assertSame([], RetentionPolicy::toDelete([], 5, 1, 1, $now));
    }
}
