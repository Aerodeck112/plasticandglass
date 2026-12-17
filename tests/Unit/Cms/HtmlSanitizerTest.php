<?php

namespace Tests\Unit\Cms;

use App\Services\Media\HtmlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function xssPayloads(): array
    {
        return [
            'script tag' => ['<p>a</p><script>alert(1)</script>'],
            'script upper / broken' => ['<ScRiPt src=//evil.test/x.js></sCrIpT><p>a</p>'],
            'img onerror' => ['<img src=x onerror=alert(1)>'],
            'svg onload' => ['<svg onload=alert(1)><circle r=1 /></svg>'],
            'svg script' => ['<svg><script>alert(1)</script></svg>'],
            'javascript href' => ['<a href="javascript:alert(1)">x</a>'],
            'javascript href entities' => ['<a href="&#106;avascript:alert(1)">x</a>'],
            'javascript href whitespace' => ["<a href=\"java\tscript:alert(1)\">x</a>"],
            'javascript href leading space' => ['<a href="   javascript:alert(1)">x</a>'],
            'javascript href mixed case' => ['<a href="JaVaScRiPt:alert(1)">x</a>'],
            'vbscript href' => ['<a href="vbscript:msgbox(1)">x</a>'],
            'data href' => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>'],
            'data img' => ['<img src="data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9YWxlcnQoMSk+">'],
            'iframe' => ['<iframe src="https://evil.test"></iframe>'],
            'iframe srcdoc' => ['<iframe srcdoc="<script>alert(1)</script>"></iframe>'],
            'object embed' => ['<object data="x.swf"></object><embed src="x.swf">'],
            'style tag' => ['<style>body{background:url(javascript:alert(1))}</style><p>a</p>'],
            'style attribute expression' => ['<p style="width:expression(alert(1));background:url(javascript:alert(1))">a</p>'],
            'event handlers' => ['<div onclick="alert(1)" onmouseover="alert(2)" ONFOCUS="alert(3)">a</div>'],
            'form action' => ['<form action="javascript:alert(1)"><input name="a"><button formaction="javascript:alert(1)">x</button></form>'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=javascript:alert(1)">'],
            'base tag' => ['<base href="https://evil.test/">'],
            'link import' => ['<link rel="import" href="https://evil.test/x.html">'],
            'math' => ['<math><maction actiontype="statusline#" xlink:href="javascript:alert(1)">x</maction></math>'],
            'nested broken tags' => ['<scr<script>ipt>alert(1)</scr</script>ipt>'],
            'comment conditional' => ['<!--[if gte IE 4]><script>alert(1)</script><![endif]-->'],
            'unclosed' => ['<img src="x" onerror="alert(1)"'],
            'srcset javascript' => ['<img src="/a.jpg" srcset="javascript:alert(1) 1x">'],
            'protocol relative' => ['<a href="//evil.test/x">x</a><img src="//evil.test/a.png">'],
            'template' => ['<template><script>alert(1)</script></template>'],
            'details ontoggle' => ['<details open ontoggle=alert(1)><summary>x</summary></details>'],
            'video source' => ['<video><source onerror="alert(1)"></video>'],
            'body onload' => ['<body onload=alert(1)><p>a</p></body>'],
            'null byte' => ["<a href=\"java\0script:alert(1)\">x</a>"],
        ];
    }

    #[DataProvider('xssPayloads')]
    public function test_xss_payloads_are_neutralised(string $payload): void
    {
        $clean = (string) (new HtmlSanitizer)->sanitize($payload);

        $this->assertDoesNotMatchRegularExpression('/<\s*(script|style|iframe|object|embed|form|input|button|meta|base|link|svg|math|template|video|body)\b/i', $clean);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $clean);
        $this->assertDoesNotMatchRegularExpression('/(javascript|vbscript|data)\s*:/i', html_entity_decode(preg_replace('/\s+/', '', $clean)));
        $this->assertStringNotContainsString('expression(', $clean);
        $this->assertStringNotContainsString('srcdoc', $clean);
        $this->assertStringNotContainsString('//evil.test', $clean);
    }

    public function test_allowed_markup_and_romanian_text_survive(): void
    {
        $html = '<h2 class="titlu">Înlocuire parbriz – ștergătoare și țiglă</h2>'
            .'<p style="text-align: center; color: red">Text <strong>îngroșat</strong>, <em>cursiv</em> și <a href="/contact" title="Contact">link intern</a>.</p>'
            .'<ul><li>unu</li><li>doi</li></ul>'
            .'<table><thead><tr><th scope="col">A</th></tr></thead><tbody><tr><td colspan="2">b</td></tr></tbody></table>'
            .'<p><a href="https://exemplu.ro/pagina?a=1&amp;b=2" target="_blank">extern</a> <a href="tel:+40123456789">telefon</a> <a href="mailto:a@b.ro">mail</a></p>'
            .'<img src="/storage/media/a.webp" alt="Atelier" width="800" height="600" loading="lazy">';

        $clean = (new HtmlSanitizer)->sanitize($html);

        $this->assertStringContainsString('<h2 class="titlu">Înlocuire parbriz – ștergătoare și țiglă</h2>', $clean);
        $this->assertStringContainsString('style="text-align: center"', $clean);
        $this->assertStringNotContainsString('color', $clean);
        $this->assertStringContainsString('<strong>îngroșat</strong>', $clean);
        $this->assertStringContainsString('<a href="/contact" title="Contact">link intern</a>', $clean);
        $this->assertStringContainsString('<ul><li>unu</li><li>doi</li></ul>', $clean);
        $this->assertStringContainsString('<td colspan="2">b</td>', $clean);
        $this->assertStringContainsString('href="https://exemplu.ro/pagina?a=1&amp;b=2"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertStringContainsString('href="tel:+40123456789"', $clean);
        $this->assertStringContainsString('href="mailto:a@b.ro"', $clean);
        $this->assertStringContainsString('<img src="/storage/media/a.webp" alt="Atelier" width="800" height="600" loading="lazy">', $clean);
    }

    public function test_unknown_tags_are_unwrapped_and_dangerous_ones_dropped_with_content(): void
    {
        $clean = (new HtmlSanitizer)->sanitize('<article><p>păstrat</p><font color="red">și acesta</font></article><script>pierdut()</script>');

        $this->assertSame('<p>păstrat</p>și acesta', $clean);
    }

    public function test_embeds_are_off_by_default_and_allow_listed_when_enabled(): void
    {
        $youtube = '<iframe src="https://www.youtube.com/embed/abc123" width="560" height="315" onload="x()" allowfullscreen></iframe>';
        $maps = '<iframe src="https://www.google.com/maps/embed?pb=!1m18"></iframe>';
        $evil = '<iframe src="https://evil.test/embed/abc"></iframe>';
        $trick = '<iframe src="https://www.youtube.com.evil.test/embed/abc"></iframe><iframe src="http://www.youtube.com/embed/abc"></iframe><iframe src="https://user@www.youtube.com/embed/a"></iframe>';

        $default = new HtmlSanitizer;
        $this->assertFalse($default->allowsEmbeds());
        $this->assertSame('', $default->sanitize($youtube.$maps.$evil));

        $enabled = $default->withEmbeds();
        $clean = $enabled->sanitize($youtube.$maps.$evil.$trick);

        $this->assertStringContainsString('src="https://www.youtube.com/embed/abc123"', $clean);
        $this->assertStringContainsString('src="https://www.google.com/maps/embed?pb=!1m18"', $clean);
        $this->assertStringNotContainsString('evil.test', $clean);
        $this->assertStringNotContainsString('http://www.youtube.com', $clean);
        $this->assertStringNotContainsString('user@', $clean);
        $this->assertStringNotContainsString('onload', $clean);
        $this->assertSame(2, substr_count($clean, '<iframe'));
    }

    public function test_null_blank_and_plain_text(): void
    {
        $sanitizer = new HtmlSanitizer;

        $this->assertNull($sanitizer->sanitize(null));
        $this->assertSame('', $sanitizer->sanitize('   '));
        $this->assertSame('Doar text &amp; atât &lt; gata', $sanitizer->sanitize('Doar text & atât < gata'));
        $this->assertSame('Titlu Text', $sanitizer->toPlainText('<h2>Titlu</h2> <p>Text</p><script>x</script>'));
    }

    public function test_safe_url(): void
    {
        $sanitizer = new HtmlSanitizer;

        foreach (['/cale', '#ancora', '?a=1', 'pagina.html', 'https://a.ro', 'HTTP://A.RO', 'mailto:a@b.ro', 'tel:+40'] as $url) {
            $this->assertSame($url, $sanitizer->safeUrl($url), $url);
        }

        foreach (['javascript:alert(1)', ' jAvAsCrIpT:alert(1)', "java\nscript:x", 'data:text/html,x', 'vbscript:x', '//evil.test', '\\\\evil.test', 'file:///etc/passwd', 'ftp://a', ''] as $url) {
            $this->assertNull($sanitizer->safeUrl($url), $url);
        }
    }
}
