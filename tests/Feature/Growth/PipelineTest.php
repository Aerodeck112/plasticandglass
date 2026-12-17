<?php

namespace Tests\Feature\Growth;

use App\Enums\ProspectSourceType;
use App\Enums\ProspectStatus;
use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Jobs\Growth\RunProspectingChunk;
use App\Mail\Growth\ProspectingRunSummaryMail;
use App\Models\Customer;
use App\Models\Prospect;
use App\Models\ProspectingRun;
use App\Models\ProspectSource;
use App\Models\Service;
use App\Services\Prospecting\CadenceChecker;
use App\Services\Prospecting\ProspectingPipeline;
use App\Services\Prospecting\Support\AiGateway;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

class PipelineTest extends GrowthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Service::factory()->create(['title' => 'Parbrize', 'is_published' => true]);
    }

    protected function websiteSource(array $urls): ProspectSource
    {
        return ProspectSource::factory()->create(['key' => 'site-uri', 'name' => 'Site-uri', 'type' => ProspectSourceType::Website, 'is_enabled' => true, 'config' => ['urls' => $urls]]);
    }

    protected function fakeSites(int $count): array
    {
        $urls = [];
        $fakes = [];

        for ($i = 1; $i <= $count; $i++) {
            $urls[] = "https://firma{$i}.example.com/";
            $fakes["https://firma{$i}.example.com/robots.txt"] = Http::response('', 404);
            $fakes["https://firma{$i}.example.com/"] = Http::response(
                "<html><head><title>Firma {$i} Transport SRL</title></head><body>Transport marfă cu flotă proprie. office@firma{$i}.example.com Târgu Mureș</body></html>",
                200, ['Content-Type' => 'text/html'],
            );
        }

        Http::fake($fakes);

        return $urls;
    }

    protected function runToEnd(ProspectingRun $run): ProspectingRun
    {
        $pipeline = app(ProspectingPipeline::class);

        for ($i = 0; $i < 50 && ! $pipeline->advance($run); $i++) {
        }

        return $run->refresh();
    }

    public function test_full_run_discovers_enriches_dedupes_scores_drafts_reports_and_notifies_without_sending_to_prospects(): void
    {
        $admin = $this->userWithRole('admin');
        Customer::factory()->create(['type' => 'company', 'company_name' => 'Client existent SRL', 'email' => 'office@firma3.example.com']);
        $this->websiteSource($this->fakeSites(3));
        ProspectSource::factory()->create(['key' => 'dezactivata', 'type' => ProspectSourceType::Website, 'is_enabled' => false, 'config' => ['urls' => ['https://nu.example.com']]]);

        $run = $this->runToEnd(app(ProspectingPipeline::class)->start(RunTrigger::Manual));

        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertNotNull($run->finished_at);
        $this->assertSame(1, $run->stats['sources']);
        $this->assertSame(3, $run->stats['candidates']);
        $this->assertSame(2, $run->stats['created']);
        $this->assertSame(1, $run->stats['duplicates_customer']); // domain of an existing customer's e-mail
        $this->assertSame(2, $run->stats['enriched']);
        $this->assertSame(2, $run->stats['scored']);
        $this->assertSame(2, $run->stats['proposals_template']);
        $this->assertSame(0, $run->stats['ai_calls']);
        $this->assertSame(4, $run->stats['http_requests']);
        $this->assertSame('done', $run->stats['state']['phase']);
        $this->assertCount(2, $run->stats['report']['top']);
        $this->assertStringContainsString('Niciun mesaj nu a fost trimis', $run->log);

        $prospect = Prospect::query()->where('domain', 'firma1.example.com')->firstOrFail();
        $this->assertSame('Firma 1 Transport SRL', $prospect->company_name);
        $this->assertSame(ProspectStatus::New, $prospect->status); // never auto-approved
        $this->assertGreaterThan(50, $prospect->score);
        $this->assertNotEmpty($prospect->proposal_draft);
        $this->assertSame('Parbrize', $prospect->relevant_services[0]['title']);
        $this->assertNotNull($prospect->data_verified_at);
        $this->assertNotNull(ProspectSource::query()->where('key', 'site-uri')->value('last_run_at'));

        // Only the internal summary goes out, to staff – nothing to any prospect address.
        Mail::assertSent(ProspectingRunSummaryMail::class, fn ($mail) => $mail->hasTo($admin->email));
        Mail::assertNotSent(ProspectingRunSummaryMail::class, fn ($mail) => $mail->hasTo('office@firma1.example.com'));
        Mail::assertSentCount(1);
        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_limits_new_prospects_http_requests_and_ai_budget(): void
    {
        settings()->set('b2b.max_new_prospects_per_run', 2);
        $this->websiteSource($this->fakeSites(5));

        $run = $this->runToEnd(app(ProspectingPipeline::class)->start(RunTrigger::Manual));

        $this->assertSame(2, Prospect::query()->count());
        $this->assertContains('max_new_prospects', $run->stats['limits_hit']);

        // HTTP budget: 3 requests → first site (robots + page) is enriched, the second runs out of budget.
        Prospect::query()->delete();
        ProspectSource::query()->delete();
        \Illuminate\Support\Facades\Cache::flush(); // forget cached robots.txt + daily counter
        $this->app->forgetScopedInstances(); // new fetcher, as in a new process
        settings()->set('b2b.max_new_prospects_per_run', 10);
        settings()->set('b2b.max_http_requests_per_run', 3);
        $this->websiteSource($this->fakeSites(4));

        $run = $this->runToEnd(app(ProspectingPipeline::class)->start(RunTrigger::Manual));

        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertSame(3, $run->stats['http_requests']);
        $this->assertSame(1, $run->stats['enriched']);
        $this->assertContains('http_requests', $run->stats['limits_hit']);
        $this->assertSame(4, $run->stats['scored']); // still scored with what is known
    }

    public function test_ai_calls_and_cost_ceiling_are_enforced(): void
    {
        $fake = new class extends AiGateway
        {
            public int $calls = 0;

            public function isConfigured(): bool
            {
                return true;
            }

            public function generate(string $feature, string $system, string $user, array $options = []): array
            {
                $this->calls++;

                return ['ok' => true, 'text' => "SUBIECT: Propunere\nMESAJ:\nBună ziua, vă propunem o colaborare pentru întreținerea autovehiculelor.", 'error' => null, 'cost' => 0.40];
            }
        };
        $this->app->instance(AiGateway::class, $fake);

        settings()->set('b2b.max_ai_calls_per_run', 5);
        settings()->set('b2b.max_ai_cost_per_run', 1.0);
        settings()->set('b2b.ai_cost_per_call_estimate', 0.30);
        settings()->set('b2b.proposals_top_n', 4);
        $this->websiteSource($this->fakeSites(4));

        $run = $this->runToEnd(app(ProspectingPipeline::class)->start(RunTrigger::Manual));

        // 0.40 + 0.40 = 0.80; a third call (+0.30 estimate) would exceed the 1.00 ceiling → template for the rest.
        $this->assertSame(2, $fake->calls);
        $this->assertSame(2, $run->stats['ai_calls']);
        $this->assertSame(2, $run->stats['proposals_ai']);
        $this->assertSame(2, $run->stats['proposals_template']);
        $this->assertEqualsWithDelta(0.80, (float) $run->cost_estimate, 0.0001);
        $this->assertContains('ai_budget', $run->stats['limits_hit']);

        settings()->set('b2b.max_ai_calls_per_run', 0);
        Prospect::query()->update(['proposal_draft' => null, 'score_breakdown' => null]);
        $fake->calls = 0;
        $this->runToEnd(app(ProspectingPipeline::class)->start(RunTrigger::Manual));
        $this->assertSame(0, $fake->calls);
    }

    public function test_run_is_resumable_in_chunks_and_safe_to_be_killed(): void
    {
        $this->websiteSource($this->fakeSites(3));
        settings()->set('b2b.max_runtime_seconds', 10);

        // Clock that jumps 6 s on every reading → each chunk gets through very little work.
        $now = 0.0;
        $pipeline = app(ProspectingPipeline::class)->useClock(function () use (&$now) {
            return $now += 6.0;
        });

        $run = $pipeline->start(RunTrigger::Cron);
        $this->assertFalse($pipeline->advance($run));
        $run->refresh();
        $this->assertSame(RunStatus::Running, $run->status);
        $this->assertSame(1, $run->stats['chunks']);
        $this->assertStringContainsString('continuă în următorul lot', $run->log);

        // "Kill" = throw away the instance; a brand new pipeline continues from the stored state.
        $this->app->forgetInstance(ProspectingPipeline::class);
        $chunks = 1;
        $fresh = app(ProspectingPipeline::class)->useClock(function () use (&$now) {
            return $now += 6.0;
        });

        while (! $fresh->advance($run) && $chunks < 60) {
            $chunks++;
        }

        $run->refresh();
        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertGreaterThan(3, $run->stats['chunks']);
        $this->assertSame(3, $run->stats['created']);
        $this->assertSame(3, Prospect::query()->count()); // nothing duplicated across chunks
        $this->assertSame(3, $run->stats['scored']);
    }

    public function test_only_one_run_at_a_time_and_backlog_of_manual_prospects_is_processed(): void
    {
        Http::fake();
        $manual = Prospect::factory()->create(['company_name' => 'Manual SRL', 'industry_category' => 'transport', 'locality' => 'Târgu Mureș']);

        $pipeline = app(ProspectingPipeline::class);
        $run = $pipeline->start(RunTrigger::Manual);
        $this->assertNull($pipeline->start(RunTrigger::Manual));

        $this->runToEnd($run);

        $this->assertNotNull($manual->fresh()->score_breakdown);
        $this->assertGreaterThan(0, $manual->fresh()->score);
        $this->assertNotNull($pipeline->start(RunTrigger::Manual)); // previous one finished
    }

    public function test_48h_cadence_uses_the_last_successful_run_not_the_calendar(): void
    {
        $cadence = app(CadenceChecker::class);

        $this->assertFalse($cadence->isDue()); // disabled by default
        settings()->set('b2b.prospecting_enabled', true);
        $this->assertTrue($cadence->isDue()); // never ran

        $finished = Carbon::parse('2027-01-30 03:10:00');
        ProspectingRun::factory()->create(['status' => RunStatus::Completed, 'started_at' => $finished->copy()->subMinutes(5), 'finished_at' => $finished]);

        $this->assertFalse($cadence->isDue($finished->copy()->addHours(24)));
        $this->assertFalse($cadence->isDue($finished->copy()->addHours(46)->addMinutes(59)));
        $this->assertTrue($cadence->isDue($finished->copy()->addHours(47)));
        // month end: Jan 30 → Feb 1 03:00 is 47h50m later (a `*/2` day-of-month cron would fire on Jan 31 AND Feb 1)
        $this->assertFalse($cadence->isDue(Carbon::parse('2027-01-31 03:00:00')));
        $this->assertTrue($cadence->isDue(Carbon::parse('2027-02-01 03:00:00')));

        // a failed run does not reset the clock; a running one blocks
        ProspectingRun::factory()->create(['status' => RunStatus::Failed, 'finished_at' => Carbon::parse('2027-02-01 02:00:00')]);
        $this->assertTrue($cadence->isDue(Carbon::parse('2027-02-01 03:00:00')));
        ProspectingRun::factory()->create(['status' => RunStatus::Running, 'started_at' => Carbon::parse('2027-02-01 02:59:00')]);
        $this->assertFalse($cadence->isDue(Carbon::parse('2027-02-01 03:00:00')));
    }

    public function test_command_respects_the_switch_dispatches_chunks_and_resumes_stale_runs(): void
    {
        Queue::fake();

        $this->artisan('b2b:prospect-run --if-due')->assertSuccessful();
        $this->assertSame(0, ProspectingRun::query()->count());
        Queue::assertNothingPushed();

        settings()->set('b2b.prospecting_enabled', true);
        $this->artisan('b2b:prospect-run --if-due')->assertSuccessful();
        $run = ProspectingRun::query()->sole();
        $this->assertSame(RunTrigger::Cron, $run->trigger);
        Queue::assertPushed(RunProspectingChunk::class, 1);

        // still fresh → no second job
        $this->artisan('b2b:prospect-run --if-due')->assertSuccessful();
        Queue::assertPushed(RunProspectingChunk::class, 1);

        // stale (worker killed) → resumed
        ProspectingRun::query()->whereKey($run->id)->update(['updated_at' => now()->subMinutes(20)]);
        $this->artisan('b2b:prospect-run --if-due')->assertSuccessful();
        Queue::assertPushed(RunProspectingChunk::class, 2);
        $this->assertSame(1, ProspectingRun::query()->count());

        // hopelessly old → closed as failed and a new one may start
        ProspectingRun::query()->whereKey($run->id)->update(['started_at' => now()->subHours(7), 'updated_at' => now()->subHours(7)]);
        $this->artisan('b2b:prospect-run --if-due')->assertSuccessful();
        $this->assertSame(RunStatus::Failed, $run->fresh()->status);
        $this->assertSame(2, ProspectingRun::query()->count());
    }

    public function test_chunk_job_runs_the_pipeline_and_sync_command_completes(): void
    {
        $this->websiteSource($this->fakeSites(1));

        $this->artisan('b2b:prospect-run --sync')->assertSuccessful();

        $run = ProspectingRun::query()->sole();
        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertSame(RunTrigger::Manual, $run->trigger);

        Prospect::query()->delete();
        $second = app(ProspectingPipeline::class)->start(RunTrigger::Manual);
        RunProspectingChunk::dispatchSync($second->id);
        $this->assertSame(RunStatus::Completed, $second->fresh()->status);
    }

    public function test_schedule_registers_the_hourly_night_check_not_a_day_of_month_cron(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
        $event = $events->first(fn ($e) => str_contains((string) $e->command, 'b2b:prospect-run'));

        $this->assertNotNull($event);
        $this->assertStringContainsString('--if-due', $event->command);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertNotNull($events->first(fn ($e) => str_contains((string) $e->command, 'email:campaigns-dispatch')));
    }
}
