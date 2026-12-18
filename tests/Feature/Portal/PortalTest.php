<?php

namespace Tests\Feature\Portal;

use App\Enums\QuoteStatus;
use App\Mail\Portal\PortalAccessLinkMail;
use App\Mail\Portal\PortalMessageNotificationMail;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Communication;
use App\Models\Customer;
use App\Models\GdprRequest;
use App\Models\Lead;
use App\Models\PortalToken;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Services\Portal\PortalMessenger;
use Database\Seeders\PipelineStagesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Customer $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('private');
        Mail::fake();
        $this->seed([RolesAndPermissionsSeeder::class, PipelineStagesSeeder::class]);

        $this->customer = Customer::factory()->create(['email' => 'client@example.com']);
        $this->other = Customer::factory()->create(['email' => 'altul@example.com']);
    }

    protected function login(?Customer $customer = null): string
    {
        [, $plain] = PortalToken::issue($customer ?? $this->customer);
        $this->get(route('portal.access', ['token' => $plain]))->assertRedirect(route('portal.dashboard'));

        return $plain;
    }

    protected function jpeg(string $name = 'poza.jpg'): UploadedFile
    {
        $image = imagecreatetruecolor(320, 240);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 90));
        ob_start();
        imagejpeg($image);
        $bytes = (string) ob_get_clean();

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    protected function attachment($owner, bool $visible, string $name = 'doc.jpg'): Attachment
    {
        $path = 'attachments/test/'.uniqid().'.jpg';
        Storage::disk('private')->put($path, $this->jpeg()->get());

        $file = new Attachment(['attachable_type' => $owner->getMorphClass(), 'attachable_id' => $owner->getKey(), 'disk' => 'private', 'path' => $path, 'original_name' => $name, 'mime' => 'image/jpeg', 'size' => 100, 'category' => 'photo_damage', 'uploaded_via' => 'admin']);
        $file->forceFill(['is_customer_visible' => $visible])->save();

        return $file;
    }

    // ---- access ----

    public function test_guests_are_sent_to_the_login_page_and_pages_are_never_indexed_or_cached(): void
    {
        $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));

        $response = $this->get(route('portal.login'))->assertOk();
        // The page-level policy (meta) is what the browser applies to the document; see FORMS_REBUILD.md on the header.
        $response->assertSee('<meta name="referrer" content="no-referrer">', false);
        // … and the global security-headers middleware keeps the portal's stricter header instead of overwriting it.
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get('/')->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_token_is_exchanged_for_a_session_and_the_url_is_clean(): void
    {
        [$token, $plain] = PortalToken::issue($this->customer);

        $response = $this->get(route('portal.access', ['token' => $plain]));
        $response->assertRedirect(route('portal.dashboard'));
        $this->assertStringNotContainsString($plain, (string) $response->headers->get('Location'));
        $this->assertNotNull($token->fresh()->last_used_at);
        $this->assertNotSame($plain, $token->token_hash); // only the hash is stored

        $this->get(route('portal.dashboard'))->assertOk()->assertSee('Solicitările mele')->assertDontSee($plain);
    }

    public function test_expired_revoked_and_unknown_tokens_are_refused(): void
    {
        [$expired, $expiredPlain] = PortalToken::issue($this->customer, 'portal_access', now()->subMinute());
        [$revoked, $revokedPlain] = PortalToken::issue($this->customer);
        $revoked->revoke();

        foreach ([$expiredPlain, $revokedPlain, str_repeat('a', 48)] as $plain) {
            $this->get(route('portal.access', ['token' => $plain]))->assertRedirect(route('portal.login'));
            $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
        }
    }

    public function test_revoking_the_token_ends_an_active_session_and_logout_works(): void
    {
        [$token, $plain] = PortalToken::issue($this->customer);
        $this->get(route('portal.access', ['token' => $plain]));
        $this->get(route('portal.dashboard'))->assertOk();

        $token->revoke();
        $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));

        $this->login();
        $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
        $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
    }

    public function test_session_expires_after_inactivity(): void
    {
        $this->login();
        $this->travel(31)->minutes();
        $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
    }

    public function test_access_link_request_is_enumeration_safe(): void
    {
        $known = $this->post(route('portal.link.request'), ['email' => 'client@example.com']);
        $unknown = $this->post(route('portal.link.request'), ['email' => 'nimeni@example.com']);

        $known->assertRedirect(route('portal.login'));
        $unknown->assertRedirect(route('portal.login'));
        $this->assertSame($known->getSession()->get('portal.link_requested'), $unknown->getSession()->get('portal.link_requested'));

        Mail::assertQueued(PortalAccessLinkMail::class, 1);
        Mail::assertQueued(PortalAccessLinkMail::class, fn ($mail) => $mail->hasTo('client@example.com'));
        $this->assertSame(1, PortalToken::where('customer_id', $this->customer->id)->count());
        $this->assertSame(0, PortalToken::where('customer_id', $this->other->id)->count());

        // Honeypot filled → same answer, nothing sent.
        $this->post(route('portal.link.request'), ['email' => 'altul@example.com', 'website_url' => 'x'])->assertRedirect(route('portal.login'));
        Mail::assertQueued(PortalAccessLinkMail::class, 1);
    }

    // ---- IDOR: every route with an id ----

    public function test_customer_cannot_reach_another_customers_records(): void
    {
        $lead = Lead::factory()->create(['customer_id' => $this->other->id]);
        $quote = Quote::factory()->create(['customer_id' => $this->other->id, 'lead_id' => $lead->id, 'status' => QuoteStatus::Sent]);
        $workOrder = WorkOrder::factory()->create(['customer_id' => $this->other->id]);
        $appointment = Appointment::factory()->create(['customer_id' => $this->other->id, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour()]);
        $file = $this->attachment($lead, true);

        $this->login();

        $this->get(route('portal.requests.show', ['lead' => $lead->id]))->assertNotFound();
        $this->post(route('portal.requests.upload', ['lead' => $lead->id]), ['files' => [$this->jpeg()]])->assertNotFound();
        $this->get(route('portal.quotes.show', ['quote' => $quote->id]))->assertNotFound();
        $this->get(route('portal.quotes.pdf', ['quote' => $quote->id]))->assertNotFound();
        $this->post(route('portal.quotes.accept', ['quote' => $quote->id]), ['accepted_name' => 'X', 'confirm' => '1'])->assertNotFound();
        $this->post(route('portal.quotes.reject', ['quote' => $quote->id]))->assertNotFound();
        $this->get(route('portal.work-orders.show', ['workOrder' => $workOrder->id]))->assertNotFound();
        $this->post(route('portal.appointments.reschedule', ['appointment' => $appointment->id]), ['message' => 'x'])->assertNotFound();
        $this->get(route('portal.documents.download', ['attachment' => $file->id]))->assertNotFound();

        // A message cannot be attached to someone else's request.
        $this->post(route('portal.messages.store'), ['body' => 'Salut', 'lead' => $lead->id])->assertRedirect();
        $message = Communication::where('customer_id', $this->customer->id)->firstOrFail();
        $this->assertFalse($message->related_type === $lead->getMorphClass() && (int) $message->related_id === $lead->id);

        $this->assertSame(QuoteStatus::Sent, $quote->fresh()->status);
        $this->assertSame(1, Attachment::count());
        $this->get(route('portal.dashboard'))->assertOk()->assertDontSee($lead->reference)->assertDontSee($quote->number);
    }

    public function test_drafts_and_non_visible_files_are_hidden_from_their_owner_too(): void
    {
        $lead = Lead::factory()->create(['customer_id' => $this->customer->id]);
        $draft = Quote::factory()->create(['customer_id' => $this->customer->id, 'lead_id' => $lead->id, 'status' => QuoteStatus::Draft]);
        $internal = $this->attachment($lead, false, 'intern.jpg');
        $visible = $this->attachment($lead, true, 'vizibil.jpg');

        $this->login();

        $this->get(route('portal.quotes.show', ['quote' => $draft->id]))->assertNotFound();
        $this->get(route('portal.documents.download', ['attachment' => $internal->id]))->assertNotFound();
        $this->get(route('portal.documents.download', ['attachment' => $visible->id]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('portal.documents.index'))->assertOk()->assertSee('vizibil.jpg')->assertDontSee('intern.jpg');
        $this->get(route('portal.requests.show', ['lead' => $lead->id]))->assertOk()->assertSee('vizibil.jpg')->assertDontSee('intern.jpg');
    }

    // ---- features ----

    public function test_quote_can_be_viewed_accepted_once_and_not_rejected_afterwards(): void
    {
        $lead = Lead::factory()->create(['customer_id' => $this->customer->id]);
        $quote = Quote::factory()->create(['customer_id' => $this->customer->id, 'lead_id' => $lead->id, 'status' => QuoteStatus::Sent, 'sent_at' => now()]);
        $this->login();

        $this->get(route('portal.quotes.show', ['quote' => $quote->id]))->assertOk()->assertSee($quote->number);
        $this->assertSame(QuoteStatus::Viewed, $quote->fresh()->status);

        $this->post(route('portal.quotes.accept', ['quote' => $quote->id]), ['accepted_name' => 'Client Test'])->assertSessionHasErrors('confirm');
        $this->post(route('portal.quotes.accept', ['quote' => $quote->id]), ['accepted_name' => 'Client Test', 'confirm' => '1'])->assertSessionHas('portal.success');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Accepted, $quote->status);
        $this->assertSame('Client Test', $quote->accepted_name);
        $this->assertNotNull($quote->accepted_at);

        $this->post(route('portal.quotes.reject', ['quote' => $quote->id]), ['reason' => 'm-am răzgândit'])->assertSessionHas('portal.notice');
        $this->assertSame(QuoteStatus::Accepted, $quote->fresh()->status);
    }

    public function test_quote_can_be_rejected_with_a_reason(): void
    {
        $quote = Quote::factory()->create(['customer_id' => $this->customer->id, 'status' => QuoteStatus::Sent, 'sent_at' => now()]);
        $this->login();

        $this->post(route('portal.quotes.reject', ['quote' => $quote->id]), ['reason' => 'Preț prea mare'])->assertSessionHas('portal.success');

        $this->assertSame(QuoteStatus::Rejected, $quote->fresh()->status);
        $this->assertSame('Preț prea mare', $quote->fresh()->reject_reason);
    }

    public function test_customer_can_upload_documents_to_an_open_request(): void
    {
        $lead = Lead::factory()->create(['customer_id' => $this->customer->id]);
        $this->login();

        $this->post(route('portal.requests.upload', ['lead' => $lead->id]), ['files' => [$this->jpeg('extra.jpg')]])->assertSessionHas('portal.success');

        $file = Attachment::firstOrFail();
        $this->assertSame('portal', $file->uploaded_via->value);
        $this->assertSame('private', $file->disk);
        $this->assertTrue((bool) $file->is_customer_visible);
        Storage::disk('private')->assertExists($file->path);

        // Rejected type.
        $this->post(route('portal.requests.upload', ['lead' => $lead->id]), ['files' => [UploadedFile::fake()->createWithContent('x.php', '<?php ?>')]])->assertSessionHasErrors('files');
        $this->assertSame(1, Attachment::count());

        // Closed request: no more uploads.
        $lead->forceFill(['closed_at' => now()])->save();
        $this->post(route('portal.requests.upload', ['lead' => $lead->id]), ['files' => [$this->jpeg('tarziu.jpg')]])->assertForbidden();
    }

    public function test_messages_both_ways_use_the_portal_channel_and_emails_carry_no_body(): void
    {
        $this->login();

        $this->post(route('portal.messages.store'), ['body' => 'Bună ziua, când pot veni?'])->assertSessionHas('portal.success');
        $incoming = Communication::firstOrFail();
        $this->assertSame('portal', $incoming->channel->value);
        $this->assertSame('in', $incoming->direction->value);

        app(PortalMessenger::class)->sendToCustomer($this->customer, 'Răspuns CONFIDENȚIAL-XYZ de la service.');

        Mail::assertQueued(PortalMessageNotificationMail::class, function (PortalMessageNotificationMail $mail) {
            return $mail->hasTo('client@example.com') && ! str_contains($mail->render(), 'CONFIDENȚIAL-XYZ');
        });

        $this->get(route('portal.messages.index'))->assertOk()->assertSee('când pot veni?')->assertSee('CONFIDENȚIAL-XYZ');
        $this->post(route('portal.messages.store'), ['body' => ''])->assertSessionHasErrors('body');
    }

    public function test_reschedule_request_becomes_a_message_and_leaves_the_appointment_unchanged(): void
    {
        $appointment = Appointment::factory()->create(['customer_id' => $this->customer->id, 'starts_at' => now()->addDays(5)->setTime(10, 0), 'ends_at' => now()->addDays(5)->setTime(11, 0), 'status' => 'confirmed']);
        $start = $appointment->starts_at->copy();
        $this->login();

        $this->get(route('portal.appointments.index'))->assertOk()->assertSee($start->format('d.m.Y'));
        $this->post(route('portal.appointments.reschedule', ['appointment' => $appointment->id]), ['message' => 'Pot doar după-amiază.', 'preferred_date' => now()->addDays(8)->format('Y-m-d')])->assertSessionHas('portal.success');

        $this->assertTrue($start->equalTo($appointment->fresh()->starts_at));
        $this->assertSame('confirmed', $appointment->fresh()->status->value);
        $this->assertStringContainsString('Pot doar după-amiază.', Communication::firstOrFail()->body);
    }

    public function test_work_order_page_shows_only_customer_visible_information(): void
    {
        $workOrder = WorkOrder::factory()->create(['customer_id' => $this->customer->id, 'customer_visible_notes' => 'Piesa a sosit.', 'internal_notes' => 'NOTĂ-INTERNĂ-SECRETĂ']);
        $this->attachment($workOrder, false, 'intern-atelier.jpg');
        $this->attachment($workOrder, true, 'dupa-reparatie.jpg');
        $this->login();

        $this->get(route('portal.work-orders.show', ['workOrder' => $workOrder->id]))->assertOk()
            ->assertSee($workOrder->number)->assertSee('Piesa a sosit.')->assertSee('dupa-reparatie.jpg')
            ->assertDontSee('NOTĂ-INTERNĂ-SECRETĂ')->assertDontSee('intern-atelier.jpg');
    }

    public function test_gdpr_self_service_registers_a_request(): void
    {
        $this->login();

        $this->get(route('portal.privacy.index'))->assertOk()->assertSee('client@example.com');
        $this->post(route('portal.privacy.store'), ['type' => 'export'])->assertRedirect(route('portal.privacy.index'));
        $this->post(route('portal.privacy.store'), ['type' => 'altceva'])->assertSessionHasErrors('type');

        $request = GdprRequest::firstOrFail();
        $this->assertSame('client@example.com', $request->email);
        $this->assertSame($this->customer->id, $request->customer_id);
    }

    public function test_expired_tokens_are_purged_by_the_scheduled_command(): void
    {
        PortalToken::issue($this->customer, 'portal_access', now()->subDays(40));
        [$valid] = PortalToken::issue($this->customer);

        $this->artisan('portal:purge-tokens')->assertSuccessful();

        $this->assertSame([$valid->id], PortalToken::pluck('id')->all());
    }

    public function test_signed_in_browsing_has_its_own_limit_per_session_while_access_attempts_stay_limited_per_ip(): void
    {
        config(['platform.security.rate.portal' => 3, 'platform.security.rate.portal_session' => 6]);

        // Two customers behind the same address (same test IP): each one has a separate browsing budget.
        $this->login($this->other); // per-IP budget: 1 of 3
        for ($i = 0; $i < 6; $i++) {
            $this->get('/portal')->assertOk();
        }
        $this->get('/portal')->assertStatus(429);

        $this->flushSession();
        $this->login(); // per-IP budget: 2 of 3
        for ($i = 0; $i < 6; $i++) {
            $this->get('/portal/programari')->assertOk();
        }
        $this->get('/portal/programari')->assertStatus(429);

        // Token exchange stays on the strict per-IP limit even for a signed-in session…
        $this->get('/portal/acces/'.str_repeat('a', 40))->assertRedirect(); // 3 of 3
        $this->get('/portal/acces/'.str_repeat('b', 40))->assertStatus(429);

        // …and so do anonymous requests.
        $this->flushSession();
        $this->get('/portal/autentificare')->assertStatus(429);
    }
}
