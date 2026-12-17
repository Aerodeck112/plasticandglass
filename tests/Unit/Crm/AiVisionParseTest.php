<?php

namespace Tests\Unit\Crm;

use App\Services\Crm\DocumentExtraction\AiVisionExtractor;
use App\Services\Crm\DocumentExtraction\NullExtractor;
use Tests\TestCase;

class AiVisionParseTest extends TestCase
{
    public function test_json_inside_prose_is_parsed_and_only_known_keys_are_kept(): void
    {
        $fields = AiVisionExtractor::parse("Sigur:\n```json\n{\"plate\": \"B 123 ABC\", \"vin\": null, \"make\": \"Dacia\", \"owner\": \"Popescu\", \"year\": 2019}\n```");

        $this->assertSame('B 123 ABC', $fields['plate']);
        $this->assertNull($fields['vin']);
        $this->assertSame('Dacia', $fields['make']);
        $this->assertSame('2019', $fields['year']);
        $this->assertArrayNotHasKey('owner', $fields);
    }

    public function test_non_json_answers_are_rejected(): void
    {
        $this->assertNull(AiVisionExtractor::parse('Nu pot citi imaginea.'));
        $this->assertNull(AiVisionExtractor::parse('{broken json'));
    }

    public function test_nested_or_empty_values_become_null(): void
    {
        $fields = AiVisionExtractor::parse('{"plate": {"a": 1}, "make": "  ", "model": "Logan"}');

        $this->assertNull($fields['plate']);
        $this->assertNull($fields['make']);
        $this->assertSame('Logan', $fields['model']);
    }

    public function test_the_null_extractor_is_never_configured(): void
    {
        $this->assertFalse((new NullExtractor)->isConfigured());
        $this->assertSame('none', (new NullExtractor)->name());
    }
}
