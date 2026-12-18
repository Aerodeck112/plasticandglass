<?php

namespace Tests\Feature\Gdpr;

use App\Enums\ConsentType;
use App\Enums\GdprRequestStatus;
use App\Enums\GdprRequestType;
use App\Filament\Resources\System\ConsentLogResource;
use App\Filament\Resources\System\ConsentLogResource\Pages\ListConsentLogs;
use App\Filament\Resources\System\GdprRequestResource;
use App\Filament\Resources\System\GdprRequestResource\Pages\CreateGdprRequest;
use App\Filament\Resources\System\GdprRequestResource\Pages\ListGdprRequests;
use App\Filament\Resources\System\GdprRequestResource\Pages\ViewGdprRequest;
use App\Http\Controllers\Gdpr\GdprRequestController;
use App\Mail\System\GdprRequestNotificationMail;
use App\Mail\System\GdprResolutionMail;
use App\Mail\System\GdprVerificationMail;
use App\Models\AnalyticsEvent;
use App\Models\AuditLog;
use App\Models\ConsentLog;
use App\Models\Customer;
use App\Models\GdprRequest;
use App\Services\Gdpr\ConsentRecorder;
use App\Services\Gdpr\GdprRequestService;
use App\Services\Gdpr\PersonalDataExporter;
use App\Support\Settings;
use App\Support\Tokens;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

class GdprRequestFlowTest extends GdprTestCase
{
    protected function payload(array $overrides = []): array
    {
        return $overrides + [
            'type' => 'access',
            'name' => 'Ortansa Zamfirescu',
            'email' => 'Ortansa.Zamfirescu@example.test',
            'details' => 'Doresc o copie a datelor mele.',
            'confirm' => '1',
        ];
    }

    /** Submit the public form and return [request, plain verification URL]. */
    protected function submitAndCaptureLink(array $overrides = []): array
    {
        Mail::fake();
        $this->post(route('gdpr.request.store'), $this->payload($overrides))->assertRedirect();

        $request = GdprRequest::query()->latest('id')->firstOrFail();
        $url = null;

        Mail::assertSent(GdprVerificationMail::class, function (GdprVerificationMail $mail) use (&$url, $request): bool {
            if ($mail->hasTo($request->email)) {
                $url = $mail->url;
            }

            return true;
        });

        return [$request, $url];
    }

    // ------------------------------------------------------------ public endpoint

    public function test_public_page_renders_in_romanian(): void
    {
        app(Settings::class)->set('gdpr.dpo_email', 'dpo@example.test');

        $this->get(route('gdpr.request'))
            ->assertOk()
            ->assertSee('Solicitare privind datele personale')
            ->assertSee('<h1 id="gdpr-cerere-titlu"', false)
            ->assertSee('Trimite solicitarea')
            ->assertSee('dpo@example.test')
            ->assertSee('name="'.GdprRequestController::HONEYPOT.'"', false)
            ->assertDontSee('system.gdpr.');
    }

    public function test_public_request_is_stored_with_a_hashed_token_and_a_verification_mail(): void
    {
        $customer = $this->buildSubject();

        [$request, $url] = $this->submitAndCaptureLink();

        $this->assertSame(GdprRequestStatus::Verifying, $request->status);
        $this->assertSame(GdprRequestType::Access, $request->type);
        $this->assertSame('ortansa.zamfirescu@example.test', $request->email);
        $this->assertSame($customer->id, $request->customer_id);
        $this->assertNull($request->verified_at);
        $this->assertNotNull($request->due_at);
        $this->assertStringStartsWith('PG-', $request->reference);

        // Only the sha256 hash of the token is stored.
        $plain = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame(64, strlen($request->verify_token_hash));
        $this->assertNotSame($plain, $request->verify_token_hash);
        $this->assertTrue(hash_equals($request->verify_token_hash, Tokens::hash($plain)));
        $this->assertStringNotContainsString($plain, json_encode($request->getAttributes()));

        $this->assertTrue(AuditLog::query()->where('action', 'gdpr.request_received')->exists());

        // The internal analytics event carries no personal data.
        $event = AnalyticsEvent::query()->where('name', 'gdpr_request_submitted')->first();
        $this->assertNotNull($event);
        $this->assertSame(['type' => 'access'], $event->meta);
    }

