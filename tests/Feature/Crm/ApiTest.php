<?php

namespace Tests\Feature\Crm;

use App\Events\LeadCreated;
use App\Filament\Pages\Crm\ApiTokens;
use App\Models\Appointment;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\User;
use App\Services\Crm\Api\ApiToken;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

class ApiTest extends CrmTestCase
{
    /** @param array<int, string>|null $abilities */
    protected function tokenFor(User $user, ?array $abilities = null, $expiresAt = null): string
    {
        return ApiToken::issue($user, 'test', $abilities, $expiresAt)[1];
    }

    public function test_requests_without_or_with_a_wrong_token_are_rejected(): void
    {
        $this->getJson('/api/v1/leads')->assertUnauthorized();
        $this->withToken('pg_'.str_repeat('a', 64))->getJson('/api/v1/leads')->assertUnauthorized();
    }

    public function test_expired_tokens_and_inactive_users_are_rejected(): void
    {
        $this->withToken($this->tokenFor($this->manager, null, now()->subMinute()))->getJson('/api/v1/leads')->assertUnauthorized();

        $token = $this->tokenFor($this->manager);
        $this->manager->forceFill(['is_active' => false])->save();
        $this->withToken($token)->getJson('/api/v1/leads')->assertUnauthorized();
    }

    public function test_only_the_hash_of_the_token_is_stored(): void
    {
        $plain = $this->tokenFor($this->manager);
        $row = ApiToken::query()->firstOrFail();

        $this->assertNotSame($plain, $row->token_hash);
        $this->assertSame(hash('sha256', $plain), $row->token_hash);
        $this->assertArrayNotHasKey('token_hash', $row->toArray());
    }

    public function test_leads_can_be_listed_shown_and_paginated(): void
    {
        Lead::factory()->count(3)->create();
        $token = $this->tokenFor($this->manager);

        $this->withToken($token)->getJson('/api/v1/leads?per_page=2')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('total', 3)->assertJsonStructure(['data' => [['id', 'reference', 'stage']]]);

        $lead = Lead::query()->firstOrFail();
        $this->withToken($token)->getJson('/api/v1/leads/'.$lead->id)->assertOk()->assertJsonPath('data.reference', $lead->reference);
        $this->withToken($token)->getJson('/api/v1/leads/999999')->assertNotFound();
        $this->assertNotNull(ApiToken::query()->firstOrFail()->last_used_at);
    }

    public function test_a_lead_can_be_created_and_validation_errors_are_returned(): void
    {
        Event::fake([LeadCreated::class]);
        $token = $this->tokenFor($this->manager);

        $this->withToken($token)->postJson('/api/v1/leads', ['contact_name' => 'Ion Popescu'])
            ->assertStatus(422)->assertJsonValidationErrors(['contact_email', 'contact_phone']);

        $this->withToken($token)->postJson('/api/v1/leads', ['contact_name' => 'Ion Popescu', 'contact_phone' => '0722 000 111', 'type' => 'quote'])
            ->assertCreated()->assertJsonPath('data.source', 'api')->assertJsonPath('data.contact_name', 'Ion Popescu');

        $this->assertDatabaseHas('leads', ['contact_name' => 'Ion Popescu', 'source' => 'api']);
        Event::assertDispatched(LeadCreated::class);
    }

