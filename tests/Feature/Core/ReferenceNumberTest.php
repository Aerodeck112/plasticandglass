<?php

namespace Tests\Feature\Core;

use App\Models\Claim;
use App\Models\FormSubmission;
use App\Models\GdprRequest;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Support\ReferenceNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class ReferenceNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_formats_per_type(): void
    {
        $this->travelTo('2027-03-15 10:00:00');

        $this->assertSame('PG-L-2027-000001', ReferenceNumber::next('lead'));
        $this->assertSame('PG-C-2027-000001', ReferenceNumber::next('request'));
        $this->assertSame('PG-O-2027-000001', ReferenceNumber::next('quote'));
        $this->assertSame('PG-W-2027-000001', ReferenceNumber::next('work_order'));
        $this->assertSame('PG-D-2027-000001', ReferenceNumber::next('claim'));
        $this->assertSame('PG-G-2027-000001', ReferenceNumber::next('gdpr'));

        // alias shares the counter of its canonical type
        $this->assertSame('PG-C-2027-000002', ReferenceNumber::next('submission'));
    }

    public function test_numbers_are_sequential_and_unique(): void
    {
        $numbers = [];

        for ($i = 0; $i < 60; $i++) {
            $numbers[] = ReferenceNumber::next('lead');
        }

        $this->assertCount(60, array_unique($numbers));
        $this->assertStringEndsWith('-000060', end($numbers));
        $this->assertSame(60, ReferenceNumber::current('lead'));
        $this->assertSame(1, DB::table('sequences')->where('type', 'lead')->count());

        foreach ($numbers as $number) {
            $this->assertMatchesRegularExpression('/^PG-L-\d{4}-\d{6}$/', $number);
        }
    }

    public function test_counter_restarts_every_year(): void
    {
        $this->travelTo('2027-12-31 23:00:00');
        ReferenceNumber::next('quote');
        $this->assertSame('PG-O-2027-000002', ReferenceNumber::next('quote'));

        $this->travelTo('2028-01-01 00:30:00');
        $this->assertSame('PG-O-2028-000001', ReferenceNumber::next('quote'));
    }

    public function test_unknown_type_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReferenceNumber::next('invoice');
    }

    public function test_models_receive_their_reference_automatically(): void
    {
        $this->travelTo('2027-06-01 12:00:00');

        $this->assertSame('PG-L-2027-000001', Lead::factory()->create()->reference);
        $this->assertSame('PG-L-2027-000002', Lead::factory()->create()->reference);
        $this->assertSame('PG-O-2027-000001', Quote::factory()->create()->number);
        $this->assertSame('PG-W-2027-000001', WorkOrder::factory()->create()->number);
        $this->assertSame('PG-D-2027-000001', Claim::factory()->create()->number);
        $this->assertSame('PG-C-2027-000001', FormSubmission::factory()->create()->reference);
        $this->assertSame('PG-G-2027-000001', GdprRequest::factory()->create()->reference);

        // an explicitly provided reference is respected
        $this->assertSame('PG-L-2020-000777', Lead::factory()->create(['reference' => 'PG-L-2020-000777'])->reference);
    }
}
