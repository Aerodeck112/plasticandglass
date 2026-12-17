<?php

namespace Tests\Feature\Cms;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Base for the Admin CMS feature tests: seeded RBAC, the admin panel as current panel and a faked public disk.
 */
abstract class CmsTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $editor;

    protected User $limited;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('public');
        Storage::fake('private');

        // `marketing` holds every CMS module + seo + redirects; `limited` only has panel access.
        $this->editor = $this->userWithRole('marketing');
        $this->limited = $this->userWithRole('limited');
    }

    protected function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    protected function asEditor(): static
    {
        $this->actingAs($this->editor);

        return $this;
    }

    protected function asLimited(): static
    {
        $this->actingAs($this->limited);

        return $this;
    }

    /**
     * Real, decodable image bytes (GD) for upload tests.
     */
    protected function imageBytes(string $format = 'jpeg', int $width = 1600, int $height = 900): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 120, 40));
        imagefilledrectangle($image, 10, 10, (int) ($width / 2), (int) ($height / 2), imagecolorallocate($image, 20, 60, 160));

        ob_start();
        match ($format) {
            'png' => imagepng($image),
            'webp' => imagewebp($image),
            'gif' => imagegif($image),
            default => imagejpeg($image, null, 90),
        };
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
