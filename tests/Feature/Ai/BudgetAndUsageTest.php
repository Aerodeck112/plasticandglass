<?php

namespace Tests\Feature\Ai;

use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\Ai\AiFeature;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiSettings;
use App\Services\Ai\Usage\BudgetGuard;
use App\Services\Ai\Usage\UsageReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class BudgetAndUsageTest extends AiTestCase
{
    public function test_not_configured_by_default_and_generate_fails_closed_without_network(): void
    {
        Http::fake();
        $manager = app(AiManager::class);

        $this->assertFalse($manager->isConfigured());

        $result = $manager->generate(AiFeature::ADMIN_ASSISTANT, 's', 'u');
        $this->assertFalse($result->ok);
        $this->assertSame('not_configured', $result->errorCode);
        $this->assertSame(__('ai.errors.not_configured'), $result->error);
        Http::assertNothingSent();

        // Key present but master switch off → still not configured.
        $this->configureAi(['ai.enabled' => false]);
        $this->assertFalse($manager->isConfigured());
        $this->assertTrue($manager->hasCredentials());

        settings()->set('ai.enabled', true);
        $this->assertTrue($manager->isConfigured());
    }

    public function test_feature_flags_gate_calls(): void
    {
        $this->configureAi(['ai.blog_drafts_enabled' => false, 'ai.public_assistant_enabled' => false]);
        Http::fake();
        $manager = app(AiManager::class);

        $this->assertSame('feature_disabled', $manager->generate(AiFeature::BLOG_DRAFTS, 's', 'u')->errorCode);
        $this->assertSame('feature_disabled', $manager->generate('blog_article', 's', 'u')->errorCode);
        $this->assertFalse($manager->isAvailable(AiFeature::PUBLIC_ASSISTANT));
        $this->assertTrue($manager->isAvailable(AiFeature::ADMIN_ASSISTANT));
        Http::assertNothingSent();
    }

    public function test_every_call_is_logged_with_tokens_and_cost_but_no_content(): void
    {
        $this->configureAi();
        $this->fakeAnthropic($this->anthropicBody('Răspuns confidențial', 'end_turn', 1000, 500));
        $user = $this->userWith(['ai_assistant.view']);

        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 'PROMPT-SISTEM-UNIC', 'ÎNTREBARE-UNICĂ', ['user_id' => $user->id]);

        // 1000 × 4/1M + 500 × 20/1M = 0.004 + 0.010
        $this->assertSame(0.014, $result->cost);

        $log = AiUsageLog::query()->sole();
        $this->assertSame('admin_assistant', $log->feature);
        $this->assertSame('anthropic', $log->provider);
        $this->assertSame('claude-opus-5-5', $log->model);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame(1000, $log->tokens_in);
        $this->assertSame(500, $log->tokens_out);
        $this->assertSame('0.0140', (string) $log->cost_estimate);
        $this->assertSame('ok', $log->status);

        $dump = (string) json_encode($log->getAttributes(), JSON_UNESCAPED_UNICODE);
        foreach (['PROMPT-SISTEM-UNIC', 'ÎNTREBARE-UNICĂ', 'Răspuns confidențial'] as $content) {
            $this->assertStringNotContainsString($content, $dump);
        }
    }

    public function test_cost_maths_and_cached_tokens(): void
    {
        $this->configureAi(['ai.price_input_per_million' => 2.5, 'ai.price_output_per_million' => 10]);
        $settings = app(AiSettings::class);

        $this->assertSame(12.5, $settings->cost(1_000_000, 1_000_000));
        $this->assertSame(0.0, $settings->cost(0, 0));
        $this->assertSame(0.0001, $settings->cost(10, 5)); // 0.000025 + 0.00005 = 0.000075 → 0.0001

        $body = $this->anthropicBody('x');
        $body['usage'] = ['input_tokens' => 10, 'cache_creation_input_tokens' => 200, 'cache_read_input_tokens' => 3000, 'output_tokens' => 40];
        $this->fakeAnthropic($body);

        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 's', 'u', ['user_id' => null]);
        $this->assertSame(3210, $result->tokensIn);
        $this->assertSame(40, $result->tokensOut);
        $this->assertSame(3210, AiUsageLog::query()->sole()->tokens_in);
    }

    public function test_unpriced_custom_model_costs_zero_and_default_model_has_default_prices(): void
    {
        settings()->setEncrypted('ai.api_key', self::KEY);
        settings()->set('ai.enabled', true);
        settings()->set('ai.provider', 'anthropic');
        $settings = app(AiSettings::class);

        $this->assertSame('claude-opus-5-5', $settings->model());
        $this->assertSame(24.0, $settings->cost(1_000_000, 1_000_000));

        settings()->set('ai.model', 'some-other-model');
        $this->assertSame(0.0, $settings->cost(1_000_000, 1_000_000));
    }

    public function test_global_daily_token_budget_fails_closed(): void
    {
        $this->configureAi(['ai.daily_token_budget' => 1000]);
        Http::fake();
        AiUsageLog::factory()->create(['feature' => 'admin_assistant', 'tokens_in' => 800, 'tokens_out' => 200, 'cost_estimate' => 0.1, 'status' => 'ok']);

        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 's', 'u', ['user_id' => null]);

        $this->assertFalse($result->ok);
        $this->assertSame('budget_exceeded:global', $result->errorCode);
        $this->assertSame(__('ai.errors.budget_exceeded'), $result->error);
        $this->assertMatchesRegularExpression('/[ăâîșț]/u', (string) $result->error);
        Http::assertNothingSent();
        $this->assertSame(1, AiUsageLog::query()->where('status', 'blocked')->count());
    }

    public function test_monthly_cost_budget_counts_the_whole_month_but_daily_only_today(): void
    {
        Carbon::setTestNow('2027-03-20 12:00:00');
        $this->configureAi(['ai.daily_budget' => 1, 'ai.monthly_budget' => 5]);

        AiUsageLog::factory()->create(['cost_estimate' => 4.5, 'tokens_in' => 1, 'tokens_out' => 1, 'created_at' => '2027-03-02 10:00:00']);
        AiUsageLog::factory()->create(['cost_estimate' => 9, 'tokens_in' => 1, 'tokens_out' => 1, 'created_at' => '2027-02-27 10:00:00']);

        $guard = app(BudgetGuard::class);
        $this->assertNull($guard->blockedBy(AiFeature::ADMIN_ASSISTANT));

        AiUsageLog::factory()->create(['cost_estimate' => 0.5, 'tokens_in' => 1, 'tokens_out' => 1, 'created_at' => '2027-03-20 09:00:00']);
        $this->assertSame('global', $guard->blockedBy(AiFeature::ADMIN_ASSISTANT));

        Carbon::setTestNow('2027-04-01 00:05:00');
        $this->assertNull($guard->blockedBy(AiFeature::ADMIN_ASSISTANT));
        Carbon::setTestNow();
    }

    public function test_per_feature_and_per_user_budgets(): void
    {
        $this->configureAi([
            'ai.feature_budgets' => ['public_assistant' => ['daily_tokens' => 100]],
            'ai.user_daily_token_budget' => 500,
        ]);
        Http::fake();

        $heavy = User::factory()->create();
        $light = User::factory()->create();

        AiUsageLog::factory()->create(['feature' => 'public_assistant', 'user_id' => null, 'tokens_in' => 90, 'tokens_out' => 20, 'cost_estimate' => 0]);
        AiUsageLog::factory()->create(['feature' => 'admin_assistant', 'user_id' => $heavy->id, 'tokens_in' => 400, 'tokens_out' => 100, 'cost_estimate' => 0]);

        $guard = app(BudgetGuard::class);

        $this->assertSame('feature', $guard->blockedBy(AiFeature::PUBLIC_ASSISTANT));
        $this->assertSame('user', $guard->blockedBy(AiFeature::ADMIN_ASSISTANT, $heavy->id));
        $this->assertNull($guard->blockedBy(AiFeature::ADMIN_ASSISTANT, $light->id));

        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 's', 'u', ['user_id' => $heavy->id]);
        $this->assertSame('budget_exceeded:user', $result->errorCode);
        Http::assertNothingSent();
    }

    public function test_usage_report_groups_by_day_feature_and_user(): void
    {
        Carbon::setTestNow('2027-03-20 12:00:00');
        $user = User::factory()->create(['name' => 'Operator Test']);

        AiUsageLog::factory()->create(['feature' => 'admin_assistant', 'user_id' => $user->id, 'tokens_in' => 100, 'tokens_out' => 50, 'cost_estimate' => 0.5, 'status' => 'ok', 'created_at' => '2027-03-20 08:00:00']);
        AiUsageLog::factory()->create(['feature' => 'public_assistant', 'user_id' => null, 'tokens_in' => 10, 'tokens_out' => 5, 'cost_estimate' => 0.25, 'status' => 'ok', 'created_at' => '2027-03-19 08:00:00']);
        AiUsageLog::factory()->create(['feature' => 'public_assistant', 'user_id' => null, 'tokens_in' => 0, 'tokens_out' => 0, 'cost_estimate' => 0, 'status' => 'blocked', 'created_at' => '2027-03-19 09:00:00']);
        AiUsageLog::factory()->create(['feature' => 'public_assistant', 'user_id' => null, 'tokens_in' => 0, 'tokens_out' => 0, 'cost_estimate' => 0, 'status' => 'error', 'created_at' => '2027-03-01 09:00:00']);

        $report = app(UsageReport::class);
        $from = Carbon::now()->subDays(6)->startOfDay();
        $to = Carbon::now()->endOfDay();

        $totals = $report->totals($from, $to);
        $this->assertSame(2, $totals['calls']);
        $this->assertSame(110, $totals['tokens_in']);
        $this->assertSame(55, $totals['tokens_out']);
        $this->assertSame(0.75, $totals['cost']);
        $this->assertSame(1, $totals['blocked']);
        $this->assertSame(0, $totals['errors']);

        $this->assertSame(['20.03.2027', '19.03.2027'], $report->byDay($from, $to)->pluck('label')->all());
        $this->assertSame(__('ai.features.admin_assistant'), $report->byFeature($from, $to)->first()['label']);
        $this->assertSame(['Operator Test', 'Vizitatori site / sistem'], $report->byUser($from, $to)->pluck('label')->all());
        Carbon::setTestNow();
    }
}
