<?php

namespace Tests\Feature\Forms;

use App\Enums\ConsentType;
use App\Enums\FormSubmissionStatus;
use App\Events\LeadCreated;
use App\Mail\Forms\LeadConfirmationMail;
use App\Mail\Forms\NewLeadNotificationMail;
use App\Models\Attachment;
use App\Models\Communication;
use App\Models\ConsentLog;
use App\Models\Customer;
use App\Models\EmailContact;
use App\Models\FormSubmission;
use App\Models\Lead;
use App\Models\Note;
use App\Models\PipelineStage;
use App\Models\Vehicle;
use App\Services\Forms\FormCatalog;
use App\Services\Forms\Spam\SpamGuard;
use App\Support\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class QuoteFormTest extends FormsTestCase
{
    protected function submit(array $overrides = [], bool $withDoc = true)
    {
        $payload = $this->quotePayload($overrides);

        if ($withDoc && ! array_key_exists('car_doc', $overrides)) {
            $payload['car_doc'] = [$this->jpeg('talon.jpg')];
        }

        return $this->post(route('forms.submit', ['form' => FormCatalog::QUOTE]), $payload);
    }

    public function test_pages_render_with_all_legacy_fields(): void
    {
        $this->get(route('forms.quote'))->assertOk()
            ->assertSee('Solicitare deviz – Service Auto')
            ->assertSee('Ce serviciu solicitați?')
            ->assertSee('Încarcă talon / carte auto')
            ->assertSee('name="car_plate"', false)
            ->assertSee('name="website_url"', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('forms.claim'))->assertOk()->assertSee('Ai dosar de daună deschis?');
        $this->get(route('forms.appointment'))->assertOk()->assertSee('Data preferată');
    }

    public function test_required_fields_are_validated_with_romanian_messages(): void
    {
        $response = $this->post(route('forms.submit', ['form' => FormCatalog::QUOTE]), $this->guard(FormCatalog::QUOTE));

        $response->assertSessionHasErrorsIn('form_cerere-oferta', ['services', 'car_doc', 'car_plate', 'request_desc', 'last_name', 'first_name', 'email', 'gdpr']);
        $this->assertSame(0, Lead::count());
        $this->assertSame(0, FormSubmission::count());
    }

    public function test_formats_are_validated(): void
    {
        $response = $this->submit([
            'vin' => 'WVWZZZ1JZXW00000O', // contains O
            'email' => 'not-an-email',
            'car_year' => '1900',
            'car_plate' => '!!',
            'contact_method' => 'Telefon',
            'phone' => '',
            'services' => ['Nu există'],
        ]);

        $response->assertSessionHasErrorsIn('form_cerere-oferta', ['vin', 'email', 'car_year', 'car_plate', 'phone', 'services.0']);
        $this->assertSame(0, Lead::count());
    }

    public function test_valid_submission_creates_all_records_and_queues_emails(): void
    {
        Mail::fake();
        Event::fake([LeadCreated::class]);
        app(Settings::class)->set('mail.notifications_to', 'birou@example.com');

        $response = $this->submit(['car_make' => 'Volkswagen', 'car_model' => 'Golf', 'car_year' => '2018', 'photos' => [$this->jpeg('a.jpg'), $this->pdf('deviz.pdf')]]);

        $response->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));

        $submission = FormSubmission::firstOrFail();
        $lead = Lead::firstOrFail();
        $customer = Customer::firstOrFail();
        $vehicle = Vehicle::firstOrFail();

        $this->assertMatchesRegularExpression('/^PG-C-\d{4}-\d{6}$/', $submission->reference);
        $this->assertMatchesRegularExpression('/^PG-L-\d{4}-\d{6}$/', $lead->reference);
        $this->assertSame($lead->id, $submission->lead_id);
        $this->assertSame('quote', $lead->type->value);
        $this->assertSame($customer->id, $lead->customer_id);
        $this->assertSame($vehicle->id, $lead->vehicle_id);
        $this->assertSame('ion.popescu@example.com', $customer->email);
        $this->assertSame('+40721234567', $customer->phone);
        $this->assertSame('B123ABC', $vehicle->plate);
        $this->assertSame('WVWZZZ1JZXW000001', $vehicle->vin);
        $this->assertSame(2018, (int) $vehicle->year);

        $files = Attachment::all();
        $this->assertCount(3, $files);
        $this->assertSame(1, $files->filter(fn (Attachment $f) => (is_object($f->category) ? $f->category->value : $f->category) === 'registration')->count());

        foreach ($files as $file) {
            $this->assertSame('private', $file->disk);
            $this->assertSame('form', $file->uploaded_via->value);
            $this->assertFalse((bool) $file->is_customer_visible);
            Storage::disk('private')->assertExists($file->path);
        }

        $this->assertSame(1, ConsentLog::where('type', ConsentType::ProcessingNotice->value)->count());
        $this->assertSame(0, ConsentLog::where('type', ConsentType::Marketing->value)->where('granted', true)->count());
        $this->assertSame(0, EmailContact::count());

        Event::assertDispatched(LeadCreated::class, fn (LeadCreated $event) => $event->lead->is($lead));
        Mail::assertQueued(LeadConfirmationMail::class, fn ($mail) => $mail->hasTo('ion.popescu@example.com'));
        Mail::assertQueued(NewLeadNotificationMail::class, fn ($mail) => $mail->hasTo('birou@example.com'));

        $this->get(route('forms.thanks'))->assertOk()
            ->assertSee($submission->reference)
            ->assertSee('data-pg-track', false)
            ->assertDontSee('ion.popescu@example.com');
        // The tracking payload is offered once only.
        $this->get(route('forms.thanks'))->assertOk()->assertDontSee('data-pg-track=', false);
    }

    public function test_marketing_consent_is_separate_and_creates_a_subscribed_contact(): void
    {
        $this->submit(['marketing' => '1'])->assertRedirect(route('forms.thanks'));

        $this->assertSame(1, ConsentLog::where('type', ConsentType::Marketing->value)->where('granted', true)->count());
        $contact = EmailContact::firstOrFail();
        $this->assertSame('ion.popescu@example.com', $contact->email);
        $this->assertSame('consent', is_object($contact->consent_basis) ? $contact->consent_basis->value : $contact->consent_basis);
        $this->assertSame('subscribed', is_object($contact->status) ? $contact->status->value : $contact->status);
    }

    public function test_existing_customer_is_reused_and_never_overwritten(): void
    {
        $customer = Customer::factory()->create(['email' => 'ion.popescu@example.com', 'first_name' => 'Ionel', 'last_name' => 'Popescu', 'phone' => '+40799999999']);

        $this->submit(['car_plate' => 'CJ 10 AAA'])->assertRedirect(route('forms.thanks'));

        $this->assertSame(1, Customer::count());
        $customer->refresh();
        $this->assertSame('Ionel', $customer->first_name);
        $this->assertSame('+40799999999', $customer->phone);
        $this->assertSame($customer->id, Lead::firstOrFail()->customer_id);
        $this->assertTrue(Communication::where('customer_id', $customer->id)->where('channel', 'system')->exists());
    }

    public function test_open_lead_for_the_same_plate_blocks_and_is_logged_as_archived(): void
    {
        $this->submit()->assertRedirect(route('forms.thanks'));
        $first = Lead::firstOrFail();

        $response = $this->submit(['email' => 'altcineva@example.com', 'phone' => '0731 111 222']);

        $response->assertSessionHasErrorsIn('form_cerere-oferta', ['car_plate']);
        $response->assertSessionHas('forms.notice.type', 'duplicate_plate');
        $this->assertSame(1, Lead::count());
        $archived = FormSubmission::where('status', FormSubmissionStatus::Archived->value)->firstOrFail();
        $this->assertSame($first->id, $archived->lead_id); // linked to the existing request so staff can see the attempt
        $this->assertTrue(Note::where('notable_id', $first->id)->where('body', 'like', '%'.$first->reference.'%')->exists());

        $this->postJson(route('forms.plate-check', ['form' => FormCatalog::QUOTE]), ['plate' => 'b-123-abc'])->assertOk()->assertExactJson(['duplicate' => true]);
        $this->postJson(route('forms.plate-check', ['form' => FormCatalog::QUOTE]), ['plate' => 'B 999 ZZZ'])->assertOk()->assertExactJson(['duplicate' => false]);
    }

    public function test_closed_or_old_leads_do_not_block_but_are_flagged(): void
    {
        $this->submit()->assertRedirect(route('forms.thanks'));
        $first = Lead::firstOrFail();
        $won = PipelineStage::query()->where('is_won', true)->firstOrFail();
        $first->forceFill(['pipeline_stage_id' => $won->id, 'closed_at' => now()])->save();

        $this->submit()->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));

        $this->assertSame(2, Lead::count());
        $second = Lead::latest('id')->firstOrFail();
        $this->assertTrue(Note::where('notable_id', $second->id)->where('body', 'like', '%'.$first->reference.'%')->exists());

        // Outside the look-back window nothing blocks either.
        Lead::query()->update(['closed_at' => null, 'pipeline_stage_id' => PipelineStage::query()->where('is_won', false)->where('is_lost', false)->orderBy('sort_order')->value('id'), 'created_at' => now()->subDays(45)]);
        $this->submit()->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));
        $this->assertSame(3, Lead::count());
    }

    public function test_block_switch_off_creates_the_lead_with_a_duplicate_flag(): void
    {
        $this->submit()->assertRedirect(route('forms.thanks'));
        app(Settings::class)->set('forms.block_duplicate_plate', false);

        $this->submit()->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));

        $this->assertSame(2, Lead::count());
        $this->assertTrue(Note::where('notable_id', Lead::latest('id')->value('id'))->where('is_pinned', true)->exists());
        $this->postJson(route('forms.plate-check', ['form' => FormCatalog::QUOTE]), ['plate' => 'B123ABC'])->assertExactJson(['duplicate' => false]);
    }

    public function test_honeypot_and_too_fast_submissions_are_stored_as_spam_without_a_lead(): void
    {
        Mail::fake();

        $this->submit([SpamGuard::HONEYPOT => 'http://spam.example'])->assertRedirect(route('forms.thanks'));
        $this->submit(array_merge($this->guard(FormCatalog::QUOTE, 0), ['email' => 'rapid@example.com', 'car_plate' => 'B 77 RPD']))->assertRedirect(route('forms.thanks'));
        $this->submit([SpamGuard::TOKEN => 'forged.token', 'email' => 'fals@example.com', 'car_plate' => 'B 78 RPD'])->assertRedirect(route('forms.thanks'));

        $this->assertSame(0, Lead::count());
        $this->assertSame(0, Customer::count());
        $this->assertSame(3, FormSubmission::where('status', FormSubmissionStatus::Spam->value)->count());
        $this->assertGreaterThanOrEqual(60, FormSubmission::min('spam_score'));
        Mail::assertNothingQueued();
        // Same success page as a real submission.
        $this->get(route('forms.thanks'))->assertOk();
    }

    public function test_double_submit_of_the_same_form_creates_one_lead(): void
    {
        $payload = $this->quotePayload();

        $this->post(route('forms.submit', ['form' => FormCatalog::QUOTE]), $payload + ['car_doc' => [$this->jpeg('talon.jpg')]])->assertRedirect(route('forms.thanks'));
        $reference = FormSubmission::firstOrFail()->reference;
        $this->post(route('forms.submit', ['form' => FormCatalog::QUOTE]), $payload + ['car_doc' => [$this->jpeg('talon.jpg')]])->assertRedirect(route('forms.thanks'));

        $this->assertSame(1, Lead::count());
        $this->assertSame(1, FormSubmission::count());
        $this->get(route('forms.thanks'))->assertSee($reference);
    }

    public function test_inactive_form_is_not_served(): void
    {
        \App\Models\FormDefinition::where('key', FormCatalog::QUOTE)->update(['is_active' => false]);

        $this->get(route('forms.quote'))->assertNotFound();
        $this->submit()->assertNotFound();
    }
}
