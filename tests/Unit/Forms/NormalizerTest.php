<?php

namespace Tests\Unit\Forms;

use App\Services\Forms\Normalizer;
use PHPUnit\Framework\TestCase;

class NormalizerTest extends TestCase
{
    public function test_romanian_phone_numbers_are_normalised_to_e164(): void
    {
        $this->assertSame('+40721234567', Normalizer::phone('0721 234 567'));
        $this->assertSame('+40721234567', Normalizer::phone('+40 721-234-567'));
        $this->assertSame('+40721234567', Normalizer::phone('0040721234567'));
        $this->assertSame('+40212345678', Normalizer::phone('021 234 56 78'));
        $this->assertNull(Normalizer::phone('12345'));
        $this->assertNull(Normalizer::phone('abc'));
    }

    public function test_plates_are_normalised(): void
    {
        $this->assertSame('B123ABC', Normalizer::plate(' b-123 abc '));
        $this->assertTrue(Normalizer::isPlausiblePlate('CJ45XYZ'));
        $this->assertFalse(Normalizer::isPlausiblePlate('ABC'));
        $this->assertFalse(Normalizer::isPlausiblePlate('ABCDEFG'));
    }

    public function test_vin_must_have_17_characters_without_i_o_q(): void
    {
        $this->assertTrue(Normalizer::isValidVin('WVWZZZ1JZXW000001'));
        $this->assertFalse(Normalizer::isValidVin('WVWZZZ1JZXW00000O'));
        $this->assertFalse(Normalizer::isValidVin('WVWZZZ1JZXW00000'));
        $this->assertFalse(Normalizer::isValidVin('WVWZZZ1JZXW00000I'));
    }
}
