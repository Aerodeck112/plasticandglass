<?php

namespace Tests\Feature\Crm;

use App\Enums\QuoteStatus;
use App\Filament\Resources\Crm\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Crm\Quotes\Pages\EditQuote;
use App\Filament\Resources\Crm\Quotes\Pages\ListQuotes;
use App\Filament\Resources\Crm\Quotes\Pages\ViewQuote;
use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Mail\Crm\QuoteMail;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\WorkOrder;
use App\Services\Crm\QuoteService;
use App\Support\Settings;
use DomainException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class QuotesTest extends CrmTestCase
{
    /** @param array<int, array<string, mixed>> $items */
    protected function quote(array $attributes = [], array $items = [['description' => 'Înlocuire parbriz', 'quantity' => 1, 'unit_price' => 1000]]): Quote
    {
        $quote = Quote::factory()->create($attributes + ['customer_id' => Customer::factory()->create(['email' => 'client@example.test'])->id]);

        foreach ($items as $item) {
            QuoteItem::factory()->create($item + ['quote_id' => $quote->id]);
        }

        return app(QuoteService::class)->recalculate($quote);
    }

    /** Sends the quote and returns the plain public token. */
    protected function sendAndGetToken(Quote $quote): string
    {
        $url = app(QuoteService::class)->send($quote, null, $this->manager);

        return basename(parse_url($url, PHP_URL_PATH));
    }

    public function test_quotes_list_renders_and_is_forbidden_without_permission(): void
    {
        $quote = $this->quote();

        $this->asManager();
        Livewire::test(ListQuotes::class)->assertCanSeeTableRecords([$quote]);

        $this->asLimited();
        Livewire::test(ListQuotes::class)->assertForbidden();
        Livewire::test(CreateQuote::class)->assertForbidden();
    }

    public function test_totals_are_calculated_with_line_discount_global_discount_and_mixed_vat(): void
    {
        $quote = $this->quote(['vat_rate' => '21.00', 'discount_total' => '50.00'], [
            ['description' => 'Manoperă', 'quantity' => 2, 'unit_price' => 100, 'discount_percent' => 10],   // 180.00
            ['description' => 'Material', 'quantity' => 1, 'unit_price' => 320, 'vat_rate' => '11.00'],      // 320.00
        ]);

        // subtotal 500.00; global discount 50 allocated 18 / 32 → taxable 162 @21% = 34.02, 288 @11% = 31.68
        $this->assertSame('500.00', $quote->subtotal);
        $this->assertSame('50.00', $quote->discount_total);
        $this->assertSame('65.70', $quote->vat_total);
        $this->assertSame('515.70', $quote->total);
    }

    public function test_a_quote_is_created_through_the_builder_with_live_totals(): void
    {
        app(Settings::class)->set('company.vat_rate', 21);
        $customer = Customer::factory()->create();
        $this->asManager();

        Livewire::test(CreateQuote::class)
            ->assertFormSet(['vat_rate' => '21'])
            ->fillForm([
                'title' => 'Parbriz + montaj',
                'customer_id' => $customer->id,
                'items' => [
                    ['type' => 'material', 'description' => 'Parbriz', 'quantity' => 1, 'unit_price' => 800, 'discount_percent' => 0],
                    ['type' => 'labor', 'description' => 'Montaj', 'quantity' => 2, 'unit_price' => 100, 'discount_percent' => 10],
                ],
            ])
            ->assertSee('1.185,80') // 980 + 21% = 1185.80
            ->call('create')
            ->assertHasNoFormErrors();

        $quote = Quote::query()->where('title', 'Parbriz + montaj')->firstOrFail();
        $this->assertSame(2, $quote->items()->count());
        $this->assertSame('980.00', $quote->subtotal);
        $this->assertSame('205.80', $quote->vat_total);
        $this->assertSame('1185.80', $quote->total);
        $this->assertSame(QuoteStatus::Draft, $quote->status);
        $this->assertSame($this->manager->id, $quote->created_by);
    }

    public function test_without_a_configured_vat_rate_a_warning_is_shown_and_the_rate_is_required(): void
    {
        $this->assertNull(settings('company.vat_rate'));
        $this->asManager();

        Livewire::test(CreateQuote::class)
            ->assertSee('cota de TVA implicită a companiei nu este configurată')
            ->assertFormSet(['vat_rate' => null])
            ->fillForm(['title' => 'Fără TVA ales', 'items' => [['type' => 'service', 'description' => 'Polish', 'quantity' => 1, 'unit_price' => 100]]])
            ->assertSee('alegeți cota de TVA pentru a calcula totalul')
            ->call('create')
            ->assertHasFormErrors(['vat_rate' => 'required']);

        $this->assertDatabaseMissing('quotes', ['title' => 'Fără TVA ales']);
    }

    public function test_a_quote_without_vat_rate_cannot_be_sent(): void
    {
        $quote = $this->quote(['vat_rate' => null]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(__('crm.quotes.errors.no_vat_rate'));
        app(QuoteService::class)->send($quote, null, $this->manager);
    }

    public function test_discount_above_the_threshold_requires_the_approval_permission(): void
    {
        app(Settings::class)->set('crm.max_discount_percent', 10);
        $form = [
            'title' => 'Discount mare', 'vat_rate' => 21,
            'items' => [['type' => 'service', 'description' => 'Polish', 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 25]],
        ];

        // reception: quotes.create but no quotes.approve_discount
        $this->actingAs($this->userWithRole('reception'));
        Livewire::test(CreateQuote::class)->fillForm($form)->call('create')->assertNotified('Discountul necesită aprobare');
        $this->assertDatabaseMissing('quotes', ['title' => 'Discount mare']);

        // within the threshold it is fine
        $ok = $form;
        $ok['title'] = 'Discount mic';
        $ok['items'][0]['discount_percent'] = 10;
        Livewire::test(CreateQuote::class)->fillForm($ok)->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('quotes', ['title' => 'Discount mic']);

        // the manager holds quotes.approve_discount → saved and audited
        $this->asManager();
        Livewire::test(CreateQuote::class)->fillForm($form)->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('quotes', ['title' => 'Discount mare']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.discount_approved']);
    }

    public function test_global_discount_counts_towards_the_threshold_and_blocks_sending(): void
    {
        app(Settings::class)->set('crm.max_discount_percent', 10);
        $quote = $this->quote(['discount_total' => '300.00']); // 30% of 1000
        $reception = $this->userWithRole('reception');

        $this->assertTrue(QuoteService::discountNeedsApproval($quote->items, $quote->discount_total));

        try {
            app(QuoteService::class)->send($quote, null, $reception);
            $this->fail('Sending should require discount approval.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('10', $e->getMessage());
        }
        Mail::assertNothingQueued();
        $this->assertSame(QuoteStatus::Draft, $quote->refresh()->status);
    }

    public function test_pdf_is_generated_with_diacritics_font_and_stored_privately(): void
    {
        $quote = $this->quote(['title' => 'Ofertă înlocuire parbriz – șofer']);

        $attachment = app(QuoteService::class)->generatePdf($quote, $this->manager);

        $this->assertSame('quote_pdf', $attachment->category instanceof \BackedEnum ? $attachment->category->value : $attachment->category);
        $this->assertSame('private', $attachment->disk);
        Storage::disk('private')->assertExists($attachment->path);
        $pdf = Storage::disk('private')->get($attachment->path);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('DejaVu', $pdf);
        $this->assertSame('quote', $attachment->attachable_type);
    }

    public function test_pdf_download_route_is_authorised(): void
    {
        $quote = $this->quote();

        $this->get(route('crm.quotes.pdf', $quote))->assertRedirect();
        $this->asLimited()->get(route('crm.quotes.pdf', $quote))->assertForbidden();

        $response = $this->asManager()->get(route('crm.quotes.pdf', $quote));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_sending_queues_the_mail_with_pdf_snapshots_the_version_and_moves_the_lead(): void
    {
        $lead = Lead::factory()->create();
        $quote = $this->quote(['lead_id' => $lead->id]);
        $this->asManager();

        Livewire::test(ViewQuote::class, ['record' => $quote->getKey()])
            ->callAction('send', ['email' => 'client@example.test', 'message' => 'Vă mulțumim!'])
            ->assertHasNoActionErrors()->assertNotified('Oferta a fost pusă în coada de trimitere.');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Sent, $quote->status);
        $this->assertNotNull($quote->sent_at);
        $this->assertSame(64, strlen((string) $quote->public_token_hash));
        $this->assertSame(1, $quote->versions()->count());
        $this->assertSame('quote_sent', $lead->refresh()->stage->key);
        $this->assertSame(1, Attachment::query()->where('attachable_type', 'quote')->where('category', 'quote_pdf')->count());
        $this->assertDatabaseHas('communications', ['related_type' => 'quote', 'related_id' => $quote->id, 'channel' => 'email']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.sent']);

        Mail::assertQueued(QuoteMail::class, function (QuoteMail $mail): bool {
            return $mail->hasTo('client@example.test') && str_contains($mail->render(), '/oferta/') && count($mail->attachments()) === 1;
        });
    }

    public function test_send_action_is_hidden_without_the_send_permission(): void
    {
        $quote = $this->quote();

        // b2b-agent: quotes view/create/update but not quotes.send
        $this->actingAs($this->userWithRole('b2b-agent'));
        Livewire::test(ViewQuote::class, ['record' => $quote->getKey()])->assertActionHidden('send')->assertActionVisible('pdf');

        $this->asLimited();
        Livewire::test(ViewQuote::class, ['record' => $quote->getKey()])->assertForbidden();
    }

    public function test_editing_a_sent_quote_creates_a_new_version_and_keeps_the_old_snapshot(): void
    {
        $quote = $this->quote();
        $this->sendAndGetToken($quote);
        $this->assertSame(1, $quote->refresh()->version);
        $this->asManager();

        Livewire::test(EditQuote::class, ['record' => $quote->getKey()])
            ->assertSee('salvarea creează o versiune nouă')
            ->fillForm(['title' => 'Ofertă revizuită', 'discount_total' => 100])
            ->call('save')->assertHasNoFormErrors();

        $quote->refresh();
        $this->assertSame(2, $quote->version);
        $this->assertSame('1089.00', $quote->total); // (1000 - 100) * 1.21
        $this->assertSame([1, 2], $quote->versions()->orderBy('version')->pluck('version')->all());

        $first = $quote->versions()->where('version', 1)->firstOrFail();
        $this->assertEquals(1210.00, (float) data_get($first->snapshot, 'quote.total', data_get($first->snapshot, 'total')));
    }

    public function test_editing_a_draft_does_not_bump_the_version(): void
    {
        $quote = $this->quote();
        $this->asManager();

        Livewire::test(EditQuote::class, ['record' => $quote->getKey()])->fillForm(['title' => 'Alt titlu'])->call('save')->assertHasNoFormErrors();

        $this->assertSame(1, $quote->refresh()->version);
        $this->assertSame(0, $quote->versions()->count());
    }

    public function test_public_page_shows_the_quote_and_marks_it_viewed(): void
    {
        $quote = $this->quote(['title' => 'Ofertă publică']);
        $token = $this->sendAndGetToken($quote);

        $this->get('/oferta/'.$token)->assertOk()
            ->assertSee($quote->number)->assertSee('Înlocuire parbriz')->assertSee('1.210,00')
            ->assertHeader('X-Robots-Tag');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Viewed, $quote->status);
        $this->assertNotNull($quote->viewed_at);
    }

    public function test_public_page_returns_404_for_wrong_tokens_and_drafts(): void
    {
        $quote = $this->quote();
        $token = $this->sendAndGetToken($quote);

        $this->get('/oferta/'.str_repeat('a', 64))->assertNotFound();
        $this->get('/oferta/short')->assertNotFound();
        $this->post('/oferta/'.str_repeat('b', 64).'/accept', ['accepted_name' => 'Ion Pop', 'confirm' => '1'])->assertNotFound();

        // a resent quote invalidates the previous link
        $newToken = $this->sendAndGetToken($quote->refresh());
        $this->get('/oferta/'.$token)->assertNotFound();
        $this->get('/oferta/'.$newToken)->assertOk();

        // draft quotes are never public, even with a token
        $draft = $this->quote();
        $draftToken = $draft->issuePublicToken();
        $this->get('/oferta/'.$draftToken)->assertNotFound();
    }

    public function test_customer_accepts_the_quote_online(): void
    {
        $lead = Lead::factory()->create(['assigned_to' => $this->manager->id]);
        $quote = $this->quote(['lead_id' => $lead->id]);
        $token = $this->sendAndGetToken($quote);

        $this->post("/oferta/{$token}/accept", ['accepted_name' => 'I', 'confirm' => '1'])->assertSessionHasErrors(['accepted_name']);
        $this->post("/oferta/{$token}/accept", ['accepted_name' => 'Ion Popescu'])->assertSessionHasErrors(['confirm']);
        $this->assertSame(QuoteStatus::Sent, $quote->refresh()->status);

        $this->post("/oferta/{$token}/accept", ['accepted_name' => 'Ion Popescu', 'confirm' => '1'])
            ->assertRedirect('/oferta/'.$token)->assertSessionHas('crm_quote_success');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Accepted, $quote->status);
        $this->assertSame('Ion Popescu', $quote->accepted_name);
        $this->assertNotNull($quote->accepted_at);
        $this->assertNotNull($quote->accepted_ip);
        $this->assertSame('quote_accepted', $lead->refresh()->stage->key);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.accepted_online']);
        $this->assertTrue($this->manager->notifications()->get()->contains(
            fn ($n): bool => str_contains(json_encode($n->data, JSON_UNESCAPED_UNICODE), $quote->number)), 'the lead owner is notified about the acceptance');
    }

    public function test_double_accept_is_idempotent_and_reject_after_accept_is_refused(): void
    {
        $quote = $this->quote();
        $token = $this->sendAndGetToken($quote);
        $payload = ['accepted_name' => 'Ion Popescu', 'confirm' => '1'];

        $this->post("/oferta/{$token}/accept", $payload)->assertSessionHas('crm_quote_success');
        $acceptedAt = $quote->refresh()->accepted_at;

        $this->travel(5)->minutes();
        $this->post("/oferta/{$token}/accept", ['accepted_name' => 'Altcineva Nume', 'confirm' => '1'])->assertSessionHas('crm_quote_warning');
        $this->post("/oferta/{$token}/refuz", ['reject_reason' => 'm-am răzgândit'])->assertSessionHas('crm_quote_warning');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Accepted, $quote->status);
        $this->assertSame('Ion Popescu', $quote->accepted_name);
        $this->assertTrue($acceptedAt->equalTo($quote->accepted_at));
        $this->assertSame(1, \App\Models\AuditLog::query()->where('action', 'quote.accepted_online')->count());

        $this->get('/oferta/'.$token)->assertOk()->assertDontSee('name="accepted_name"', false);
    }

    public function test_an_expired_quote_cannot_be_accepted(): void
    {
        $quote = $this->quote(['valid_until' => now()->addDay()->toDateString()]);
        $token = $this->sendAndGetToken($quote);

        $this->travel(3)->days();

        $this->get('/oferta/'.$token)->assertOk()->assertDontSee('name="accepted_name"', false);
        $this->post("/oferta/{$token}/accept", ['accepted_name' => 'Ion Popescu', 'confirm' => '1'])->assertSessionHas('crm_quote_warning');
        $this->assertNotSame(QuoteStatus::Accepted, $quote->refresh()->status);
        $this->assertNull($quote->accepted_at);
    }

    public function test_customer_can_reject_the_quote_with_a_reason(): void
    {
        $quote = $this->quote();
        $token = $this->sendAndGetToken($quote);

        $this->post("/oferta/{$token}/refuz", ['reject_reason' => 'Preț prea mare'])->assertSessionHas('crm_quote_success');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Rejected, $quote->status);
        $this->assertSame('Preț prea mare', $quote->reject_reason);
    }

    public function test_the_expire_command_marks_overdue_sent_quotes_only(): void
    {
        $overdue = $this->quote(['valid_until' => now()->addDay()->toDateString()]);
        $this->sendAndGetToken($overdue);
        $valid = $this->quote(['valid_until' => now()->addDays(20)->toDateString()]);
        $this->sendAndGetToken($valid);
        $draft = $this->quote(['valid_until' => now()->addDay()->toDateString()]);

        $this->travel(3)->days();
        $this->artisan('crm:expire-quotes')->assertSuccessful();

        $this->assertSame(QuoteStatus::Expired, $overdue->refresh()->status);
        $this->assertSame(QuoteStatus::Sent, $valid->refresh()->status);
        $this->assertSame(QuoteStatus::Draft, $draft->refresh()->status);
        $this->assertDatabaseHas('cron_runs', ['command' => 'crm:expire-quotes']);
    }

    public function test_an_accepted_quote_is_converted_to_a_work_order_once(): void
    {
        $lead = Lead::factory()->create();
        $quote = $this->quote(['lead_id' => $lead->id], [
            ['description' => 'Manoperă montaj', 'type' => 'labor', 'quantity' => 2, 'unit_price' => 100, 'discount_percent' => 10],
            ['description' => 'Parbriz', 'type' => 'material', 'quantity' => 1, 'unit_price' => 800],
        ]);
        $token = $this->sendAndGetToken($quote);
        $this->post("/oferta/{$token}/accept", ['accepted_name' => 'Ion Popescu', 'confirm' => '1']);
        $this->asManager();

        Livewire::test(ViewQuote::class, ['record' => $quote->getKey()])->callAction('convertToWorkOrder');

        $order = WorkOrder::query()->where('quote_id', $quote->id)->firstOrFail();
        $this->assertSame($quote->customer_id, $order->customer_id);
        $this->assertSame($lead->id, $order->lead_id);
        $this->assertSame(2, $order->items()->count());
        $this->assertEquals(90.00, (float) $order->items()->where('description', 'Manoperă montaj')->value('unit_price'));
        $this->assertSame('in_progress', $lead->refresh()->stage->key);

        // converting again returns the same work order
        $again = app(QuoteService::class)->convertToWorkOrder($quote->refresh(), $this->manager);
        $this->assertTrue($again->is($order));
        $this->assertSame(1, WorkOrder::query()->where('quote_id', $quote->id)->count());
    }

    public function test_only_accepted_quotes_can_be_converted_and_closed_quotes_are_immutable(): void
    {
        $quote = $this->quote();
        $this->asManager();

        Livewire::test(ViewQuote::class, ['record' => $quote->getKey()])->assertActionHidden('convertToWorkOrder');

        try {
            app(QuoteService::class)->convertToWorkOrder($quote, $this->manager);
            $this->fail('A draft quote must not be convertible.');
        } catch (DomainException) {
            $this->assertSame(0, WorkOrder::query()->count());
        }

        $quote->forceFill(['status' => QuoteStatus::Accepted, 'accepted_at' => now()])->save();
        $this->assertFalse(QuoteResource::canEdit($quote));
        Livewire::test(EditQuote::class, ['record' => $quote->getKey()])->assertForbidden();
    }

    public function test_global_search_finds_quotes_by_number(): void
    {
        $quote = $this->quote();
        $this->asManager();

        $this->assertCount(1, QuoteResource::getGlobalSearchResults($quote->number));
    }
}
