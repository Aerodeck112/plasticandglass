<?php

namespace Tests\Feature\Core;

use App\Enums\ClaimStatus;
use App\Enums\InsuranceType;
use App\Enums\LeadType;
use App\Enums\Priority;
use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use Tests\TestCase;

class EnumsTest extends TestCase
{
    public function test_every_enum_case_has_a_romanian_label(): void
    {
        $files = glob(app_path('Enums/*.php'));
        $this->assertGreaterThanOrEqual(40, count($files));

        foreach ($files as $file) {
            /** @var class-string<BackedEnum> $enum */
            $enum = 'App\\Enums\\'.basename($file, '.php');

            $this->assertTrue(enum_exists($enum));
            $this->assertInstanceOf(HasLabel::class, $enum::cases()[0]);

            foreach ($enum::cases() as $case) {
                $label = $case->label();

                $this->assertNotSame('', $label);
                $this->assertStringNotContainsString('enums.', $label, "Missing translation for {$enum}::{$case->name}");
                $this->assertSame($label, $case->getLabel());

                if ($case instanceof HasColor) {
                    $this->assertContains($case->color(), ['gray', 'primary', 'info', 'success', 'warning', 'danger']);
                    $this->assertSame($case->color(), $case->getColor());
                }
            }

            $this->assertSame(count($enum::cases()), count($enum::options()));
            $this->assertSame(array_keys($enum::options()), $enum::values());
        }
    }

    public function test_selected_values_and_labels(): void
    {
        $this->assertSame(['quote', 'contact', 'appointment', 'claim', 'b2b', 'fleet', 'other'], LeadType::values());
        $this->assertSame(['low', 'normal', 'high', 'urgent'], Priority::values());
        $this->assertSame(['RCA', 'CASCO', 'other'], InsuranceType::values());
        $this->assertSame(
            ['new', 'documents_pending', 'submitted', 'inspection', 'estimate_sent', 'approved', 'partially_approved', 'rejected', 'in_repair', 'completed', 'closed'],
            ClaimStatus::values(),
        );
        $this->assertSame('Cerere de ofertă', LeadType::Quote->label());
        $this->assertSame('Urgentă', Priority::Urgent->label());
        $this->assertSame('danger', Priority::Urgent->color());
        $this->assertSame('Documente în așteptare', ClaimStatus::DocumentsPending->label());
    }
}
