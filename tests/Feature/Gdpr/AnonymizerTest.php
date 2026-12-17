<?php

namespace Tests\Feature\Gdpr;

use App\Models\AiConversation;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\EmailContact;
use App\Models\Lead;
use App\Models\PortalToken;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Services\Gdpr\AnonymizationBlockedException;
use App\Services\Gdpr\Anonymizer;
use Illuminate\Support\Facades\Storage;

class AnonymizerTest extends GdprTestCase
{
    public function test_no_personal_string_survives_anywhere_in_the_database(): void
    {
        $customer = $this->buildSubject();

        // Sanity: before anonymisation the needles really are in the database (in many tables).
        $before = $this->databaseDump();
        $tablesWithPii = array_keys(array_filter($before, fn (string $text): bool => str_contains($text, 'zamfirescu')));
        foreach (['customers', 'leads', 'form_submissions', 'quotes', 'claims', 'work_orders', 'appointments', 'communications', 'notes', 'tasks', 'attachments', 'email_contacts', 'ai_messages', 'audit_logs'] as $table) {
            $this->assertContains($table, $tablesWithPii, "fixture has no PII in {$table}");
        }

        $counts = app(Anonymizer::class)->anonymize($customer, $this->admin);

        $after = $this->databaseDump();

        foreach ($after as $table => $text) {
            foreach (self::PII as $needle) {
                $this->assertStringNotContainsString($needle, $text, "'{$needle}' survived in table {$table}");
            }
        }

        $this->assertGreaterThan(0, $counts['files_deleted']);
    }

    public function test_business_records_are_kept_but_detached_from_the_person(): void
    {
        $customer = $this->buildSubject();
        $quoteTotal = $this->records['quote']->total;

        app(Anonymizer::class)->anonymize($customer, $this->admin);

        $customer->refresh();
        $this->assertTrue($customer->isAnonymized());
        $this->assertNotNull($customer->anonymized_at);
        $this->assertSame('Anonimizat', $customer->first_name);
        $this->assertNull($customer->phone);
        $this->assertFalse((bool) $customer->marketing_consent);

        // Financial / operational history stays.
        $quote = Quote::query()->find($this->records['quote']->id);
        $this->assertNotNull($quote);
        $this->assertEquals($quoteTotal, $quote->total);
        $this->assertSame($this->records['quote']->number, $quote->number);
        $this->assertNotNull(WorkOrder::query()->find($this->records['workOrder']->id));
        $this->assertNotNull(Lead::withTrashed()->find($this->records['lead']->id));
        $this->assertNull(Lead::withTrashed()->find($this->records['lead']->id)->contact_email);

        // Files, chat transcripts, marketing contact and portal links are removed.
        $this->assertFalse(Storage::disk('private')->exists('attachments/test/talon-zamfirescu.pdf'));
        $this->assertSame(0, Attachment::withTrashed()->where('id', $this->records['attachment']->id)->count());
        $this->assertNull(AiConversation::query()->find($this->records['conversation']->id));
        $this->assertNull(EmailContact::query()->find($this->records['contact']->id));
        $this->assertSame(0, PortalToken::query()->where('customer_id', $customer->id)->count());
    }

    public function test_other_people_are_not_touched(): void
    {
        $customer = $this->buildSubject();

        app(Anonymizer::class)->anonymize($customer, $this->admin);

        $other = $this->records['other']->fresh();
        $this->assertSame('Negruzzi', $other->last_name);
        $this->assertSame('tiberiu.negruzzi@example.test', $other->email);
        $this->assertSame('0733 111 222', $other->phone);
        $this->assertSame('Tiberiu Negruzzi', $this->records['otherLead']->fresh()->contact_name);
        $this->assertFalse($other->isAnonymized());
    }

    public function test_the_audit_trail_records_the_operation_without_the_erased_values(): void
    {
        $customer = $this->buildSubject();

        app(Anonymizer::class)->anonymize($customer, $this->admin);

        $log = AuditLog::query()->where('action', 'gdpr.customer_anonymized')->first();
        $this->assertNotNull($log);
        $this->assertSame($customer->id, $log->subject_id);
        $this->assertArrayHasKey('counts', $log->meta);
        $this->assertGreaterThan(0, $log->meta['counts']['leads'] ?? 0);

        // Earlier audit rows of the subject keep the event but no values.
        $earlier = AuditLog::query()->where('subject_type', $customer->getMorphClass())->where('subject_id', $customer->id)->where('action', 'customer.updated')->first();
        $this->assertNotNull($earlier);
        $this->assertNull($earlier->old_values);
        $this->assertNull($earlier->new_values);
    }

    public function test_open_work_orders_or_claims_block_anonymisation_unless_forced_with_a_reason(): void
    {
        $customer = $this->buildSubject(closed: false);
        $anonymizer = app(Anonymizer::class);

        $this->assertCount(2, $anonymizer->blockers($customer));

        try {
            $anonymizer->anonymize($customer, $this->admin);
            $this->fail('Anonymisation with open records was allowed.');
        } catch (AnonymizationBlockedException $e) {
            $this->assertSame(__('system.gdpr.errors.open_records'), $e->getMessage());
            $this->assertCount(2, $e->blockers);
        }

        $this->assertFalse($customer->fresh()->isAnonymized());
        $this->assertSame('Zamfirescu', $customer->fresh()->last_name);

        // Force without the permission / without a reason is refused.
        foreach ([[$this->limited, 'motiv'], [$this->admin, ''], [null, 'motiv']] as [$actor, $reason]) {
            try {
                $anonymizer->anonymize($customer, $actor, force: true, reason: $reason);
                $this->fail('Forced anonymisation was allowed.');
            } catch (AnonymizationBlockedException) {
                $this->assertFalse($customer->fresh()->isAnonymized());
            }
        }

        $anonymizer->anonymize($customer, $this->admin, force: true, reason: 'Solicitare expresă, dosar închis de asigurător.');

        $this->assertTrue($customer->fresh()->isAnonymized());
        $log = AuditLog::query()->where('action', 'gdpr.customer_anonymized')->first();
        $this->assertTrue($log->meta['forced']);
        $this->assertSame('Solicitare expresă, dosar închis de asigurător.', $log->meta['reason']);

        foreach ($this->databaseDump() as $table => $text) {
            $this->assertStringNotContainsString('zamfirescu', $text, "survived in {$table}");
        }
    }

    public function test_anonymising_twice_is_refused(): void
    {
        $customer = $this->buildSubject();
        app(Anonymizer::class)->anonymize($customer, $this->admin);

        $this->expectException(AnonymizationBlockedException::class);
        app(Anonymizer::class)->anonymize($customer->fresh(), $this->admin);
    }

    public function test_redaction_matches_whole_values_and_loose_spellings_only(): void
    {
        $anonymizer = app(Anonymizer::class);
        $needles = ['Ana Pop', '0744 555 010', 'B 987 ZQX'];

        $this->assertSame('Clienta [anonimizat] a sunat.', $anonymizer->redact('Clienta Ana Pop a sunat.', $needles));
        $this->assertSame('tel [anonimizat]', $anonymizer->redact('tel 0744555010', $needles));
        $this->assertSame('auto [anonimizat]', $anonymizer->redact('auto b987zqx', $needles));
        $this->assertSame('Anatolia Popescu', $anonymizer->redact('Anatolia Popescu', $needles)); // no partial-word hits
        $this->assertSame(['a' => ['b' => '[anonimizat]']], $anonymizer->redact(['a' => ['b' => 'Ana Pop']], $needles));
    }
}
