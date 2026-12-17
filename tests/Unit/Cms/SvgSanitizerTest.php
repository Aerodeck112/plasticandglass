<?php

namespace Tests\Unit\Cms;

use App\Services\Media\SvgSanitizer;
use PHPUnit\Framework\TestCase;

class SvgSanitizerTest extends TestCase
{
    public function test_malicious_parts_are_stripped_and_drawing_is_kept(): void
    {
        $svg = <<<'SVG'
<?xml version="1.0" encoding="UTF-8"?>
<?xml-stylesheet href="https://evil.test/x.css"?>
<!-- comment -->
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 50" onload="alert(1)">
  <script>alert(1)</script>
  <style>@import url(https://evil.test/a.css); rect{fill:url(javascript:alert(1))}</style>
  <defs><linearGradient id="g"><stop offset="0" stop-color="#f00"/></linearGradient></defs>
  <rect id="r" width="100" height="50" fill="url(#g)" onclick="alert(2)" style="fill:red"/>
  <rect width="10" height="10" fill="url(https://evil.test/p.svg#x)"/>
  <foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><script>alert(3)</script></body></foreignObject>
  <a xlink:href="javascript:alert(4)"><text x="1" y="10">Salut</text></a>
  <use xlink:href="https://evil.test/sprite.svg#icon"/>
  <use href="#r"/>
  <image href="https://evil.test/track.png" width="1" height="1"/>
  <image href="data:image/png;base64,iVBORw0KGgo=" width="1" height="1"/>
  <image href="data:image/svg+xml;base64,PHN2Zz4=" width="1" height="1"/>
  <animate attributeName="href" values="javascript:alert(5)"/>
  <set attributeName="onmouseover" to="alert(6)"/>
  <iframe src="https://evil.test"/>
</svg>
SVG;

        $sanitizer = new SvgSanitizer;
        $clean = $sanitizer->sanitize($svg);

        $this->assertNotNull($clean);

        foreach (['script', 'onload', 'onclick', 'foreignObject', 'evil.test', 'javascript', 'xml-stylesheet', '<style', 'style=', 'animate', '<set', 'iframe', 'svg+xml', '<a ', 'comment'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $clean, "Found [{$needle}]");
        }

        $this->assertStringContainsString('<linearGradient id="g">', $clean);
        $this->assertStringContainsString('fill="url(#g)"', $clean);
        $this->assertStringContainsString('href="#r"', $clean);
        $this->assertStringContainsString('data:image/png;base64,iVBORw0KGgo=', $clean);
        $this->assertStringContainsString('viewBox="0 0 100 50"', $clean);
        $this->assertSame([100, 50], $sanitizer->dimensions($clean));
    }

    public function test_entities_doctype_and_non_svg_are_rejected_or_neutralised(): void
    {
        $sanitizer = new SvgSanitizer;

        $xxe = '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>';
        $clean = $sanitizer->sanitize($xxe);

        // Either refused outright or stored without the entity ever being expanded.
        $this->assertTrue($clean === null || (! str_contains($clean, 'root:') && ! str_contains($clean, 'ENTITY') && ! str_contains($clean, 'DOCTYPE')));

        $this->assertNull($sanitizer->sanitize('<html><body><script>alert(1)</script></body></html>'));
        $this->assertNull($sanitizer->sanitize('not xml at all'));
        $this->assertNull($sanitizer->sanitize(''));
        $this->assertNull($sanitizer->sanitize("\x1f\x8b\x08compressed"));
        $this->assertNull($sanitizer->sanitize('<svg xmlns="http://www.w3.org/2000/svg">'.str_repeat('<g/>', 600000).'</svg>'));
    }

    public function test_dimensions_from_width_and_height_attributes(): void
    {
        $this->assertSame([24, 32], (new SvgSanitizer)->dimensions('<svg xmlns="http://www.w3.org/2000/svg" width="24px" height="32"/>'));
        $this->assertSame([null, null], (new SvgSanitizer)->dimensions('<svg xmlns="http://www.w3.org/2000/svg"/>'));
    }
}
