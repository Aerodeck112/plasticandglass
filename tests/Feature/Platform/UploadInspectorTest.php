<?php

namespace Tests\Feature\Platform;

use App\Platform\Security\UploadInspector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class UploadInspectorTest extends PlatformTestCase
{
    use RefreshDatabase;

    private function file(string $name, string $content): UploadedFile
    {
        $path = $this->tmp.'/'.bin2hex(random_bytes(5));
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function png(int $w = 20, int $h = 10): string
    {
        $image = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(16, 16);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    public function test_valid_files_are_accepted_with_a_random_safe_name(): void
    {
        $inspector = app(UploadInspector::class);

        $png = $inspector->inspect($this->file('Poza Mea (1).PNG', $this->png()), 'image');
        $this->assertTrue($png->ok, (string) $png->error);
        $this->assertSame(['image/png', 'png', 20, 10, true], [$png->mime, $png->extension, $png->width, $png->height, $png->isImage]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $png->safeName);

        $jpeg = $inspector->inspect($this->file('foto.jpeg', $this->jpeg()), 'image');
        $this->assertTrue($jpeg->ok);
        $this->assertSame('jpg', $jpeg->extension);

        $pdf = $inspector->inspect($this->file('talon.pdf', $this->pdf()), 'document');
        $this->assertTrue($pdf->ok, (string) $pdf->error);
        $this->assertFalse($pdf->isImage);
    }

    public function test_attack_corpus_is_rejected(): void
    {
        $inspector = app(UploadInspector::class);
        $png = $this->png();
        $polyglot = $png.'<?php system($_GET["c"]); ?>';

        $attacks = [
            'php script' => ['shell.php', '<?php echo 1;', 'document'],
            'php with image extension' => ['shell.png', '<?php echo 1;', 'image'],
            'double extension' => ['poza.php.png', $png, 'image'],
            'double extension phtml' => ['poza.phtml.jpg', $this->jpeg(), 'image'],
            'htaccess' => ['.htaccess', 'AddType application/x-httpd-php .png', 'document'],
            'null byte name' => ["poza.php\0.png", $png, 'image'],
            'png/php polyglot' => ['poza.png', $polyglot, 'image'],
            'gif header php' => ['poza.gif', "GIF89a<?php echo 1; ?>", 'image'],
            'svg with script' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image'],
            'html' => ['pagina.html', '<html><script>alert(1)</script></html>', 'document'],
            'exe renamed pdf' => ['factura.pdf', "MZ\x90\x00".random_bytes(200), 'document'],
            'png renamed pdf' => ['factura.pdf', $png, 'document'],
            'pdf renamed png' => ['poza.png', $this->pdf(), 'image'],
            'pdf not allowed in image profile' => ['talon.pdf', $this->pdf(), 'image'],
            'truncated image' => ['poza.png', substr($png, 0, 30), 'image'],
            'pdf with script marker' => ['doc.pdf', "%PDF-1.4\n<script>alert(1)</script>\n%%EOF", 'document'],
            'empty file' => ['gol.png', '', 'image'],
            'no extension' => ['fisier', $png, 'image'],
            'zip' => ['arhiva.zip', "PK\x03\x04".random_bytes(100), 'document'],
            'shell script' => ['run.sh.pdf', "#!/bin/sh\nrm -rf /", 'document'],
        ];

        foreach ($attacks as $label => [$name, $content, $profile]) {
            $result = $inspector->inspect($this->file($name, $content), $profile);
            $this->assertFalse($result->ok, "accepted: {$label}");
            $this->assertNotSame('', (string) $result->error);
            $this->assertNull($result->safeName);
        }
    }

    public function test_size_limits_come_from_settings_and_options(): void
    {
        $inspector = app(UploadInspector::class);
        $big = $this->file('mare.png', $this->png(600, 600).str_repeat("\0", 0));

        $this->assertFalse($inspector->inspect($big, 'image', ['max_kb' => 1])->ok);

        app(\App\Support\Settings::class)->set('security.upload_max_image_kb', 1);
        $this->assertSame(1, $inspector->maxKb(true));
        $this->assertFalse($inspector->inspect($big, 'image')->ok);

        $this->assertFalse($inspector->inspect($this->file('talon.pdf', $this->pdf()), 'document', ['extensions' => ['jpg']])->ok);
        $this->assertFalse($inspector->inspect(null)->ok);

        $this->expectException(ValidationException::class);
        $inspector->inspectOrFail($this->file('shell.php', '<?php'), 'document', 'attachment');
    }

    public function test_symlinks_are_refused(): void
    {
        file_put_contents($this->tmp.'/real.png', $this->png());
        symlink($this->tmp.'/real.png', $this->tmp.'/link.png');

        $this->assertFalse(app(UploadInspector::class)->inspect($this->tmp.'/link.png', 'image')->ok);
    }
}
