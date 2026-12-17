<?php

namespace Tests\Unit\Cms;

use App\Filament\Resources\Cms\Support\Slugger;
use PHPUnit\Framework\TestCase;

class SluggerTest extends TestCase
{
    public function test_romanian_diacritics_are_transliterated(): void
    {
        $this->assertSame('inlocuire-parbriz-si-reparatii-tinichigerie', Slugger::slugify('Înlocuire parbriz și reparații tinichigerie'));
        $this->assertSame('sat-tara-masina-intai-angajati', Slugger::slugify('ŞAT ŢARĂ Mașină ÎNTÂI Angajați'));
        $this->assertSame('vopsitorie-auto-100-calitate', Slugger::slugify('  Vopsitorie   auto: 100% calitate!  '));
        $this->assertSame('', Slugger::slugify(null));
        $this->assertLessThanOrEqual(180, strlen(Slugger::slugify(str_repeat('cuvânt ', 80))));
    }
}
