<?php

namespace Tests\Unit\Seo;

use App\Services\Seo\Schema\JsonLd;
use App\Services\Seo\Schema\JsonLdNode;
use App\Services\Seo\Schema\OpeningHours;
use PHPUnit\Framework\TestCase;

class JsonLdTest extends TestCase
{
    public function test_empty_properties_are_never_emitted(): void
    {
        $node = JsonLdNode::make('AutoRepair', 'https://example.test/#business')
            ->set('name', 'Plastic and Glass')
            ->set('telephone', null)
            ->set('email', '')
            ->set('sameAs', [])
            ->set('address', JsonLdNode::make('PostalAddress')->set('streetAddress', null));

        $data = $node->toArray();

        $this->assertSame('AutoRepair', $data['@type']);
        $this->assertSame('https://example.test/#business', $data['@id']);
        $this->assertSame('Plastic and Glass', $data['name']);
        $this->assertArrayNotHasKey('telephone', $data);
        $this->assertArrayNotHasKey('email', $data);
        $this->assertArrayNotHasKey('sameAs', $data);
        $this->assertArrayNotHasKey('address', $data);
    }

    public function test_encoding_cannot_break_out_of_the_script_element(): void
    {
        $json = JsonLd::encode(JsonLd::graph([
            JsonLdNode::make('Thing')->set('name', '</script><script>alert(1)</script> & "quotes" \'x\''),
        ]));

        $this->assertStringNotContainsString('</script>', $json);
        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('&', $json);

        $decoded = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('https://schema.org', $decoded['@context']);
        $this->assertSame('</script><script>alert(1)</script> & "quotes" \'x\'', $decoded['@graph'][0]['name']);
    }

    public function test_graph_skips_empty_nodes(): void
    {
        $graph = JsonLd::graph([JsonLdNode::make('Thing'), null, JsonLdNode::make('Thing')->set('name', 'A')]);

        $this->assertCount(1, $graph['@graph']);
    }

    public function test_text_strips_markup(): void
    {
        $this->assertSame('Salut lume', JsonLd::text('<p>Salut <strong>lume</strong></p>'));
    }

    public function test_opening_hours_are_parsed_from_the_documented_shapes(): void
    {
        $list = array_map(fn ($node) => $node->toArray(), OpeningHours::specifications([['days' => 'Luni–Vineri', 'hours' => '08:00–17:00'], ['days' => 'Sâmbătă', 'hours' => '09:00–13:00']]));
        $this->assertCount(2, $list);
        $this->assertCount(5, $list[0]['dayOfWeek']);
        $this->assertSame('https://schema.org/Monday', $list[0]['dayOfWeek'][0]);
        $this->assertSame('https://schema.org/Friday', $list[0]['dayOfWeek'][4]);
        $this->assertSame('08:00', $list[0]['opens']);
        $this->assertSame('17:00', $list[0]['closes']);
        $this->assertSame(['https://schema.org/Saturday'], (array) $list[1]['dayOfWeek']);

        $this->assertCount(1, OpeningHours::specifications(['Luni–Vineri' => '08:00–17:00']));

        // Free text cannot be turned into structured data: nothing is invented.
        $this->assertSame([], OpeningHours::specifications('Sunați-ne pentru program'));
        $this->assertSame([], OpeningHours::specifications(null));
    }
}
