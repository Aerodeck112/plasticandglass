<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\Privacy\Pseudonymizer;
use PHPUnit\Framework\TestCase;

class PseudonymizerTest extends TestCase
{
    public function test_round_trip_of_known_and_detected_values(): void
    {
        $original = 'Clientul Ion Popescu (ion.popescu@example.com, 0722 123 456) are mașina MS 12 ABC, serie WVWZZZ1JZXW000001. '
            .'Solicitarea PG-L-2027-000123 din 12.03.2027 este urgentă. Ion Popescu a mai sunat de la +40 265 123 456.';

        $pseudonymizer = new Pseudonymizer;
        $masked = $pseudonymizer->pseudonymize($original, ['name' => ['Ion Popescu']]);

        foreach (['Ion Popescu', 'ion.popescu@example.com', '0722 123 456', 'MS 12 ABC', 'WVWZZZ1JZXW000001', '+40 265 123 456'] as $secret) {
            $this->assertStringNotContainsString($secret, $masked);
        }

        // Non-personal identifiers and dates stay readable.
        $this->assertStringContainsString('PG-L-2027-000123', $masked);
        $this->assertStringContainsString('12.03.2027', $masked);
        $this->assertStringContainsString('[NUME_1]', $masked);
        $this->assertStringContainsString('[EMAIL_1]', $masked);
        $this->assertStringContainsString('[NR_AUTO_1]', $masked);
        $this->assertStringContainsString('[VIN_1]', $masked);
        $this->assertSame(2, substr_count($masked, '[NUME_1]'));

        $this->assertSame($original, $pseudonymizer->restore($masked));
    }

    public function test_same_value_keeps_its_placeholder_across_calls_and_output_is_restored(): void
    {
        $pseudonymizer = (new Pseudonymizer)->learn(['name' => ['Maria Ionescu'], 'email' => ['maria@example.com']]);

        $first = $pseudonymizer->pseudonymize('Maria Ionescu a cerut ofertă.');
        $second = $pseudonymizer->pseudonymize('Scrie-i lui Maria Ionescu la maria@example.com.');

        $this->assertSame('[NUME_1] a cerut ofertă.', $first);
        $this->assertSame('Scrie-i lui [NUME_1] la [EMAIL_1].', $second);

        $modelOutput = 'Bună ziua, [NUME_1]! V-am scris la [EMAIL_1]. [NUME_9] nu există.';
        $this->assertSame('Bună ziua, Maria Ionescu! V-am scris la maria@example.com. [NUME_9] nu există.', $pseudonymizer->restore($modelOutput));

        $this->assertSame(
            ['a' => 'Maria Ionescu', 'b' => ['c' => 'maria@example.com', 'd' => 5]],
            $pseudonymizer->restoreArray(['a' => '[NUME_1]', 'b' => ['c' => '[EMAIL_1]', 'd' => 5]]),
        );
    }

    public function test_ordinary_text_is_left_alone(): void
    {
        $text = 'Oferta include 2 elemente de caroserie. TVA inclus. Program L-V 8-17. Vezi dosarul CASCO 2027.';

        $this->assertSame($text, (new Pseudonymizer)->pseudonymize($text));
    }
}
