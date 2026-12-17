<?php

namespace Tests\Unit\Growth;

use App\Services\EmailMarketing\HtmlSanitizer;
use App\Services\EmailMarketing\PlaceholderRenderer;
use Tests\TestCase;

class PlaceholderRendererTest extends TestCase
{
    public function test_replaces_only_allow_listed_variables(): void
    {
        $renderer = new PlaceholderRenderer;

        $out = $renderer->render('Salut {{prenume}} de la {{ companie }}! {{ PRENUME }} {{necunoscut}} {{ parola }}', ['prenume' => 'Ana', 'companie' => 'Firma', 'parola' => 'secret'], false);

        $this->assertSame('Salut Ana de la Firma! Ana  ', $out);
        $this->assertSame(['necunoscut', 'parola'], $renderer->unknownVariables('{{prenume}} {{necunoscut}} {{ parola }}'));
    }

    public function test_values_are_escaped_in_html_and_never_re_interpreted(): void
    {
        $renderer = new PlaceholderRenderer;

        $out = $renderer->render('<p>{{nume}}</p><p>{{companie}}</p>', [
            'nume' => '<script>alert(1)</script>',
            'companie' => '{{link_dezabonare}} {{ email }} @php echo 1; @endphp {!! $x !!} <?php phpinfo(); ?>',
            'link_dezabonare' => 'https://example.com/u',
            'email' => 'x@example.com',
        ], true);

        $this->assertStringNotContainsString('<script>', $out);
        $this->assertStringContainsString('&lt;script&gt;', $out);
        // the value that looks like placeholders / Blade / PHP stays inert text
        $this->assertStringContainsString('{{link_dezabonare}}', $out);
        $this->assertStringNotContainsString('https://example.com/u', $out);
        $this->assertStringContainsString('&lt;?php', $out);
    }

    public function test_template_is_never_evaluated_as_blade_or_php(): void
    {
        $renderer = new PlaceholderRenderer;
        $template = '{{ 7*7 }} {{ config("app.key") }} {{ $user->password }} @php echo "X"; @endphp {!! system("id") !!} {{prenume|upper}} {{ prenume }}';

        $out = $renderer->render($template, ['prenume' => 'Ana'], true);

        $this->assertStringNotContainsString('49', $out);
        $this->assertStringNotContainsString((string) config('app.key'), $out);
        $this->assertStringContainsString('{{ 7*7 }}', $out); // not a valid placeholder → left as inert text
        $this->assertStringEndsWith('Ana', $out);
    }

    public function test_subject_values_cannot_inject_headers(): void
    {
        $out = (new PlaceholderRenderer)->render('Ofertă pentru {{companie}}', ['companie' => "Firma\r\nBcc: victim@example.com"], false);

        $this->assertStringNotContainsString("\n", $out);
        $this->assertStringNotContainsString("\r", $out);
    }

    public function test_sanitizer_removes_active_content(): void
    {
        $html = HtmlSanitizer::clean('<p onclick="x()">Salut</p><script>alert(1)</script><iframe src="x"></iframe><a href="javascript:alert(1)">a</a><a href="https://ok.example.com">b</a><form action="/x"><input name="a"></form><?php echo 1; ?>{!! $x !!}');

        foreach (['<script', 'onclick', '<iframe', 'javascript:', '<form', '<input', '<?php', '{!!'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }

        $this->assertStringContainsString('<a href="https://ok.example.com">b</a>', $html);
        $this->assertSame("Titlu\nText link (https://x.example.com)", HtmlSanitizer::toText('<h1>Titlu</h1><p>Text <a href="https://x.example.com">link</a></p>'));
    }
}