    public function test_public_request_validation_is_romanian_and_stores_nothing(): void
    {
        Mail::fake();

        $response = $this->from(route('gdpr.request'))->post(route('gdpr.request.store'), ['type' => 'altceva', 'name' => '', 'email' => 'gresit']);

        $response->assertRedirect(route('gdpr.request'));
        $response->assertSessionHasErrorsIn('gdpr', ['type', 'name', 'email', 'confirm']);
        $this->assertSame(0, GdprRequest::query()->count());
        Mail::assertNothingSent();

        $this->postJson(route('gdpr.request.store'), ['type' => 'access'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Câmpul adresă de e-mail este obligatoriu.');
    }

    public function test_honeypot_submissions_get_the_normal_answer_but_nothing_is_stored(): void
    {
        Mail::fake();

        $this->postJson(route('gdpr.request.store'), $this->payload([GdprRequestController::HONEYPOT => 'http://spam.example']))
            ->assertOk()
            ->assertJsonPath('message', __('system.gdpr.public.sent'));

        $this->assertSame(0, GdprRequest::query()->count());
        Mail::assertNothingSent();
    }

    public function test_public_endpoint_is_throttled(): void
    {
        Mail::fake();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson(route('gdpr.request.store'), $this->payload())->assertOk();
        }

        $this->postJson(route('gdpr.request.store'), $this->payload())->assertStatus(429);
        $this->assertSame(3, GdprRequest::query()->count());
    }

    public function test_unknown_and_known_addresses_get_the_same_answer(): void
    {
        $this->buildSubject();
        Mail::fake();

        $known = $this->postJson(route('gdpr.request.store'), $this->payload());
        $unknown = $this->postJson(route('gdpr.request.store'), $this->payload(['email' => 'necunoscut@example.test']));

        $this->assertSame($known->json(), $unknown->json());
        $this->assertNull(GdprRequest::query()->where('email', 'necunoscut@example.test')->first()->customer_id);
    }

    // ------------------------------------------------------------ token verification

    public function test_verification_link_moves_the_request_in_progress_and_notifies_handlers(): void
    {
        $this->buildSubject();
        [$request, $url] = $this->submitAndCaptureLink();

        $this->get($url)->assertOk()->assertSee('Solicitare confirmată')->assertSee($request->reference);

        $request->refresh();
        $this->assertSame(GdprRequestStatus::InProgress, $request->status);
        $this->assertNotNull($request->verified_at);
        $this->assertNull($request->verify_token_hash);
        $this->assertTrue(AuditLog::query()->where('action', 'gdpr.request_verified')->exists());

        // Handlers (role admin by default) get a database notification + an e-mail without personal data.
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertStringContainsString($request->reference, $this->admin->notifications()->first()->data['title']);
        Mail::assertSent(GdprRequestNotificationMail::class, function (GdprRequestNotificationMail $mail): bool {
            $html = $mail->render();
            $this->assertStringNotContainsString('zamfirescu', mb_strtolower($html));

            return $mail->hasTo($this->admin->email);
        });

        // Single use.
        $this->get($url)->assertOk()->assertSee('Link invalid');
    }

    public function test_wrong_expired_or_superseded_tokens_are_rejected(): void
    {
        [$request, $url] = $this->submitAndCaptureLink();
        $plain = basename(parse_url($url, PHP_URL_PATH));

        // Wrong token / wrong reference.
        $this->get(route('gdpr.verify', ['reference' => $request->reference, 'token' => Tokens::hash('alt-token')]))->assertSee('Link invalid');
        $this->get(route('gdpr.verify', ['reference' => 'PG-R-0000-000000', 'token' => $plain]))->assertSee('Link invalid');
        $this->assertNull($request->fresh()->verified_at);

        // Re-sending issues a new token; the old link dies.
        Mail::fake();
        $this->assertTrue(app(GdprRequestService::class)->sendVerification($request->fresh()));
        $this->get($url)->assertSee('Link invalid');
        $this->assertNull($request->fresh()->verified_at);

        $newUrl = null;
        Mail::assertSent(GdprVerificationMail::class, function (GdprVerificationMail $mail) use (&$newUrl): bool {
            $newUrl = $mail->url;

            return true;
        });

        // Expired.
        $this->travel(GdprRequestService::VERIFY_VALID_DAYS + 1)->days();
        $this->get($newUrl)->assertSee('Link invalid');
        $this->assertNull($request->fresh()->verified_at);
        $this->travelBack();

        $this->get($newUrl)->assertSee('Solicitare confirmată');
        $this->assertNotNull($request->fresh()->verified_at);
    }

    // ------------------------------------------------------------ back-office workflow

    public function test_resource_is_gated_by_gdpr_permissions(): void
    {
        $request = GdprRequest::factory()->create();

        $this->actingAs($this->limited);
        $this->get(GdprRequestResource::getUrl('index'))->assertForbidden();
        $this->get(GdprRequestResource::getUrl('view', ['record' => $request]))->assertForbidden();

        // gdpr.view only: can read, sees no workflow actions.
        $this->actingAs($this->userWithRole('service-manager'));
        $this->get(GdprRequestResource::getUrl('index'))->assertOk();
        $this->assertFalse(GdprRequestResource::canProcess());
        Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('sendVerification')
            ->assertActionHidden('markVerified')
            ->assertActionHidden('export')
            ->assertActionHidden('anonymize')
            ->assertActionHidden('complete');

        $this->actingAs($this->admin);
        $this->get(GdprRequestResource::getUrl('index'))->assertOk();
        Livewire::test(ListGdprRequests::class)->assertCanSeeTableRecords([$request]);
        $this->get(GdprRequestResource::getUrl('view', ['record' => $request]))->assertOk()->assertSee($request->reference);
    }

    public function test_back_office_can_register_a_request_received_by_other_means(): void
    {
        $customer = $this->buildSubject();
        $this->actingAs($this->admin);

        Livewire::test(CreateGdprRequest::class)
            ->fillForm(['type' => 'rectification', 'requester_name' => 'Ortansa Zamfirescu', 'email' => 'ortansa.zamfirescu@example.test', 'details' => 'Cerere depusă la sediu.', 'send_verification' => false])
            ->call('create')
            ->assertHasNoFormErrors();

        $request = GdprRequest::query()->latest('id')->firstOrFail();
        $this->assertSame(GdprRequestType::Rectification, $request->type);
        $this->assertSame($customer->id, $request->customer_id);
        $this->assertSame(GdprRequestStatus::New, $request->status);

        Livewire::test(CreateGdprRequest::class)
            ->fillForm(['type' => null, 'email' => 'gresit'])
            ->call('create')
            ->assertHasFormErrors(['type', 'email']);
    }

    public function test_export_and_anonymise_require_a_verified_identity(): void
    {
        $customer = $this->buildSubject();
        $this->actingAs($this->admin);
        Mail::fake();
        $request = app(GdprRequestService::class)->create(['type' => 'erasure', 'email' => $customer->email, 'requester_name' => 'Ortansa Zamfirescu']);

        $page = Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()])
            ->assertActionVisible('sendVerification')
            ->assertActionVisible('markVerified')
            ->assertActionHidden('export')
            ->assertActionHidden('anonymize');

