<?php

namespace Tests\Unit\Growth;

use App\Enums\ContactEligibility;
use App\Services\Prospecting\Extraction\EmailClassifier;
use PHPUnit\Framework\TestCase;

class EmailClassifierTest extends TestCase
{
    public function test_generic_company_mailboxes(): void
    {
        $classifier = new EmailClassifier;

        foreach (['info@firma.ro', 'OFFICE@firma.ro', 'contact@firma.ro', 'office.tgmures@firma.ro', 'vanzari@firma.ro', 'office2@firma.ro', 'secretariat@firma.ro', 'flota@firma.ro', 'contact-ro@firma.ro'] as $email) {
            $this->assertSame(EmailClassifier::GENERIC, $classifier->classify($email), $email);
        }
    }

    public function test_personal_addresses_are_never_generic(): void
    {
        $classifier = new EmailClassifier;

        foreach (['ion.popescu@firma.ro', 'maria@firma.ro', 'office.maria@firma.ro', 'j.smith@firma.ro', 'popescu_ion@firma.ro', 'andrei85@firma.ro'] as $email) {
            $this->assertSame(EmailClassifier::PERSONAL, $classifier->classify($email), $email);
        }
    }

    public function test_unknown_and_invalid(): void
    {
        $classifier = new EmailClassifier;

        $this->assertSame(EmailClassifier::UNKNOWN, $classifier->classify('transportpopescu@yahoo.com'));
        $this->assertSame(EmailClassifier::UNKNOWN, $classifier->classify('nu-este-email'));
        $this->assertSame(EmailClassifier::UNKNOWN, $classifier->classify(null));
    }

    public function test_eligibility_and_filter(): void
    {
        $classifier = new EmailClassifier;

        $this->assertSame(ContactEligibility::EligibleB2bGeneric, $classifier->eligibilityFor('office@firma.ro'));
        $this->assertSame(ContactEligibility::NeedsConsent, $classifier->eligibilityFor('ion.popescu@firma.ro'));
        $this->assertSame(ContactEligibility::Unknown, $classifier->eligibilityFor(null));

        $filtered = $classifier->filterGeneric(['Office@firma.ro', 'office@firma.ro', 'ion.popescu@firma.ro', 'xyzq@firma.ro']);

        $this->assertSame(['office@firma.ro'], $filtered['generic']);
        $this->assertSame(2, $filtered['rejected']);
    }
}
