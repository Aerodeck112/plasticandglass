<?php

namespace Tests\Feature\Ai;

use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Filament\Pages\Ai\AiSettingsPage;
use App\Filament\Pages\Ai\AiUsageDashboard;
use App\Filament\Resources\Ai\AiConversationResource;
use App\Filament\Resources\Ai\AiConversationResource\Pages\ListAiConversations;
use App\Filament\Resources\Ai\AiConversationResource\Pages\ViewAiConversation;
use App\Filament\Resources\Ai\AiKnowledgeEntryResource;
use App\Filament\Resources\Ai\AiKnowledgeEntryResource\Pages\CreateAiKnowledgeEntry;
use App\Filament\Resources\Ai\AiKnowledgeEntryResource\Pages\EditAiKnowledgeEntry;
use App\Filament\Resources\Ai\AiKnowledgeEntryResource\Pages\ListAiKnowledgeEntries;
use App\Models\AiConversation;
use App\Models\AiKnowledgeEntry;
use App\Models\AiMessage;
use App\Models\AiUsageLog;
use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\Lead;
use App\Models\Service;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiSettings;
use App\Services\Ai\Knowledge\KnowledgeRetriever;
use App\Services\Ai\PublicChat\FormLinks;
use Database\Seeders\AiKnowledgeSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class FilamentScreensTest extends AiTestCase
{
    // ----- knowledge base --------------------------------------------------------------------------------------

    public function test_knowledge_base_screens_and_permissions(): void
    {
        $entry = AiKnowledgeEntry::factory()->create(['title' => 'Intrare existentă', 'is_published' => false, 'needs_review' => true, 'source' => 'seed']);

        $this->actingAs($this->userWith(['leads.view']));
        $this->assertFalse(AiKnowledgeEntryResource::canViewAny());
        $this->get(AiKnowledgeEntryResource::getUrl('index'))->assertForbidden();
        $this->get(AiKnowledgeEntryResource::getUrl('create'))->assertForbidden();
        $this->get(AiKnowledgeEntryResource::getUrl('edit', ['record' => $entry]))->assertForbidden();

        // View only: list renders, no create / edit / import.
        $this->actingAs($this->userWith(['ai_knowledge.view']));
        $this->get(AiKnowledgeEntryResource::getUrl('create'))->assertForbidden();
        $this->get(AiKnowledgeEntryResource::getUrl('edit', ['record' => $entry]))->assertForbidden();
        Livewire::test(ListAiKnowledgeEntries::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$entry])
            ->assertActionHidden('importFromSite')
            ->assertTableActionHidden('publish', $entry);

        $editor = $this->userWith(['ai_knowledge.view', 'ai_knowledge.create', 'ai_knowledge.update', 'ai_knowledge.delete']);
        $this->actingAs($editor);
        $this->assertSame('Asistent AI', AiKnowledgeEntryResource::getNavigationGroup());
        $this->get(AiKnowledgeEntryResource::getUrl('index'))->assertOk()->assertSee('Bază de cunoștințe');

        Livewire::test(CreateAiKnowledgeEntry::class)
            ->assertOk()
            ->fillForm(['title' => '', 'content' => ''])
            ->call('create')
            ->assertHasFormErrors(['title' => 'required', 'content' => 'required'])
            ->fillForm([
                'title' => 'Geamuri laterale',
                'category' => 'Geamuri',
                'content' => 'Înlocuim geamuri laterale pentru autoturisme.',
                'keywords' => 'geam, lateral',
                'is_published' => true,
                'sort_order' => 3,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = AiKnowledgeEntry::query()->where('title', 'Geamuri laterale')->sole();
        $this->assertTrue($created->is_published);
        $this->assertSame('manual', $created->source);
        $this->assertSame('Geamuri', $created->category);
        $this->assertSame($editor->id, $created->updated_by);

        Livewire::test(EditAiKnowledgeEntry::class, ['record' => $entry->getRouteKey()])
            ->assertOk()
            ->assertFormSet(['title' => 'Intrare existentă'])
            ->fillForm(['title' => 'Intrare verificată', 'needs_review' => false, 'is_published' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $entry->refresh();
        $this->assertSame('Intrare verificată', $entry->title);
        $this->assertFalse($entry->needs_review);
        $this->assertTrue($entry->is_published);
        $this->assertSame($editor->id, $entry->updated_by);

        Livewire::test(ListAiKnowledgeEntries::class)
            ->assertCanSeeTableRecords([$entry, $created])
            ->filterTable('source', 'seed')
            ->assertCanSeeTableRecords([$entry])
            ->assertCanNotSeeTableRecords([$created])
            ->resetTableFilters()
            ->callTableAction('publish', $entry)
            ->callTableBulkAction('unpublish', [$created])
            ->callTableAction('delete', $created);

        $this->assertFalse($entry->refresh()->is_published);
        $this->assertNull(AiKnowledgeEntry::query()->find($created->id));
    }

    public function test_import_from_site_creates_labelled_editable_entries_from_published_content_only(): void
    {
        $service = Service::factory()->create(['title' => 'Reparații parbrize', 'excerpt' => 'Reparăm ciobituri și fisuri mici ale parbrizului.', 'is_published' => true]);
        $draftService = Service::factory()->create(['title' => 'Serviciu nepublicat', 'excerpt' => 'Text intern.', 'is_published' => false]);
        $faq = Faq::factory()->create(['question' => 'Lucrați și sâmbăta?', 'answer' => '<p>Programul este afișat pe pagina de contact.</p>', 'is_published' => true]);
        Faq::factory()->create(['question' => 'Întrebare ascunsă?', 'is_published' => false]);
        settings()->set('company.phone', '0265 000 111');

        $editor = $this->userWith(['ai_knowledge.view', 'ai_knowledge.create', 'ai_knowledge.update']);
        $this->actingAs($editor);

        Livewire::test(ListAiKnowledgeEntries::class)
            ->assertActionVisible('importFromSite')
            ->callAction('importFromSite')
            ->assertNotified();

        $entries = AiKnowledgeEntry::query()->get()->keyBy('source_key');

        $this->assertArrayHasKey('service:'.$service->id, $entries->all());
        $this->assertArrayHasKey('faq:'.$faq->id, $entries->all());
        $this->assertArrayHasKey('company', $entries->all());
        $this->assertArrayNotHasKey('service:'.$draftService->id, $entries->all());
        $this->assertSame(0, AiKnowledgeEntry::query()->where('title', 'like', '%ascunsă%')->count());

        foreach ($entries as $entry) {
            $this->assertSame('site', $entry->source);
        }

        $this->assertStringContainsString('0265 000 111', $entries['company']->content);
        $this->assertStringContainsString('Programul este afișat', $entries['faq:'.$faq->id]->content);
        $this->assertStringNotContainsString('<p>', $entries['faq:'.$faq->id]->content);

        // The list labels them as generated from the site.
        Livewire::test(ListAiKnowledgeEntries::class)->assertSee(__('ai.knowledge.sources.site'));

        // Hand-edited entries are kept; untouched ones follow the site; re-import creates no duplicates.
        $count = $entries->count();
        Livewire::test(EditAiKnowledgeEntry::class, ['record' => $entries['faq:'.$faq->id]->getRouteKey()])
            ->fillForm(['content' => 'Text corectat manual.'])
            ->call('save')
            ->assertHasNoFormErrors();
        $service->update(['title' => 'Reparații și înlocuiri parbrize']);

        Livewire::test(ListAiKnowledgeEntries::class)->callAction('importFromSite');

        $this->assertSame($count, AiKnowledgeEntry::query()->count());
        $this->assertSame('Text corectat manual.', $entries['faq:'.$faq->id]->refresh()->content);
        $this->assertStringContainsString('Reparații și înlocuiri parbrize', $entries['service:'.$service->id]->refresh()->title.' '.$entries['service:'.$service->id]->content);
    }

    public function test_seeder_adds_only_unpublished_generic_entries_marked_for_review(): void
    {
        $this->seed(AiKnowledgeSeeder::class);
        $this->seed(AiKnowledgeSeeder::class); // idempotent

        $entries = AiKnowledgeEntry::query()->get();
        $this->assertCount(4, $entries);

        foreach ($entries as $entry) {
            $this->assertSame('seed', $entry->source);
            $this->assertTrue($entry->needs_review);
            $this->assertFalse($entry->is_published);
            // no prices, durations, guarantees, insurers or company facts
            $text = mb_strtolower($entry->title.' '.$entry->content);
            $this->assertDoesNotMatchRegularExpression('/\d+\s?(lei|ron|eur|€|%|zile|ore|minute|ani|luni)\b/u', $text, $entry->title);
            $this->assertDoesNotMatchRegularExpression('/garantăm|garantat|allianz|groupama|omniasig|asirom|euroins|grawe|uniqa|plastic and glass|târgu mureș|\bstr\./u', $text, $entry->title);
        }

        // Unpublished → not used by the assistant until someone reviews and publishes them.
        $this->assertSame([], app(KnowledgeRetriever::class)->search('parbriz fisurat reparare'));
    }

    // ----- conversations / handoff -----------------------------------------------------------------------------

    public function test_conversation_list_and_transcript_with_operator_actions(): void
    {
        $lead = Lead::factory()->create();
        $conversation = AiConversation::factory()->create([
            'channel' => 'public', 'status' => AiConversationStatus::HandoffRequested, 'handoff_at' => now(),
            'visitor_name' => 'Vizitator Test', 'visitor_email' => 'vizitator@example.com', 'lead_id' => $lead->id,
        ]);
        AiMessage::factory()->create(['conversation_id' => $conversation->id, 'role' => AiMessageRole::User, 'content' => 'Am nevoie de un operator <b>acum</b>', 'meta' => null]);
        AiMessage::factory()->create(['conversation_id' => $conversation->id, 'role' => AiMessageRole::Assistant, 'content' => 'Un coleg vă va răspunde.', 'meta' => ['mode' => 'ai']]);
        $internal = AiConversation::factory()->create(['channel' => 'admin', 'user_id' => $this->userWith([])->id]);

        $this->actingAs($this->userWith(['leads.view']));
        $this->get(AiConversationResource::getUrl('index'))->assertForbidden();
        $this->get(AiConversationResource::getUrl('view', ['record' => $conversation]))->assertForbidden();

        // Read-only staff: transcript visible, no operator actions, contact details hidden without leads.view.
        $viewer = $this->userWith(['ai_assistant.view']);
        $this->actingAs($viewer);
        $this->assertSame('1', AiConversationResource::getNavigationBadge());
        Livewire::test(ListAiConversations::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$conversation])
            ->assertCanNotSeeTableRecords([$internal]);
        Livewire::test(ViewAiConversation::class, ['record' => $conversation->getRouteKey()])
            ->assertOk()
            ->assertSee('Am nevoie de un operator')
            ->assertSee('Un coleg vă va răspunde.')
            ->assertDontSee('<b>acum</b>', false)
            ->assertDontSee('vizitator@example.com')
            ->assertActionHidden('assign')
            ->assertActionHidden('reply')
            ->assertActionHidden('close')
            ->assertActionHidden('lead');

        // CRM-assistant conversations of other users are not reachable through this resource.
        $this->get(AiConversationResource::getUrl('view', ['record' => $internal]))->assertNotFound();

        $operator = $this->userWith(['ai_assistant.view', 'ai_assistant.update', 'leads.view']);
        $this->actingAs($operator);
        $this->get(AiConversationResource::getUrl('view', ['record' => $conversation]))->assertOk();

        $page = Livewire::test(ViewAiConversation::class, ['record' => $conversation->getRouteKey()])
            ->assertSee('vizitator@example.com')
            ->assertActionVisible('lead')
            ->callAction('assign');

        $conversation->refresh();
        $this->assertSame($operator->id, $conversation->assigned_to);
        $this->assertSame(AiConversationStatus::HandedOff, $conversation->status);

        Livewire::test(ViewAiConversation::class, ['record' => $conversation->getRouteKey()])
            ->callAction('reply', ['text' => ''])
            ->assertHasFormErrors(['text' => 'required']);
        $this->assertSame(2, $conversation->messages()->count());

        $page->callAction('reply', ['text' => 'Bună ziua, vă ajut eu.'])->assertHasNoFormErrors()->assertSee('Bună ziua, vă ajut eu.');

        $reply = $conversation->messages()->reorder('id', 'desc')->first();
        $this->assertSame('Bună ziua, vă ajut eu.', $reply->content);
        $this->assertTrue($reply->meta['operator']);
        $this->assertSame($operator->id, $reply->meta['operator_id']);

        $page->callAction('close');
        $this->assertSame(AiConversationStatus::Closed, $conversation->refresh()->status);
        $page->assertActionHidden('reply')->assertActionHidden('close');

        $this->assertTrue(AuditLog::query()->where('action', 'ai_conversation.closed')->exists());

        Livewire::test(ListAiConversations::class)
            ->filterTable('status', 'closed')
            ->assertCanSeeTableRecords([$conversation]);
    }

    // ----- usage dashboard -------------------------------------------------------------------------------------

    public function test_usage_dashboard_shows_costs_and_budget_bars(): void
    {
        $this->actingAs($this->userWith(['ai_assistant.view']));
        $this->get(AiUsageDashboard::getUrl())->assertForbidden();

        $admin = $this->userWith(['ai_assistant.view', 'ai_assistant.update']);
        $admin->update(['name' => 'Admin Utilizare']);
        $this->configureAi(['ai.daily_token_budget' => 10000, 'ai.monthly_budget' => 50]);

        AiUsageLog::factory()->create(['feature' => 'admin_assistant', 'user_id' => $admin->id, 'tokens_in' => 6000, 'tokens_out' => 1500, 'cost_estimate' => 12.5, 'status' => 'ok']);
        AiUsageLog::factory()->create(['feature' => 'public_assistant', 'user_id' => null, 'tokens_in' => 0, 'tokens_out' => 0, 'cost_estimate' => 0, 'status' => 'blocked']);

        $this->actingAs($admin);
        $this->get(AiUsageDashboard::getUrl())->assertOk();

        Livewire::test(AiUsageDashboard::class)
            ->assertOk()
            ->assertSee(__('ai.features.admin_assistant'))
            ->assertSee('Admin Utilizare')
            ->assertSee('7.500')        // tokens used today
            ->assertSee('10.000')       // daily limit
            ->assertSee('12,50')
            ->assertSee('75%')
            ->assertSee('25%')
            ->call('setDays', 7)
            ->assertSet('days', 7)
            ->assertOk()
            ->call('setDays', 99999)
            ->assertOk();
    }

    // ----- settings --------------------------------------------------------------------------------------------

    public function test_settings_page_saves_everything_and_never_exposes_the_key(): void
    {
        $this->actingAs($this->userWith(['ai_assistant.view']));
        $this->get(AiSettingsPage::getUrl())->assertForbidden();

        $admin = $this->userWith(['settings.manage']);
        $recipient = $this->userWith(['ai_assistant.view']);
        $this->actingAs($admin);

        $this->get(AiSettingsPage::getUrl())->assertOk()->assertSee('Testează conexiunea');

        Livewire::test(AiSettingsPage::class)
            ->assertOk()
            ->assertFormSet(['enabled' => false, 'max_tokens' => 4096, 'widget_enabled' => true, 'send_pii' => false, 'api_key' => null])
            ->fillForm(['provider' => 'openai_compatible', 'base_url' => null, 'model' => null])
            ->call('save')
            ->assertHasFormErrors(['base_url' => 'required', 'model' => 'required'])
            ->fillForm(['base_url' => 'http://insecure.example/v1', 'model' => 'm'])
            ->call('save')
            ->assertHasFormErrors(['base_url'])
            ->fillForm([
                'enabled' => true,
                'provider' => 'anthropic',
                'base_url' => null,
                'model' => null,
                'api_key' => self::KEY,
                'max_tokens' => 2000,
                'public_assistant_enabled' => true,
                'daily_token_budget' => 50000,
                'monthly_budget' => 25.5,
                'price_input_per_million' => 4,
                'price_output_per_million' => 20,
                'intent_url_quote' => '/cerere-oferta',
                'intent_url_claim' => null,
                'intent_url_contact' => 'https://evil.example/contact',
                'handoff_recipients' => [$recipient->id],
                'feature_budgets' => [['feature' => 'public_assistant', 'daily_tokens' => 2000, 'daily_cost' => null, 'monthly_tokens' => null, 'monthly_cost' => 3]],
            ])
            ->call('save')
            ->assertHasFormErrors(['intent_url_contact'])
            ->fillForm(['intent_url_contact' => '/contact'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Setările au fost salvate.')
            // the key is cleared from the component state after saving
            ->assertFormSet(['api_key' => null])
            ->assertDontSee(self::KEY);

        $settings = app(AiSettings::class);
        $this->assertTrue($settings->masterEnabled());
        $this->assertSame(self::KEY, $settings->apiKey());
        $this->assertTrue(settings()->isEncrypted('ai.api_key'));
        $this->assertStringNotContainsString(self::KEY, (string) json_encode(\DB::table('settings')->get()));
        $this->assertSame(2000, $settings->maxTokens());
        $this->assertSame(50000.0, $settings->globalBudget()['daily_tokens']);
        $this->assertSame(25.5, $settings->globalBudget()['monthly_cost']);
        $this->assertSame(['daily_tokens' => 2000.0, 'daily_cost' => null, 'monthly_tokens' => null, 'monthly_cost' => 3.0], $settings->featureBudget('public_assistant'));
        $this->assertSame([$recipient->id], settings('ai.handoff_recipients'));
        $this->assertSame(['quote' => '/cerere-oferta', 'claim' => null, 'appointment' => '/programari', 'contact' => '/contact'], settings('ai.intent_urls'));
        $this->assertSame(['quote', 'appointment', 'contact'], array_keys(app(FormLinks::class)->all()));

        // Audit holds key names only.
        $audit = AuditLog::query()->where('action', 'ai.settings_updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('ai.api_key', (string) json_encode($audit->getAttributes()));
        $this->assertStringNotContainsString(self::KEY, (string) json_encode($audit->getAttributes()));

        // Reload: saved key is neither in the form state nor in the HTML; saving again without typing keeps it.
        $this->get(AiSettingsPage::getUrl())->assertOk()->assertDontSee(self::KEY)->assertSee('Cheie salvată');
        Livewire::test(AiSettingsPage::class)
            ->assertFormSet(['api_key' => null, 'max_tokens' => 2000, 'intent_url_claim' => null])
            ->assertDontSee(self::KEY)
            ->fillForm(['max_tokens' => 3000])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(self::KEY, app(AiSettings::class)->apiKey());
        $this->assertSame(3000, app(AiSettings::class)->maxTokens());
    }

    public function test_connection_test_action_and_key_removal(): void
    {
        $admin = $this->userWith(['ai_assistant.view', 'ai_assistant.update']);
        $this->actingAs($admin);

        // Nothing configured → friendly message, no request.
        Http::fake();
        Livewire::test(AiSettingsPage::class)->callAction('testConnection')->assertNotified();
        Http::assertNothingSent();

        // Works with the master switch still off.
        $this->configureAi(['ai.enabled' => false]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->fakeAnthropic($this->anthropicBody('OK', 'end_turn', 12, 3));

        Livewire::test(AiSettingsPage::class)->callAction('testConnection')->assertNotified()->assertDontSee(self::KEY);
        Http::assertSentCount(1);
        $log = AiUsageLog::query()->where('feature', 'connection_test')->sole();
        $this->assertSame('ok', $log->status);
        $this->assertSame($admin->id, $log->user_id);

        // Failure: the notification carries a category, never the key.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['type' => 'authentication_error', 'message' => 'bad key '.self::KEY]], 401)]);
        $component = Livewire::test(AiSettingsPage::class)->callAction('testConnection')->assertNotified();
        $this->assertStringNotContainsString(self::KEY, (string) json_encode(session()->all()));
        $this->assertStringNotContainsString(self::KEY, $component->html());

        Livewire::test(AiSettingsPage::class)->callAction('removeKey')->assertNotified();
        $this->assertNull(app(AiSettings::class)->apiKey());
        $this->assertFalse(app(AiManager::class)->hasCredentials());
    }

    // ----- widget partial --------------------------------------------------------------------------------------

    public function test_widget_partial_renders_a_tiny_launcher_without_secrets_or_inline_scripts(): void
    {
        $this->configureAi();

        $html = view('ai.widget')->render();

        $this->assertStringContainsString('data-config', $html);
        $this->assertStringContainsString('aria-', $html);
        $this->assertStringNotContainsString(self::KEY, $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<style', $html);
        $this->assertDoesNotMatchRegularExpression('#(src|href)="https?://(?!localhost)#', $html);
        $this->assertLessThan(6000, strlen($html));

        settings()->set('ai.widget_enabled', false);
        $this->assertSame('', trim(view('ai.widget')->render()));
    }
}
