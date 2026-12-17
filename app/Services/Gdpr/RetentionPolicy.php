<?php

namespace App\Services\Gdpr;

use App\Enums\FormSubmissionStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Data retention rules (Sistem → Setări → GDPR). Each rule deletes rows older than N months;
 * a blank / 0 value disables the rule (keep forever).
 *
 * Settings: gdpr.retention_<rule>_months. The scheduled run only acts when gdpr.retention_enabled is true.
 */
class RetentionPolicy
{
    /** rule => default months (used until the administrator saves other values). */
    public const DEFAULTS = [
        'spam_submissions' => 1,
        'unconverted_submissions' => 12,
        'ai_conversations' => 6,
        'portal_tokens' => 1,
        'analytics_events' => 14,
        'audit_logs' => 24,
    ];

    public function __construct(protected PersonalDataExporter $exporter) {}

    public static function settingKey(string $rule): string
    {
        return 'gdpr.retention_'.$rule.'_months';
    }

    public function isEnabled(): bool
    {
        return (bool) settings('gdpr.retention_enabled', false);
    }

    /**
     * Months configured for a rule (0 = disabled).
     */
    public function months(string $rule): int
    {
        $key = self::settingKey($rule);

        // An explicitly saved blank / 0 means "keep forever"; the default only applies when never configured.
        if (settings()->exists($key)) {
            return max(0, (int) settings($key, 0));
        }

        return self::DEFAULTS[$rule] ?? 0;
    }

    /**
     * Run (or simulate) every rule. Returns rule => number of rows (that would be) deleted.
     *
     * @return array<string, int>
     */
    public function apply(bool $dryRun = false): array
    {
        $counts = [];

        foreach (array_keys(self::DEFAULTS) as $rule) {
            $months = $this->months($rule);

            if ($months <= 0) {
                $counts[$rule] = 0;

                continue;
            }

            $query = $this->query($rule, now()->subMonths($months));
            $counts[$rule] = $dryRun ? $query->count() : $this->delete($rule, $query);
        }

        $counts['gdpr_exports'] = $this->exporter->purgeExpired($dryRun);

        return $counts;
    }

    protected function query(string $rule, \DateTimeInterface $before): Builder
    {
        return match ($rule) {
            'spam_submissions' => DB::table('form_submissions')
                ->where('status', FormSubmissionStatus::Spam->value)
                ->where('created_at', '<', $before),

            // Never became a lead / customer: no business relationship to justify keeping the data.
            'unconverted_submissions' => DB::table('form_submissions')
                ->where('status', '!=', FormSubmissionStatus::Spam->value)
                ->whereNull('lead_id')
                ->whereNull('customer_id')
                ->where('created_at', '<', $before),

            'ai_conversations' => DB::table('ai_conversations')
                ->where('updated_at', '<', $before),

            // Tokens that can no longer be used (expired or revoked) for longer than the period.
            'portal_tokens' => DB::table('portal_tokens')
                ->where(function (Builder $q) use ($before): void {
                    $q->where(fn (Builder $q) => $q->whereNotNull('expires_at')->where('expires_at', '<', $before))
                        ->orWhere(fn (Builder $q) => $q->whereNotNull('revoked_at')->where('revoked_at', '<', $before));
                }),

            'analytics_events' => DB::table('analytics_events')->where('created_at', '<', $before),

            'audit_logs' => DB::table('audit_logs')->where('created_at', '<', $before),
        };
    }

    protected function delete(string $rule, Builder $query): int
    {
        if ($rule === 'ai_conversations') {
            $deleted = 0;

            // Children first (works even where foreign-key cascades are not enforced).
            $query->orderBy('id')->select('id')->chunkById(500, function ($rows) use (&$deleted): void {
                $ids = collect($rows)->pluck('id')->all();
                DB::table('ai_messages')->whereIn('conversation_id', $ids)->delete();
                $deleted += DB::table('ai_conversations')->whereIn('id', $ids)->delete();
            });

            return $deleted;
        }

        return $query->delete();
    }
}