    public function test_the_stage_of_a_lead_can_be_changed_and_lost_requires_a_reason(): void
    {
        $lead = Lead::factory()->create();
        $token = $this->tokenFor($this->manager);

        $this->withToken($token)->patchJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'contacted'])
            ->assertOk()->assertJsonPath('data.stage.key', 'contacted');
        $this->assertDatabaseHas('lead_stage_changes', ['lead_id' => $lead->id, 'user_id' => $this->manager->id]);

        $this->withToken($token)->patchJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'lost'])->assertStatus(422);
        $this->withToken($token)->patchJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'lost', 'lost_reason' => 'Preț'])
            ->assertOk()->assertJsonPath('data.lost_reason', 'Preț');
        $this->withToken($token)->patchJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'nu-exista'])->assertStatus(422);
    }

    public function test_permissions_of_the_user_are_enforced(): void
    {
        Lead::factory()->create();
        $claim = Claim::factory()->create();

        // workshop-lead: may view leads but not create them, may not see... (has claims.view), limited: nothing
        $workshop = $this->tokenFor($this->userWithRole('workshop-lead'));
        $this->withToken($workshop)->getJson('/api/v1/leads')->assertOk();
        $this->withToken($workshop)->postJson('/api/v1/leads', ['contact_name' => 'X', 'contact_phone' => '0722000111'])
            ->assertForbidden()->assertJsonPath('required_permission', 'leads.create');

        $limited = $this->tokenFor($this->limited);
        foreach (['leads', 'customers', 'vehicles', 'quotes', 'appointments', 'claims', 'claims/'.$claim->id] as $path) {
            $this->withToken($limited)->getJson('/api/v1/'.$path)->assertForbidden();
        }
        $this->assertDatabaseMissing('leads', ['contact_name' => 'X']);
    }

    public function test_token_abilities_restrict_what_the_user_could_otherwise_do(): void
    {
        Customer::factory()->create();
        $token = $this->tokenFor($this->manager, ['customers.view']);

        $this->withToken($token)->getJson('/api/v1/customers')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson('/api/v1/leads')->assertForbidden();
    }

    public function test_read_endpoints_return_whitelisted_data(): void
    {
        $quote = Quote::factory()->create();
        $claim = Claim::factory()->create();
        $token = $this->tokenFor($this->manager);

        $this->withToken($token)->getJson('/api/v1/quotes/'.$quote->id)->assertOk()
            ->assertJsonPath('data.number', $quote->number)->assertJsonMissingPath('data.public_token_hash')->assertJsonStructure(['data' => ['items']]);
        $this->withToken($token)->getJson('/api/v1/claims/'.$claim->id)->assertOk()
            ->assertJsonPath('data.number', $claim->number)->assertJsonStructure(['data' => ['missing_required_documents']]);
        $this->withToken($token)->getJson('/api/v1/vehicles')->assertOk();
        $this->withToken($token)->getJson('/api/v1/quotes')->assertOk();
        $this->withToken($token)->getJson('/api/v1/claims')->assertOk();
    }

    public function test_appointments_can_be_listed_and_created_and_conflicts_are_refused(): void
    {
        $token = $this->tokenFor($this->manager);
        $start = now()->addDays(3)->setTime(10, 0);
        $payload = ['title' => 'Montaj parbriz', 'starts_at' => $start->toDateTimeString(), 'assigned_to' => $this->manager->id];

        $this->withToken($token)->postJson('/api/v1/appointments', $payload)->assertCreated()->assertJsonPath('data.status', 'requested');
        $this->withToken($token)->postJson('/api/v1/appointments', ['title' => 'Alta'] + $payload)->assertStatus(409)->assertJsonCount(1, 'conflicts');
        $this->assertSame(1, Appointment::query()->count());

        $this->withToken($token)->getJson('/api/v1/appointments?from='.$start->toDateString())->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->postJson('/api/v1/appointments', ['title' => ''])->assertStatus(422);
    }

    public function test_tokens_are_created_from_the_admin_page_shown_once_and_can_be_revoked(): void
    {
        $this->asManager();

        // abilities outside the whitelist are refused by validation
        Livewire::test(ApiTokens::class)
            ->callAction(TestAction::make('create')->table(), ['name' => 'ERP', 'abilities' => ['leads.view', 'settings.manage']])
            ->assertHasErrors();
        $this->assertDatabaseCount('api_tokens', 0);

        $page = Livewire::test(ApiTokens::class)
            ->callAction(TestAction::make('create')->table(), ['name' => 'ERP', 'abilities' => ['leads.view']])
            ->assertHasNoErrors();

        $plain = $page->get('plainToken');
        $this->assertStringStartsWith('pg_', $plain);
        $page->assertSee($plain);

        $token = ApiToken::query()->firstOrFail();
        $this->assertSame(['leads.view'], $token->abilities);
        $this->withToken($plain)->getJson('/api/v1/leads')->assertOk();

        // another user's token is invisible and cannot be revoked by a non-administrator
        $other = ApiToken::issue($this->userWithRole('reception'), 'other')[0];
        Livewire::test(ApiTokens::class)->assertCanSeeTableRecords([$token])->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ApiTokens::class)->callAction(TestAction::make('revoke')->table($token));
        $this->assertDatabaseMissing('api_tokens', ['id' => $token->id]);
        $this->withToken($plain)->getJson('/api/v1/leads')->assertUnauthorized();
    }

    public function test_the_token_page_is_forbidden_without_any_api_permission(): void
    {
        $this->asLimited()->get(ApiTokens::getUrl())->assertForbidden();
    }
}
