<?php

namespace Tests\Feature\Gdpr;

use App\Enums\CronRunStatus;
use App\Enums\FormSubmissionStatus;
use App\Filament\Pages\System\Settings\GdprSettings;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AnalyticsEvent;
use App\Models\AuditLog;
use App\Models\CronRun;
use App\Models\FormSubmission;
use App\Models\Lead;
use App\Models\PortalToken;
use App\Services\Gdpr\RetentionPolicy;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class RetentionTest extends GdprTestCase
{
    /** @var array<string, int> ids of rows that are old enough to be deleted / must be kept */
    protected array $old = [];

    protected array $kept = [];

    protected function seedData(): void
    {
        $lead = Lead::factory()->create();

        $oldSpam = FormSubmission::factory()->create(['status' => FormSubmissionStatus::Spam, 'lead_id' => null, 'customer_id' => null]);
        $newSpam = FormSubmission::factory()->create(['status' => FormSubmissionStatus::Spam, 'lead_id' => null, 'customer_id' => null]);
        $oldLoose = FormSubmission::factory()->create(['status' => FormSubmissionStatus::New, 'lead_id' => null, 'customer_id' => null]);
        $oldConverted = FormSubmission::factory()->create(['status' => FormSubmissionStatus::Processed, 'lead_id' => $lead->id, 'customer_id' => null]);
        DB::table('form_submissions')->whereIn('id', [$oldSpam->id])->update(['created_at' => now()->subMonths(2)]);
        DB::table('form_submissions')->whereIn('id', [$oldLoose->id, $oldConverted->id])->update(['created_at' => now()->subMonths(13)]);

        $oldChat = AiConversation::factory()->create(['lead_id' => null]);
        AiMessage::factory()->create(['conversation_id' => $oldChat->id]);
        $newChat = AiConversation::factory()->create(['lead_id' => null]);
        AiMessage::factory()->create(['conversation_id' => $newChat->id]);
        DB::table('ai_conversations')->where('id', $oldChat->id)->update(['updated_at' => now()->subMonths(7)]);

        $oldToken = PortalToken::factory()->create(['expires_at' => now()->subMonths(2), 'revoked_at' => null]);
        $liveToken = PortalToken::factory()->create(['expires_at' => now()->addMonth(), 'revoked_at' => null]);

        $oldEvent = AnalyticsEvent::factory()->create();
        $newEvent = AnalyticsEvent::factory()->create();
        DB::table('analytics_events')->where('id', $oldEvent->id)->update(['created_at' => now()->subMonths(15)]);

        $oldAudit = AuditLog::query()->create(['action' => 'test.old']);
        $newAudit = AuditLog::query()->create(['action' => 'test.new']);
        DB::table('audit_logs')->where('id', $oldAudit->id)->update(['created_at' => now()->subMonths(25)]);

        $this->old = ['form_submissions' => [$oldSpam->id, $oldLoose->id], 'ai_conversations' => [$oldChat->id], 'portal_tokens' => [$oldToken->id],
            'analytics_events' => [$oldEvent->id], 'audit_logs' => [$oldAudit->id]];
        $this->kept = ['form_submissions' => [$newSpam->id, $oldConverted->id], 'ai_conversations' => [$newChat->id], 'portal_tokens' => [$liveToken->id],
            'analytics_events' => [$newEvent->id], 'audit_logs' => [$newAudit->id]];
    }

    protected function assertRows(array $set, bool $exist): void
    {
        foreach ($set as $table => $ids) {
            $this->assertSame($exist ? count($ids) : 0, DB::table($table)->whereIn('id', $ids)->count(), $table);
        }
    }

    public function test_dry_run_reports_counts_and_deletes_nothing(): void
    {
        $this->seedData();

        $this->artisan('gdpr:apply-retention', ['--dry-run' => true])
            ->expectsOutputToContain('Simulare')
            ->assertSuccessful();

        $this->assertRows($this->old, true);
        $this->assertRows($this->kept, true);

        $counts = app(RetentionPolicy::class)->apply(dryRun: true);
        $this->assertSame(1, $counts['spam_submissions']);
        $this->assertSame(1, $counts['unconverted_submissions']);
        $this->assertSame(1, $counts['ai_conversations']);
        $this->assertSame(1, $counts['portal_tokens']);
        $this->assertSame(1, $counts['analytics_events']);
        $this->assertSame(1, $counts['audit_logs']);

        $run = CronRun::query()->where('command', 'gdpr:apply-retention --dry-run')->first();
        $this->assertNotNull($run);
        $this->assertSame(CronRunStatus::Success, $run->status);
        $this->assertNotNull($run->finished_at);
        $this->assertStringContainsString('Simulare', $run->output);
        $this->assertFalse(AuditLog::query()->where('action', 'gdpr.retention_applied')->exists());
    }

    public function test_scheduled_run_does_nothing_until_retention_is_enabled(): void
    {
        $this->seedData();

        $this->artisan('gdpr:apply-retention')->assertSuccessful();

        $this->assertRows($this->old, true);
        $this->assertStringContainsString('dezactivată', CronRun::query()->latest('id')->first()->output);
    }

    public function test_real_run_deletes_only_rows_older_than_the_configured_periods(): void
    {
        $this->seedData();
        app(Settings::class)->set('gdpr.retention_enabled', true);

        $this->artisan('gdpr:apply-retention')->expectsOutputToContain('Șterse')->assertSuccessful();

        $this->assertRows($this->old, false);
        $this->assertRows($this->kept, true);
        $this->assertSame(1, DB::table('ai_messages')->count()); // messages of the deleted conversation are gone too

        $run = CronRun::query()->where('command', 'gdpr:apply-retention')->latest('id')->first();
        $this->assertSame(CronRunStatus::Success, $run->status);

        $log = AuditLog::query()->where('action', 'gdpr.retention_applied')->first();
        $this->assertNotNull($log);
        $this->assertSame(1, $log->meta['counts']['audit_logs']);
    }

    public function test_a_period_of_zero_keeps_the_data_forever_and_custom_periods_apply(): void
    {
        $this->seedData();
        $settings = app(Settings::class);
        $settings->set('gdpr.retention_audit_logs_months', 0);
        $settings->set('gdpr.retention_analytics_events_months', 36);

        $counts = app(RetentionPolicy::class)->apply();

        $this->assertSame(0, $counts['audit_logs']);
        $this->assertSame(0, $counts['analytics_events']);
        $this->assertSame(1, DB::table('audit_logs')->whereIn('id', $this->old['audit_logs'])->count());
        $this->assertSame(1, DB::table('analytics_events')->whereIn('id', $this->old['analytics_events'])->count());
        $this->assertSame(0, DB::table('ai_conversations')->whereIn('id', $this->old['ai_conversations'])->count());
    }

    public function test_settings_page_actions_simulate_and_apply(): void
    {
        $this->seedData();
        $this->actingAs($this->admin);

        Livewire::test(GdprSettings::class)->callAction('simulateRetention')->assertNotified(__('system.retention.dry_run_title'));
        $this->assertRows($this->old, true);

        Livewire::test(GdprSettings::class)->callAction('applyRetention')->assertNotified(__('system.retention.applied_title'));
        $this->assertRows($this->old, false);
        $this->assertRows($this->kept, true);
    }

    public function test_retention_commands_are_scheduled(): void
    {
        $commands = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($event) => (string) $event->command)->implode("\n");

        $this->assertStringContainsString('gdpr:apply-retention', $commands);
        $this->assertStringContainsString('gdpr:purge-exports', $commands);
    }
}