        // "complete" is refused while unverified.
        $page->callAction('complete', ['resolution' => 'Rezolvat fără verificare', 'notify' => false])
            ->assertNotified(__('system.gdpr.errors.not_verified'));
        $this->assertSame(GdprRequestStatus::New, $request->fresh()->status);

        $page->callAction('sendVerification');
        $this->assertSame(GdprRequestStatus::Verifying, $request->fresh()->status);
        Mail::assertSent(GdprVerificationMail::class);

        $page->callAction('markVerified', ['method' => ''])->assertHasActionErrors(['method']);
        Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()])->callAction('markVerified', ['method' => 'Prezentat personal la sediu cu CI.'])->assertHasNoActionErrors();

        $request->refresh();
        $this->assertSame(GdprRequestStatus::InProgress, $request->status);
        $this->assertNotNull($request->verified_at);
        $this->assertSame($this->admin->id, $request->handled_by);
        $this->assertSame('manual', AuditLog::query()->where('action', 'gdpr.request_verified')->first()->meta['method']);
    }

    public function test_access_request_export_then_completion_mails_the_requester(): void
    {
        $customer = $this->buildSubject();
        $this->actingAs($this->admin);
        Mail::fake();
        $service = app(GdprRequestService::class);
        $request = $service->create(['type' => 'access', 'email' => $customer->email, 'requester_name' => 'Ortansa Zamfirescu']);
        $service->markVerifiedManually($request, $this->admin, 'telefonic');

        $page = Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()])
            ->assertActionVisible('export')
            ->callAction('export');

        $exports = app(PersonalDataExporter::class)->forRequest($request);
        $this->assertCount(1, $exports);
        $this->get(GdprRequestResource::getUrl('view', ['record' => $request]))
            ->assertOk()
            ->assertSee(route('gdpr.exports.download', ['export' => $exports[0]['id']]), false);

        $page->callAction('complete', ['resolution' => ''])->assertHasActionErrors(['resolution']);
        Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()])->callAction('complete', ['resolution' => 'Arhiva a fost predată personal.', 'notify' => true])->assertHasNoActionErrors();

        $request->refresh();
        $this->assertSame(GdprRequestStatus::Completed, $request->status);
        $this->assertNotNull($request->completed_at);
        $this->assertSame('Arhiva a fost predată personal.', $request->resolution_notes);
        Mail::assertSent(GdprResolutionMail::class, fn (GdprResolutionMail $mail): bool => $mail->hasTo('ortansa.zamfirescu@example.test'));
        $this->assertTrue(AuditLog::query()->where('action', 'gdpr.request_completed')->exists());

        // Closed requests offer no further workflow actions.
        Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()])
            ->assertActionHidden('export')
            ->assertActionHidden('anonymize')
            ->assertActionHidden('complete')
            ->assertActionHidden('reject');
    }

    public function test_erasure_request_anonymises_closes_and_informs_the_requester(): void
    {
        $customer = $this->buildSubject();
        $this->actingAs($this->admin);
        Mail::fake();
        $service = app(GdprRequestService::class);
        $request = $service->create(['type' => 'erasure', 'email' => $customer->email, 'requester_name' => 'Ortansa Zamfirescu', 'details' => 'Ștergeți-mi datele, Ortansa.']);
        $service->markVerifiedManually($request, $this->admin, 'telefonic');

        $page = Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()]);

        $page->callAction('anonymize', ['confirmation' => 'da'])->assertHasActionErrors(['confirmation']);
        $this->assertFalse($customer->fresh()->isAnonymized());

        Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()])
            ->callAction('anonymize', ['confirmation' => 'ANONIMIZEAZA'])->assertHasNoActionErrors();

        $this->assertTrue($customer->fresh()->isAnonymized());
        $request->refresh();
        $this->assertSame(GdprRequestStatus::Completed, $request->status);
        $this->assertStringContainsString('anonimizate', $request->resolution_notes);

        // The confirmation still reaches the address the request came from.
        Mail::assertSent(GdprResolutionMail::class, fn (GdprResolutionMail $mail): bool => $mail->hasTo('ortansa.zamfirescu@example.test'));

        foreach ($this->databaseDump() as $table => $text) {
            foreach (['zamfirescu', 'ortansa'] as $needle) {
                $this->assertStringNotContainsString($needle, $text, "'{$needle}' survived in {$table}");
            }
        }
    }

    public function test_anonymise_action_reports_open_records_and_can_be_forced_with_a_reason(): void
    {
        $customer = $this->buildSubject(closed: false);
        $this->actingAs($this->admin);
        Mail::fake();
        $service = app(GdprRequestService::class);
        $request = $service->create(['type' => 'erasure', 'email' => $customer->email]);
        $service->markVerifiedManually($request, $this->admin, 'telefonic');

        $page = Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()]);

        $page->callAction('anonymize', ['confirmation' => 'ANONIMIZEAZA'])->assertNotified(__('system.gdpr.errors.open_records'));
        $this->assertFalse($customer->fresh()->isAnonymized());
        $this->assertSame(GdprRequestStatus::InProgress, $request->fresh()->status);

        $fresh = fn () => Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()]);
        $fresh()->callAction('anonymize', ['confirmation' => 'ANONIMIZEAZA', 'force' => true, 'reason' => ''])->assertHasActionErrors(['reason']);
        $fresh()->callAction('anonymize', ['confirmation' => 'ANONIMIZEAZA', 'force' => true, 'reason' => 'Cerere expresă a clientului.'])->assertHasNoActionErrors();

        $this->assertTrue($customer->fresh()->isAnonymized());
        $this->assertSame(GdprRequestStatus::Completed, $request->fresh()->status);
    }

    public function test_reject_and_link_customer_actions(): void
    {
        $customer = $this->buildSubject();
        $this->actingAs($this->admin);
        Mail::fake();
        $request = app(GdprRequestService::class)->create(['type' => 'access', 'email' => 'alta.adresa@example.test']);
        $this->assertNull($request->customer_id);

        $page = Livewire::test(ViewGdprRequest::class, ['record' => $request->getRouteKey()])
            ->callAction('linkCustomer', ['customer_id' => $customer->id])
            ->assertHasNoActionErrors();
        $this->assertSame($customer->id, $request->fresh()->customer_id);

        $page->callAction('reject', ['resolution' => 'Identitatea nu a putut fi verificată.', 'notify' => true]);

        $request->refresh();
        $this->assertSame(GdprRequestStatus::Rejected, $request->status);
        Mail::assertSent(GdprResolutionMail::class, fn (GdprResolutionMail $mail): bool => $mail->hasTo('alta.adresa@example.test'));
        $this->assertTrue(AuditLog::query()->where('action', 'gdpr.request_rejected')->exists());

        $this->expectException(\DomainException::class);
        app(GdprRequestService::class)->complete($request, $this->admin, 'din nou');
    }

    public function test_rectification_helper_points_to_the_customer_record_when_the_crm_resource_exists(): void
    {
        $customer = $this->buildSubject();
        $this->actingAs($this->admin);

        $url = GdprRequestResource::customerEditUrl($customer);
        $resource = \Filament\Facades\Filament::getModelResource(Customer::class);

        if ($resource === null) {
            $this->assertNull($url);
        } else {
            $this->assertNotNull($url);
            $this->assertStringContainsString((string) $customer->id, $url);
        }

        $this->assertNull(GdprRequestResource::customerEditUrl(null));
    }

    // ------------------------------------------------------------ consents

    public function test_consent_recorder_stores_version_hashed_ip_and_source(): void
    {
        $customer = $this->buildSubject();
        $settings = app(Settings::class);
        $settings->set('gdpr.policy_version', '2026-12');
        $settings->set('gdpr.cookie_policy_version', 'c-3');
        $settings->set('gdpr.terms_version', 't-7');
        $recorder = app(ConsentRecorder::class);

        $this->get('/gdpr/cerere', ['REMOTE_ADDR' => '203.0.113.5']); // gives the recorder a current request

        $log = $recorder->record(ConsentType::Marketing, true, $customer, 'Ortansa.Zamfirescu@example.test', 'form:contact');

        $this->assertSame(ConsentType::Marketing, $log->type);
        $this->assertTrue($log->granted);
        $this->assertSame('2026-12', $log->policy_version);
        $this->assertSame('form:contact', $log->source);
        $this->assertSame('ortansa.zamfirescu@example.test', $log->email);
        $this->assertSame($customer->getMorphClass(), $log->subject_type);
        $this->assertSame($customer->id, $log->subject_id);
        $this->assertStringNotContainsString('203.0.113.5', json_encode($log->getAttributes()));

        $this->assertSame('c-3', $recorder->record(ConsentType::CookiesAnalytics, false, null, null, 'cookie-banner')->policy_version);
        $this->assertSame('t-7', $recorder->record(ConsentType::Terms, true, null, 'x@example.test', 'portal')->policy_version);

        $recorder->record(ConsentType::Marketing, false, $customer, 'ortansa.zamfirescu@example.test', 'unsubscribe');
        $this->assertFalse($recorder->latest(ConsentType::Marketing, 'ORTANSA.zamfirescu@example.test')->granted);
    }

    public function test_consent_log_viewer_is_read_only_filterable_and_gated(): void
    {
        $granted = ConsentLog::factory()->create(['type' => ConsentType::Marketing, 'granted' => true, 'email' => 'a@example.test']);
        $refused = ConsentLog::factory()->create(['type' => ConsentType::CookiesAnalytics, 'granted' => false, 'email' => 'b@example.test']);

        $this->actingAs($this->limited);
        $this->get(ConsentLogResource::getUrl('index'))->assertForbidden();

        $this->actingAs($this->admin);
        $this->get(ConsentLogResource::getUrl('index'))->assertOk();
        $this->assertFalse(ConsentLogResource::canCreate());
        $this->assertFalse(ConsentLogResource::canEdit($granted));
        $this->assertFalse(ConsentLogResource::canDelete($granted));

        Livewire::test(ListConsentLogs::class)
            ->assertCanSeeTableRecords([$granted, $refused])
            ->filterTable('type', ConsentType::Marketing->value)
            ->assertCanSeeTableRecords([$granted])
            ->assertCanNotSeeTableRecords([$refused])
            ->resetTableFilters()
            ->searchTable('b@example.test')
            ->assertCanSeeTableRecords([$refused])
            ->assertCanNotSeeTableRecords([$granted]);
    }
}
