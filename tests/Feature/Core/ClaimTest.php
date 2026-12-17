<?php

namespace Tests\Feature\Core;

use App\Enums\ClaimStatus;
use App\Enums\InsuranceType;
use App\Models\Attachment;
use App\Models\Claim;
use App\Models\ClaimDocumentType;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\ClaimDocumentTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimTest extends TestCase
{
    use RefreshDatabase;

    private function attach(Claim $claim, string $category): Attachment
    {
        return Attachment::factory()->create([
            'attachable_type' => $claim->getMorphClass(),
            'attachable_id' => $claim->id,
            'category' => $category,
        ]);
    }

    public function test_missing_required_documents_depend_on_insurance_type(): void
    {
        $this->seed(ClaimDocumentTypesSeeder::class);

        $casco = Claim::factory()->create(['insurance_type' => InsuranceType::CASCO]);
        $rca = Claim::factory()->create(['insurance_type' => InsuranceType::RCA]);
        $other = Claim::factory()->create(['insurance_type' => InsuranceType::Other]);

        $this->assertSame(
            ['registration', 'identity', 'insurance_policy', 'accident_report', 'damage_photos', 'insurer_assessment'],
            $casco->missingRequiredDocuments()->pluck('key')->all(),
        );
        $this->assertSame(
            ['registration', 'identity', 'accident_report', 'damage_photos', 'insurer_assessment'],
            $rca->missingRequiredDocuments()->pluck('key')->all(),
        );
        $this->assertTrue($other->missingRequiredDocuments()->isEmpty());
        $this->assertTrue($other->hasAllRequiredDocuments());
    }

    public function test_uploaded_documents_are_removed_from_the_missing_list(): void
    {
        $this->seed(ClaimDocumentTypesSeeder::class);

        $claim = Claim::factory()->create(['insurance_type' => InsuranceType::RCA]);
        $otherClaim = Claim::factory()->create(['insurance_type' => InsuranceType::RCA]);

        $this->attach($claim, 'registration');
        $this->attach($claim, 'damage_photos');
        $this->attach($claim, 'damage_photos');
        $this->attach($claim, 'other');               // not a document type
        $this->attach($otherClaim, 'identity');       // belongs to a different claim
        $deleted = $this->attach($claim, 'accident_report');
        $deleted->delete();                           // soft-deleted attachments do not count

        $this->assertSame(['identity', 'accident_report', 'insurer_assessment'], $claim->missingRequiredDocuments()->pluck('key')->all());
        $this->assertFalse($claim->hasAllRequiredDocuments());

        foreach (['identity', 'accident_report', 'insurer_assessment'] as $key) {
            $this->attach($claim, $key);
        }

        $this->assertTrue($claim->hasAllRequiredDocuments());
    }

    public function test_requirements_are_configurable(): void
    {
        ClaimDocumentType::factory()->create(['key' => 'a', 'required_for' => ['RCA'], 'sort_order' => 1]);
        ClaimDocumentType::factory()->create(['key' => 'b', 'required_for' => ['RCA'], 'is_active' => false, 'sort_order' => 2]);
        ClaimDocumentType::factory()->create(['key' => 'c', 'required_for' => [], 'sort_order' => 3]);
        ClaimDocumentType::factory()->create(['key' => 'd', 'required_for' => null, 'sort_order' => 4]);

        $claim = Claim::factory()->create(['insurance_type' => InsuranceType::RCA]);

        $this->assertSame(['a'], $claim->requiredDocumentTypes()->pluck('key')->all());
        $this->assertSame(['a'], $claim->missingRequiredDocuments()->pluck('key')->all());
    }

    public function test_possible_duplicates_by_insurer_claim_number(): void
    {
        $a = Claim::factory()->create(['insurer_claim_number' => 'DN-123']);
        Claim::factory()->create(['insurer_claim_number' => 'DN-999']);

        $this->assertSame([$a->id], Claim::findPossibleDuplicates(insurerClaimNumber: ' DN-123 ')->pluck('id')->all());
        $this->assertTrue(Claim::findPossibleDuplicates(insurerClaimNumber: 'DN-123', exceptId: $a->id)->isEmpty());
        $this->assertTrue(Claim::findPossibleDuplicates(insurerClaimNumber: 'NOPE')->isEmpty());
    }

    public function test_possible_duplicates_by_vehicle_and_event_date(): void
    {
        $vehicle = Vehicle::factory()->create(['plate' => 'B 123 ABC', 'vin' => 'wvwzzz1jzxw000001']);
        $otherVehicle = Vehicle::factory()->create(['plate' => 'CJ 99 XYZ', 'vin' => 'WVWZZZ1JZXW000002']);

        $this->assertSame('B123ABC', $vehicle->plate);
        $this->assertSame('WVWZZZ1JZXW000001', $vehicle->vin);

        $sameDay = Claim::factory()->create(['vehicle_id' => $vehicle->id, 'event_date' => '2027-05-10']);
        $otherDay = Claim::factory()->create(['vehicle_id' => $vehicle->id, 'event_date' => '2027-01-02']);
        Claim::factory()->create(['vehicle_id' => $otherVehicle->id, 'event_date' => '2027-05-10']);

        // plate is normalised before comparing
        $this->assertEqualsCanonicalizing([$sameDay->id, $otherDay->id], Claim::findPossibleDuplicates(plate: 'b-123-abc')->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$sameDay->id, $otherDay->id], Claim::findPossibleDuplicates(vin: 'WVWZZZ1JZXW000001')->pluck('id')->all());

        // with an event date only the same-day claim matches
        $this->assertSame([$sameDay->id], Claim::findPossibleDuplicates('WVWZZZ1JZXW000001', null, null, '2027-05-10')->pluck('id')->all());
        $this->assertSame([$sameDay->id], Claim::findPossibleDuplicates(null, 'B123ABC', null, now()->setDate(2027, 5, 10))->pluck('id')->all());
        $this->assertTrue(Claim::findPossibleDuplicates(null, 'B123ABC', null, '2027-08-08')->isEmpty());

        // the insurer claim number matches regardless of vehicle / date
        $numbered = Claim::factory()->create(['vehicle_id' => $otherVehicle->id, 'insurer_claim_number' => 'X-1', 'event_date' => '2026-01-01']);
        $this->assertEqualsCanonicalizing(
            [$sameDay->id, $numbered->id],
            Claim::findPossibleDuplicates('WVWZZZ1JZXW000001', null, 'X-1', '2027-05-10')->pluck('id')->all(),
        );

        // excluding the claim being edited
        $this->assertTrue(Claim::findPossibleDuplicates(null, 'B123ABC', null, '2027-05-10', $sameDay->id)->isEmpty());

        // soft-deleted claims are ignored
        $sameDay->delete();
        $this->assertTrue(Claim::findPossibleDuplicates(null, 'B123ABC', null, '2027-05-10')->isEmpty());
    }

    public function test_no_criteria_returns_nothing(): void
    {
        Claim::factory()->count(2)->create();

        $this->assertTrue(Claim::findPossibleDuplicates()->isEmpty());
        $this->assertTrue(Claim::findPossibleDuplicates(null, null, null, '2027-05-10')->isEmpty());
        $this->assertTrue(Claim::findPossibleDuplicates('', ' ', '')->isEmpty());
    }

    public function test_status_transitions_are_recorded(): void
    {
        $user = User::factory()->create();
        $claim = Claim::factory()->create();

        $this->assertSame(ClaimStatus::New, $claim->fresh()->status);
        $this->assertNull($claim->fresh()->transitionTo(ClaimStatus::New));

        $change = $claim->transitionTo(ClaimStatus::Submitted, $user, 'Depus online');

        $this->assertSame(ClaimStatus::Submitted, $claim->fresh()->status);
        $this->assertSame(ClaimStatus::New, $change->fresh()->from_status);
        $this->assertSame(ClaimStatus::Submitted, $change->fresh()->to_status);
        $this->assertSame($user->id, $change->user_id);
        $this->assertSame('Depus online', $change->note);
        $this->assertSame(1, $claim->statusChanges()->count());
        $this->assertSame(1, Claim::query()->open()->count());

        $claim->transitionTo(ClaimStatus::Closed);
        $this->assertSame(0, Claim::query()->open()->count());
    }
}
