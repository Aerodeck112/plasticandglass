<?php

namespace Tests\Feature\Forms;

use App\Services\Forms\FormCatalog;
use App\Services\Forms\Security\FormTokens;
use App\Services\Forms\Spam\SpamGuard;
use Database\Seeders\FormDefinitionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class FormsTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('private');
        $this->seed([\Database\Seeders\RolesAndPermissionsSeeder::class, \Database\Seeders\PipelineStagesSeeder::class, FormDefinitionsSeeder::class]);
    }

    /** A real JPEG produced with GD (optionally carrying an EXIF block with GPS-like marker text). */
    protected function jpeg(string $name = 'poza.jpg', int $width = 640, int $height = 480, bool $withExif = false): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 90, 160));
        imagefilledrectangle($image, 20, 20, $width - 20, $height - 20, imagecolorallocate($image, 220, 220, 210));
        ob_start();
        imagejpeg($image, null, 88);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        if ($withExif) {
            // APP1 Exif segment (little endian TIFF with one ASCII tag) inserted right after SOI.
            $text = "SECRET-GPS-44.4268N-26.1025E\0";
            $tiff = "II*\0".pack('V', 8).pack('v', 1).pack('v', 0x010E).pack('v', 2).pack('V', strlen($text)).pack('V', 26).pack('V', 0).$text;
            $payload = "Exif\0\0".$tiff;
            $bytes = substr($bytes, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($bytes, 2);
        }

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    protected function pdf(string $name = 'talon.pdf', string $extra = ''): UploadedFile
    {
        $body = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n".$extra."trailer\n<< /Root 1 0 R >>\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($name, $body);
    }

    /** Valid anti-spam fields: a time-trap token issued long enough ago. */
    protected function guard(string $form, int $secondsAgo = 30): array
    {
        $this->travel(-$secondsAgo)->seconds();
        $token = app(FormTokens::class)->issue($form);
        $this->travelBack();

        return [SpamGuard::TOKEN => $token, SpamGuard::HONEYPOT => ''];
    }

    protected function quotePayload(array $overrides = []): array
    {
        return array_merge([
            'services' => ['Tinichigerie'],
            'car_plate' => 'B 123 ABC',
            'vin' => 'WVWZZZ1JZXW000001',
            'request_desc' => 'Zgârietură pe aripa stângă față.',
            'last_name' => 'Popescu',
            'first_name' => 'Ion',
            'email' => 'ion.popescu@example.com',
            'phone' => '0721 234 567',
            'gdpr' => '1',
        ], $this->guard(FormCatalog::QUOTE), $overrides);
    }
}
