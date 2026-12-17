<?php

namespace Tests\Feature\Gdpr;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Claim;
use App\Models\Communication;
use App\Models\ConsentLog;
use App\Models\Customer;
use App\Models\EmailContact;
use App\Models\EmailSuppression;
use App\Models\FormSubmission;
use App\Models\Lead;
use App\Models\Note;
use App\Models\PortalToken;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Task;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Enums\ClaimStatus;
use App\Enums\WorkOrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\System\SystemTestCase;

/**
 * Builds one data subject with personal data spread over every table that can hold it.
 */
abstract class GdprTestCase extends SystemTestCase
{
    /** Strings that identify the test subject; none may survive anonymisation. */
    public const PII = [
        'zamfirescu', 'ortansa', 'ortansa.zamfirescu@example.test', '0744 555 010', '0744555010', '+40744555010',
        '0755 666 020', 'strada salcâmilor 14', 'b 987 zqx', 'b987zqx', 'wvwzzz1jzxw987654', 'zqx trans srl', 'ro44556677',
    ];

    protected Customer $subject;

    /** @var array<string, mixed> */
    protected array $records = [];

    protected function buildSubject(bool $closed = true): Customer
    {
        $customer = Customer::factory()->create([
            'first_name' => 'Ortansa', 'last_name' => 'Zamfirescu', 'company_name' => 'ZQX Trans SRL', 'cui' => 'RO44556677',
            'email' => 'ortansa.zamfirescu@example.test', 'phone' => '0744 555 010', 'phone_alt' => '0755 666 020',
            'address' => 'Strada Salcâmilor 14', 'city' => 'Brașov', 'notes' => 'Doamna Zamfirescu preferă apel după ora 16.',
        ]);

        $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'plate' => 'B 987 ZQX', 'vin' => 'WVWZZZ1JZXW987654', 'notes' => 'Mașina doamnei Ortansa']);

        $lead = Lead::factory()->create([
            'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'title' => 'Parbriz B987ZQX',
            'description' => 'Clienta Ortansa Zamfirescu (0744555010) cere înlocuire parbriz.',
            'contact_name' => 'Ortansa Zamfirescu', 'contact_email' => 'ortansa.zamfirescu@example.test', 'contact_phone' => '+40744555010',
        ]);

        $submission = FormSubmission::factory()->create([
            'lead_id' => $lead->id, 'customer_id' => $customer->id,
            'payload' => ['nume' => 'Ortansa Zamfirescu', 'email' => 'ortansa.zamfirescu@example.test', 'telefon' => '0744 555 010', 'numar' => 'B 987 ZQX', 'mesaj' => 'Bună ziua, am o fisură.'],
            'user_agent' => 'Mozilla/5.0 Test',
        ]);

        // A submission NOT linked to the customer, found only through the e-mail in its payload.
        $loose = FormSubmission::factory()->create([
            'lead_id' => null, 'customer_id' => null,
            'payload' => ['email' => 'ortansa.zamfirescu@example.test', 'mesaj' => 'Mă numesc Zamfirescu, reveniți vă rog.'],
        ]);

        $quote = Quote::factory()->create([
            'customer_id' => $customer->id, 'lead_id' => $lead->id, 'vehicle_id' => $vehicle->id,
            'title' => 'Ofertă parbriz – Zamfirescu', 'intro' => 'Stimată doamnă Zamfirescu,', 'accepted_name' => 'Ortansa Zamfirescu', 'accepted_ip' => '203.0.113.77',
        ]);
        QuoteItem::factory()->create(['quote_id' => $quote->id, 'description' => 'Parbriz pentru B 987 ZQX']);

        $claim = Claim::factory()->create([
            'customer_id' => $customer->id, 'lead_id' => $lead->id, 'vehicle_id' => $vehicle->id,
            'policy_number' => 'POL-ZAMFIRESCU-1', 'event_description' => 'Ortansa a fost lovită în parcare.',
            'guilty_party_details' => 'Vinovat: vecinul doamnei Zamfirescu', 'notes' => 'Sunat la 0744 555 010',
            'status' => $closed ? ClaimStatus::Closed : ClaimStatus::New,
        ]);

        $workOrder = WorkOrder::factory()->create([
            'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'quote_id' => $quote->id, 'claim_id' => $claim->id,
            'title' => 'Înlocuire parbriz B987ZQX', 'customer_visible_notes' => 'Doamna Zamfirescu ridică mașina vineri.', 'internal_notes' => 'tel. 0744555010',
            'status' => $closed ? WorkOrderStatus::Delivered : WorkOrderStatus::InProgress,
        ]);

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'lead_id' => $lead->id,
            'title' => 'Programare Zamfirescu', 'description' => 'B 987 ZQX – montaj',
        ]);

        $communication = Communication::factory()->create([
            'related_type' => $lead->getMorphClass(), 'related_id' => $lead->id, 'customer_id' => $customer->id,
            'subject' => 'Re: ofertă Zamfirescu', 'body' => 'Bună ziua, sunt Ortansa, telefonul meu este 0744 555 010.',
            'meta' => ['to' => 'ortansa.zamfirescu@example.test'],
        ]);

        $note = Note::factory()->create(['notable_type' => $customer->getMorphClass(), 'notable_id' => $customer->id, 'body' => 'Ortansa Zamfirescu a sunat din nou.']);
        $task = Task::factory()->create(['taskable_type' => $lead->getMorphClass(), 'taskable_id' => $lead->id, 'title' => 'Sună pe Zamfirescu', 'description' => '0744 555 010']);

        Storage::disk('private')->put('attachments/test/talon-zamfirescu.pdf', '%PDF-1.4 talon Zamfirescu');
        $attachment = Attachment::factory()->create([
            'attachable_type' => $claim->getMorphClass(), 'attachable_id' => $claim->id, 'disk' => 'private',
            'path' => 'attachments/test/talon-zamfirescu.pdf', 'original_name' => 'talon Ortansa Zamfirescu.pdf',
        ]);

        $consent = ConsentLog::factory()->create([
            'subject_type' => $customer->getMorphClass(), 'subject_id' => $customer->id, 'email' => 'ortansa.zamfirescu@example.test',
        ]);

        $contact = EmailContact::factory()->create(['email' => 'ortansa.zamfirescu@example.test', 'name' => 'Ortansa Zamfirescu', 'company' => 'ZQX Trans SRL', 'customer_id' => $customer->id]);
        $suppression = EmailSuppression::factory()->create(['email' => 'ortansa.zamfirescu@example.test']);

        $conversation = AiConversation::factory()->create([
            'lead_id' => $lead->id, 'visitor_name' => 'Ortansa', 'visitor_email' => 'ortansa.zamfirescu@example.test', 'visitor_phone' => '0744555010',
        ]);
        AiMessage::factory()->create(['conversation_id' => $conversation->id, 'role' => 'user', 'content' => 'Sunt Ortansa Zamfirescu, numărul B 987 ZQX.']);

        $token = PortalToken::factory()->create(['customer_id' => $customer->id]);

        // Generates audit rows with old/new values containing personal data.
        $customer->update(['city' => 'Sibiu', 'phone_alt' => '0755 666 020']);
        $vehicle->update(['color' => 'roșu']);

        // Personal data of ANOTHER person that must stay untouched.
        $other = Customer::factory()->create(['first_name' => 'Tiberiu', 'last_name' => 'Negruzzi', 'email' => 'tiberiu.negruzzi@example.test', 'phone' => '0733 111 222']);
        $otherLead = Lead::factory()->create(['customer_id' => $other->id, 'contact_name' => 'Tiberiu Negruzzi', 'contact_email' => 'tiberiu.negruzzi@example.test']);

        $this->records = compact('vehicle', 'lead', 'submission', 'loose', 'quote', 'claim', 'workOrder', 'appointment', 'communication',
            'note', 'task', 'attachment', 'consent', 'contact', 'suppression', 'conversation', 'token', 'other', 'otherLead');

        return $this->subject = $customer->fresh();
    }

    /**
     * Every row of every table as one lower-cased string per table (JSON columns decoded so unicode escapes
     * cannot hide a value).
     *
     * @return array<string, string>
     */
    protected function databaseDump(): array
    {
        $dump = [];

        foreach (Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;

            if (in_array($table, ['migrations', 'sqlite_sequence'], true)) {
                continue;
            }

            $text = '';

            foreach (DB::table($table)->get() as $row) {
                foreach ((array) $row as $value) {
                    if (! is_string($value)) {
                        continue;
                    }

                    $decoded = json_decode($value, true);
                    $text .= "\n".(is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value);
                }
            }

            $dump[$table] = mb_strtolower($text);
        }

        return $dump;
    }
}
