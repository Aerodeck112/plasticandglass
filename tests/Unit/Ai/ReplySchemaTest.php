<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\PublicChat\ReplySchema;
use PHPUnit\Framework\TestCase;

class ReplySchemaTest extends TestCase
{
    private const FORMS = ['quote', 'contact'];

    public function test_valid_output_is_accepted(): void
    {
        $parsed = ReplySchema::parse('{"reply":"Bună ziua!","suggested_action":"show_form","form_key":"quote"}', self::FORMS);

        $this->assertSame(['reply' => 'Bună ziua!', 'action' => 'show_form', 'form_key' => 'quote'], $parsed);

        $fenced = ReplySchema::parse("```json\n{\"reply\":\"Salut\",\"suggested_action\":\"offer_handoff\",\"form_key\":null}\n```", self::FORMS);
        $this->assertSame('offer_handoff', $fenced['action']);
    }

    public function test_unusable_output_returns_null(): void
    {
        foreach ([null, '', 'Sigur, iată răspunsul', '[]', '{"suggested_action":"none"}', '{"reply":"   ","suggested_action":"none"}', '{"reply":42}'] as $raw) {
            $this->assertNull(ReplySchema::parse($raw, self::FORMS), var_export($raw, true));
        }
    }

    public function test_unknown_actions_and_forms_are_downgraded_to_the_allow_list(): void
    {
        $parsed = ReplySchema::parse('{"reply":"ok","suggested_action":"create_lead","form_key":"quote"}', self::FORMS);
        $this->assertSame(['reply' => 'ok', 'action' => 'none', 'form_key' => null], $parsed);

        $parsed = ReplySchema::parse('{"reply":"ok","suggested_action":"show_form","form_key":"https://evil.example/phish"}', self::FORMS);
        $this->assertSame('none', $parsed['action']);
        $this->assertNull($parsed['form_key']);

        // A form key that exists in general but is not configured on this site.
        $parsed = ReplySchema::parse('{"reply":"ok","suggested_action":"show_form","form_key":"claim"}', self::FORMS);
        $this->assertSame('none', $parsed['action']);

        // Extra keys are ignored; nothing but the three fields comes out.
        $parsed = ReplySchema::parse('{"reply":"ok","suggested_action":"collect_contact","form_key":"quote","lead":{"name":"x"},"tool":"delete"}', self::FORMS);
        $this->assertSame(['reply', 'action', 'form_key'], array_keys($parsed));
        $this->assertNull($parsed['form_key']);
    }

    public function test_reply_is_length_capped_and_schema_lists_only_allowed_values(): void
    {
        $parsed = ReplySchema::parse(json_encode(['reply' => str_repeat('a', 5000), 'suggested_action' => 'none', 'form_key' => null]), self::FORMS);
        $this->assertSame(ReplySchema::MAX_REPLY_CHARS, mb_strlen($parsed['reply']));

        $schema = ReplySchema::jsonSchema(self::FORMS);
        $this->assertSame(ReplySchema::ACTIONS, $schema['properties']['suggested_action']['enum']);
        $this->assertSame(self::FORMS, $schema['properties']['form_key']['anyOf'][0]['enum']);
        $this->assertFalse($schema['additionalProperties']);
    }
}
