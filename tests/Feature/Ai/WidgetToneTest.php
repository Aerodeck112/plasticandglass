<?php

namespace Tests\Feature\Ai;

use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * The public site addresses the visitor informally ("tu" – lang/ro/site.php, lang/ro/forms.php, FAQ content).
 * The public assistant's own strings must use the same form, not the polite plural ("dvs.").
 */
class WidgetToneTest extends TestCase
{
    public function test_public_assistant_strings_use_the_informal_address_like_the_rest_of_the_site(): void
    {
        $strings = Arr::dot(['public' => trans('ai.public', [], 'ro'), 'widget' => trans('ai.widget', [], 'ro')]);
        $this->assertGreaterThan(50, count($strings));

        // Polite-plural markers: "dvs.", "dumneavoastră", the pronoun "vă", auxiliary "ați", 2nd person plural verbs / imperatives.
        $formal = '/(?<![\p{L}])(dvs|dumneavoastră|vă|v-\p{L}+|ați|puteți|sunteți|aveți|doriți|\p{L}+(ați|eți|iți)(-ne|-mi|-o|-l)?)(?![\p{L}])/iu';

        foreach ($strings as $key => $text) {
            $this->assertDoesNotMatchRegularExpression($formal, (string) $text, "ai.{$key} uses the polite plural");
        }

        $this->assertSame('Tu', trans('ai.widget.you', [], 'ro'));
        $this->assertStringContainsString('Cu ce te pot ajuta?', trans('ai.widget.greeting', [], 'ro'));
        $this->assertStringContainsString('îți răspunde un coleg', trans('ai.public.degraded_no_match', [], 'ro'));
    }
}
