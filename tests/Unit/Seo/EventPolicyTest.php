<?php

namespace Tests\Unit\Seo;

use App\Services\Seo\Tracking\EventPolicy;
use PHPUnit\Framework\TestCase;

class EventPolicyTest extends TestCase
{
    public function test_only_allow_listed_events_are_accepted(): void
    {
        foreach (['generate_lead', 'form_start', 'form_step', 'form_submit', 'phone_click', 'whatsapp_click', 'appointment_request', 'claim_request', 'service_interaction', 'b2b_lead', 'quote_accepted'] as $event) {
            $this->assertTrue(EventPolicy::allowsEvent($event), $event);
        }

        $this->assertFalse(EventPolicy::allowsEvent('purchase'));
        $this->assertFalse(EventPolicy::allowsEvent('customer_email'));
        $this->assertFalse(EventPolicy::allowsEvent(null));
        $this->assertFalse(EventPolicy::allowsEvent(['form_submit']));
    }

    public function test_unknown_parameters_are_dropped(): void
    {
        $clean = EventPolicy::scrub([
            'form_key' => 'quote',
            'step' => 2,
            'email' => 'ion@example.com',
            'name' => 'Ion Popescu',
            'phone' => '0724222024',
            'plate' => 'MS 12 ABC',
            'vin' => 'WVWZZZ1JZXW000001',
        ]);

        $this->assertSame(['form_key', 'step'], array_keys($clean));
    }

    public function test_pii_inside_allowed_parameters_is_removed(): void
    {
        $clean = EventPolicy::scrub([
            'form_key' => 'ion.popescu@example.com',
            'service' => '+40 724 222 024',
            'location' => 'MS-12-ABC',
            'item' => 'WVWZZZ1JZXW000001',
            'variant' => 'header',
            'has_photos' => true,
            'photo_count' => 3,
        ]);

        $this->assertArrayNotHasKey('form_key', $clean);
        $this->assertArrayNotHasKey('service', $clean);
        $this->assertArrayNotHasKey('location', $clean);
        $this->assertArrayNotHasKey('item', $clean);
        $this->assertSame('header', $clean['variant']);
        $this->assertTrue((bool) $clean['has_photos']);
        $this->assertEquals(3, $clean['photo_count']);
    }

    public function test_nested_values_and_long_strings_are_not_stored_verbatim(): void
    {
        $clean = EventPolicy::scrub([
            'form_key' => ['nested' => 'x'],
            'service_slug' => str_repeat('a', 500),
        ]);

        $this->assertArrayNotHasKey('form_key', $clean);
        $this->assertArrayNotHasKey('service_slug', $clean);
    }

    public function test_pii_detector(): void
    {
        $this->assertTrue(EventPolicy::looksLikePii('ion@example.com'));
        $this->assertTrue(EventPolicy::looksLikePii('0724 222 024'));
        $this->assertTrue(EventPolicy::looksLikePii('WVWZZZ1JZXW000001'));
        $this->assertTrue(EventPolicy::looksLikePii('B 123 ABC'));
        $this->assertFalse(EventPolicy::looksLikePii('reparatii-parbrize'));
        $this->assertFalse(EventPolicy::looksLikePii('header'));
    }
}
