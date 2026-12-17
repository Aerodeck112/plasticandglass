<?php

namespace Tests\Feature\Core;

use App\Enums\ConsentBasis;
use App\Enums\ContactEligibility;
use App\Enums\EmailCampaignStatus;
use App\Enums\EmailContactStatus;
use App\Enums\LeadType;
use App\Enums\PostStatus;
use App\Enums\Priority;
use App\Enums\ProspectStatus;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Models\AiConversation;
use App\Models\Attachment;
use App\Models\Banner;
use App\Models\Communication;
use App\Models\Customer;
use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailSend;
use App\Models\EmailSuppression;
use App\Models\GdprRequest;
use App\Models\Lead;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PipelineStage;
use App\Models\PortalToken;
use App\Models\Post;
use App\Models\Prospect;
use App\Models\Quote;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\Task;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Support\Tokens;
use Database\Seeders\PipelineStagesSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModelBehaviourTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_display_name(): void
    {
        $this->assertSame('Ion Popescu', Customer::factory()->make(['first_name' => 'Ion', 'last_name' => 'Popescu'])->display_name);
        $this->assertSame('Firma Test SRL', Customer::factory()->company()->make(['company_name' => 'Firma Test SRL'])->display_name);
        $this->assertSame('a@example.test', Customer::factory()->make(['first_name' => null, 'last_name' => null, 'email' => 'A@Example.test'])->display_name);

        $customer = Customer::factory()->create(['email' => ' Mixed@Example.TEST ', 'phone' => '0711111111']);
        $this->assertSame('mixed@example.test', $customer->email);
        $this->assertArrayHasKey('display_name', $customer->toArray());
        $this->assertTrue(Customer::findByContact('MIXED@example.test', null)->is($customer));
        $this->assertTrue(Customer::findByContact(null, '0711111111')->is($customer));
        $this->assertNull(Customer::findByContact(null, null));
        $this->assertNull(Customer::findByContact('nobody@example.test', '000'));
    }

    public function test_vehicle_normalises_plate_and_vin(): void
    {
        $vehicle = Vehicle::factory()->create(['make' => 'Dacia', 'model' => 'Duster', 'year' => 2022, 'plate' => ' b-12 abc ', 'vin' => 'uu1 hsdadg-12345678']);

        $this->assertSame('B12ABC', $vehicle->plate);
        $this->assertSame('UU1HSDADG12345678', $vehicle->vin);
        $this->assertSame('Dacia Duster 2022 (B12ABC)', $vehicle->label);
        $this->assertNull(Vehicle::normalizePlate('  '));
    }

    public function test_lead_gets_default_stage_and_records_stage_changes(): void
    {
        $this->seed(PipelineStagesSeeder::class);
        $user = User::factory()->create();

        $lead = Lead::factory()->create();

        $this->assertSame('new', $lead->stage->key);
        $this->assertSame(LeadType::Quote, $lead->type);
        $this->assertSame(Priority::Normal, $lead->priority);
        $this->assertSame(1, Lead::query()->open()->count());

        $this->assertNull($lead->moveToStage(PipelineStage::findByKey('new')));

        $change = $lead->moveToStage(PipelineStage::findByKey('contacted'), $user);
        $this->assertSame('new', $change->fromStage->key);
        $this->assertSame('contacted', $change->toStage->key);
        $this->assertSame($user->id, $change->user_id);
        $this->assertNull($lead->fresh()->closed_at);

        $lead->moveToStage(PipelineStage::findByKey('won')->id);
        $this->assertNotNull($lead->fresh()->closed_at);
        $this->assertSame(1, Lead::query()->won()->count());
        $this->assertSame(0, Lead::query()->open()->count());
        $this->assertSame(0, Lead::query()->lost()->count());

        // reopening clears closed_at
        $lead->moveToStage(PipelineStage::findByKey('negotiation'));
        $this->assertNull($lead->fresh()->closed_at);
        $this->assertSame(3, $lead->stageChanges()->count());
    }

    public function test_lead_can_exist_without_customer_and_has_morph_relations(): void
    {
        $lead = Lead::factory()->create(['customer_id' => null, 'contact_name' => 'Vizitator Test']);
        $user = User::factory()->create();

        $this->assertSame('Vizitator Test', $lead->contact_display_name);

        $lead->crmNotes()->create(['body' => 'Notă', 'user_id' => $user->id]);
        $lead->tasks()->create(['title' => 'Sună clientul', 'due_at' => now()->subHour()]);
        $lead->communications()->create(['channel' => 'phone', 'direction' => 'in', 'subject' => 'Apel', 'occurred_at' => now()]);
        Attachment::factory()->create(['attachable_type' => $lead->getMorphClass(), 'attachable_id' => $lead->id]);

        $this->assertSame(1, $lead->crmNotes()->count());
        $this->assertSame(1, $lead->tasks()->count());
        $this->assertSame(1, $lead->communications()->count());
        $this->assertSame(1, $lead->attachments()->count());
        $this->assertSame('lead', $lead->crmNotes()->first()->notable_type);
        $this->assertTrue(Communication::query()->first()->related->is($lead));
        $this->assertSame('Apel', Communication::query()->first()->subject);
        $this->assertSame('private', $lead->attachments()->first()->disk);

        $task = Task::query()->first();
        $this->assertTrue($task->isOverdue());
        $this->assertSame(1, Task::query()->overdue()->count());
        $task->complete();
        $this->assertSame(0, Task::query()->open()->count());
    }

    public function test_quote_totals_snapshot_and_public_token(): void
    {
        $quote = Quote::factory()->create(['vat_rate' => '21.00', 'discount_total' => '28.00']);
        $quote->items()->create(['description' => 'Manoperă', 'quantity' => 3, 'unit_price' => '150.00']);
        $item = $quote->items()->create(['description' => 'Material', 'quantity' => 1, 'unit_price' => '420.00', 'discount_percent' => 10, 'vat_rate' => '11.00']);

        $this->assertSame('378.00', $item->fresh()->line_total);

        $totals = $quote->recalculate();
        $quote->refresh();

        $this->assertSame('828.00', $quote->subtotal);
        $this->assertSame('28.00', $quote->discount_total);
        // global discount split 15.22 / 12.78 → VAT 434.78 × 21% = 91.30 ; 365.22 × 11% = 40.17
        $this->assertSame('131.47', $quote->vat_total);
        $this->assertSame('931.47', $quote->total);
        $this->assertSame($quote->total, $totals['total']);
        $this->assertSame(QuoteStatus::Draft, $quote->status);
        $this->assertSame('RON', $quote->currency);

        $version = $quote->snapshot();
        $this->assertSame(1, $version->version);
        $this->assertCount(2, $version->snapshot['items']);
        $this->assertArrayNotHasKey('public_token_hash', $version->snapshot['quote']);
        $quote->snapshot(); // same version → updated, not duplicated
        $this->assertSame(1, $quote->versions()->count());

        $plain = $quote->issuePublicToken();
        $this->assertSame(64, strlen($plain));
        $this->assertNotSame($plain, $quote->public_token_hash);
        $this->assertSame(Tokens::hash($plain), $quote->public_token_hash);
        $this->assertTrue(Quote::findByPublicToken($plain)->is($quote));
        $this->assertNull(Quote::findByPublicToken('wrong'));
        $this->assertNull(Quote::findByPublicToken(null));
        $this->assertArrayNotHasKey('public_token_hash', $quote->toArray());
    }

    public function test_quote_vat_rate_defaults_from_settings_and_is_never_hard_coded(): void
    {
        $this->assertNull(Quote::factory()->create(['vat_rate' => null])->vat_rate);

        settings()->set('company.vat_rate', 19);

        $this->assertSame('19.00', Quote::factory()->create(['vat_rate' => null])->fresh()->vat_rate);
        $this->assertSame('9.00', Quote::factory()->create(['vat_rate' => 9])->fresh()->vat_rate);
    }

    public function test_quote_expiry(): void
    {
        $quote = Quote::factory()->create(['status' => QuoteStatus::Sent, 'valid_until' => now()->subDay()]);
        $this->assertTrue($quote->isExpired());
        $this->assertFalse($quote->isAwaitingAnswer());

        $quote->update(['valid_until' => now()->addDay()]);
        $this->assertFalse($quote->isExpired());
        $this->assertTrue($quote->isAwaitingAnswer());
    }

    public function test_work_order_transitions_stamp_dates(): void
    {
        $workOrder = WorkOrder::factory()->create();
        $this->assertSame(WorkOrderStatus::Open, $workOrder->status);

        $workOrder->transitionTo(WorkOrderStatus::InProgress);
        $this->assertNotNull($workOrder->fresh()->started_at);

        $workOrder->transitionTo(WorkOrderStatus::Ready);
        $this->assertNotNull($workOrder->fresh()->completed_at);

        $change = $workOrder->transitionTo(WorkOrderStatus::Delivered, null, 'Predat clientului');
        $this->assertNotNull($workOrder->fresh()->delivered_at);
        $this->assertSame(WorkOrderStatus::Ready, $change->fresh()->from_status);
        $this->assertSame(3, $workOrder->statusChanges()->count());
        $this->assertSame(0, WorkOrder::query()->open()->count());

        $item = $workOrder->items()->create(['description' => 'Op', 'quantity' => '1.50', 'unit_cost' => '10.00', 'unit_price' => '20.00']);
        $this->assertSame('15.00', $item->line_cost);
        $this->assertSame('30.00', $item->line_price);
        $item->markDone();
        $this->assertTrue($item->fresh()->is_done);
    }

    public function test_portal_tokens_are_hashed_expiring_and_revocable(): void
    {
        $customer = Customer::factory()->create();
        $quote = Quote::factory()->create(['customer_id' => $customer->id]);

        [$token, $plain] = PortalToken::issue($customer, 'quote_view', null, $quote);

        $this->assertNotSame($plain, $token->token_hash);
        $this->assertDatabaseMissing('portal_tokens', ['token_hash' => $plain]);
        $this->assertTrue($token->expires_at->isFuture());
        $this->assertTrue($token->subject->is($quote));

        $this->assertTrue(PortalToken::findValid($plain)->is($token));
        $this->assertTrue(PortalToken::findValid($plain, 'quote_view')->is($token));
        $this->assertNull(PortalToken::findValid($plain, 'other_purpose'));
        $this->assertNull(PortalToken::findValid('invalid'));
        $this->assertNull(PortalToken::findValid(''));

        $token->markUsed();
        $this->assertNotNull($token->fresh()->last_used_at);
        $this->assertSame(1, PortalToken::query()->valid()->count());

        $token->revoke();
        $this->assertNull(PortalToken::findValid($plain));

        [$expired, $expiredPlain] = PortalToken::issue($customer, 'portal_access', now()->subMinute());
        $this->assertFalse($expired->isValid());
        $this->assertNull(PortalToken::findValid($expiredPlain));
        $this->assertSame(0, PortalToken::query()->valid()->count());
    }

    public function test_email_marketing_guards(): void
    {
        $contact = EmailContact::factory()->create(['email' => ' Contact@Example.TEST ']);
        $this->assertSame('contact@example.test', $contact->email);
        $this->assertSame(64, strlen($contact->unsubscribe_token));
        $this->assertTrue($contact->isMailable());

        $noBasis = EmailContact::factory()->create(['consent_basis' => ConsentBasis::None]);
        $pending = EmailContact::factory()->create(['status' => EmailContactStatus::Pending]);
        $this->assertFalse($noBasis->isMailable());
        $this->assertFalse($pending->isMailable());
        $this->assertSame([$contact->id], EmailContact::query()->mailable()->pluck('id')->all());

        EmailSuppression::suppress('CONTACT@example.test', 'unsubscribe', 'test');
        EmailSuppression::suppress('contact@example.test');
        $this->assertSame(1, EmailSuppression::query()->count());
        $this->assertTrue(EmailSuppression::isSuppressed('Contact@example.test'));
        $this->assertFalse($contact->isMailable());
        $this->assertSame(0, EmailContact::query()->mailable()->count());

        $list = EmailList::factory()->create();
        $list->contacts()->attach($contact);
        $this->assertSame(1, $contact->lists()->count());

        // campaigns start as drafts and cannot be sent without approval
        $campaign = EmailCampaign::factory()->create(['list_id' => $list->id]);
        $this->assertSame(EmailCampaignStatus::Draft, $campaign->status);
        $this->assertFalse($campaign->canBeSent());
        $campaign->update(['status' => EmailCampaignStatus::Approved]);
        $this->assertFalse($campaign->canBeSent());
        $campaign->update(['approved_by' => User::factory()->create()->id, 'approved_at' => now()]);
        $this->assertTrue($campaign->canBeSent());
        $this->assertTrue($campaign->emailList->is($list));

        // a contact can never be queued twice for the same campaign
        EmailSend::factory()->create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id]);
        $this->expectException(UniqueConstraintViolationException::class);
        EmailSend::factory()->create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id]);
    }

    public function test_prospect_dedupe_hash_and_contact_rules(): void
    {
        $prospect = Prospect::factory()->create(['cui' => 'RO 123456', 'website' => 'https://www.Firma-Test.example.test/contact']);

        $this->assertSame('firma-test.example.test', $prospect->domain);
        $this->assertSame(Prospect::makeDedupeHash('123456', null, null), $prospect->dedupe_hash);
        $this->assertSame(ProspectStatus::New, $prospect->status);
        $this->assertSame(ContactEligibility::Unknown, $prospect->contact_eligibility);
        $this->assertFalse($prospect->isContactable());

        $prospect->update(['status' => ProspectStatus::Approved, 'contact_eligibility' => ContactEligibility::EligibleB2bGeneric, 'general_email' => 'office@firma-test.example.test']);
        $this->assertTrue($prospect->isContactable());

        $this->assertSame(Prospect::makeDedupeHash(null, null, 'Firma Test SRL', 'Oraș'), Prospect::makeDedupeHash(null, null, 'firma  test srl', 'ORAȘ'));

        $this->expectException(UniqueConstraintViolationException::class);
        Prospect::factory()->create(['cui' => '123456']);
    }

    public function test_cms_scopes_and_helpers(): void
    {
        Page::factory()->create(['is_published' => true, 'published_at' => now()->subDay()]);
        Page::factory()->create(['is_published' => true, 'published_at' => now()->addDay()]);
        Page::factory()->create(['is_published' => false]);
        $this->assertSame(1, Page::query()->published()->count());

        Post::factory()->create();
        Post::factory()->draft()->create();
        Post::factory()->create(['status' => PostStatus::Review]);
        $this->assertSame(1, Post::query()->published()->count());

        Service::factory()->create(['sort_order' => 2, 'slug' => 'b', 'show_on_home' => true]);
        Service::factory()->create(['sort_order' => 1, 'slug' => 'a']);
        $this->assertSame(['a', 'b'], Service::query()->published()->ordered()->pluck('slug')->all());
        $this->assertSame(1, Service::query()->onHome()->count());

        Banner::factory()->create(['placement' => 'home_top']);
        Banner::factory()->create(['placement' => 'home_top', 'ends_at' => now()->subDay()]);
        Banner::factory()->create(['placement' => 'home_top', 'starts_at' => now()->addDay()]);
        Banner::factory()->create(['placement' => 'home_top', 'is_active' => false]);
        $this->assertSame(1, Banner::query()->placement('home_top')->current()->count());

        $redirect = Redirect::factory()->create(['from_path' => 'servicii/parbrize/?x=1', 'to_url' => '/parbrize']);
        $this->assertSame('/servicii/parbrize', $redirect->from_path);
        $this->assertTrue(Redirect::findForPath('/servicii/parbrize/')->is($redirect));
        $redirect->registerHit();
        $redirect->registerHit();
        $this->assertSame(2, $redirect->fresh()->hits);
        $this->assertNotNull($redirect->fresh()->last_hit_at);
        $this->assertNull(Redirect::findForPath('/altceva'));

        $menu = Menu::factory()->create(['key' => 'main']);
        $page = Page::factory()->create();
        $parent = MenuItem::factory()->create(['menu_id' => $menu->id, 'label' => 'Servicii', 'sort_order' => 2]);
        MenuItem::factory()->create(['menu_id' => $menu->id, 'label' => 'Acasă', 'url' => '/', 'sort_order' => 1]);
        MenuItem::factory()->create(['menu_id' => $menu->id, 'parent_id' => $parent->id, 'label' => 'Pagină', 'linkable_type' => $page->getMorphClass(), 'linkable_id' => $page->id]);
        $this->assertSame(['Acasă', 'Servicii'], Menu::findByKey('main')->items->pluck('label')->all());
        $this->assertSame(3, $menu->allItems()->count());
        $this->assertTrue($parent->children->first()->linkable->is($page));
    }

    public function test_has_seo_trait(): void
    {
        $media = Media::factory()->create(['path' => 'media/test.jpg', 'variants' => ['webp_480' => 'media/test-480.webp']]);
        $page = Page::factory()->create([
            'title' => 'Titlu pagină', 'excerpt' => '<p>Rezumat <strong>scurt</strong></p>', 'meta_title' => null, 'meta_description' => null,
            'og_image_media_id' => $media->id,
        ]);

        $this->assertSame('Titlu pagină', $page->seoTitle());
        $this->assertSame('Rezumat scurt', $page->seoDescription());
        $this->assertNull($page->seoRobots());
        $this->assertNull($page->seoCanonical());
        $this->assertTrue($page->ogImage->is($media));
        $this->assertStringEndsWith('/storage/media/test.jpg', $media->url);
        $this->assertStringEndsWith('/storage/media/test-480.webp', $media->variantUrl('webp_480'));
        $this->assertSame($media->url, $media->variantUrl('missing'));

        $page->update(['meta_title' => 'Meta', 'meta_description' => 'Descriere', 'robots' => 'noindex,nofollow', 'canonical_url' => 'https://example.test/x']);
        $this->assertSame('Meta', $page->seoTitle());
        $this->assertSame('Descriere', $page->seoDescription());
        $this->assertSame('noindex,nofollow', $page->seoRobots());
        $this->assertSame('https://example.test/x', $page->seoCanonical());
    }

    public function test_misc_automatic_values(): void
    {
        $conversation = AiConversation::factory()->create();
        $this->assertTrue(Str::isUuid($conversation->uuid));
        $this->assertSame('uuid', $conversation->getRouteKeyName());

        $request = GdprRequest::factory()->create();
        $this->assertTrue($request->due_at->isFuture());
        $this->assertFalse($request->isOverdue());
        $this->assertSame(1, GdprRequest::query()->open()->count());

        $this->assertSame(64, strlen(Tokens::fingerprint('127.0.0.1')));
        $this->assertNull(Tokens::fingerprint(null));
        $this->assertTrue(Tokens::verify('abc', Tokens::hash('abc')));
        $this->assertFalse(Tokens::verify('abc', null));
    }
}
