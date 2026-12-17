<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\MediaResource\Pages\ListMedia;
use App\Filament\Resources\Cms\SlideResource\Pages\CreateSlide;
use App\Models\GalleryAlbum;
use App\Models\GalleryItem;
use App\Models\Media;
use App\Models\Service;
use App\Services\Media\MediaException;
use App\Services\Media\MediaManager;
use App\Services\Media\MediaUsage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MediaTest extends CmsTestCase
{
    protected function manager(): MediaManager
    {
        return app(MediaManager::class);
    }

    protected function upload(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /**
     * JPEG with an EXIF (APP1) block and a comment segment injected right after the SOI marker.
     */
    protected function jpegWithMetadata(string $exifPayload, string $comment, int $width = 1600, int $height = 900): string
    {
        $jpeg = $this->imageBytes('jpeg', $width, $height);
        $exif = "Exif\0\0".$exifPayload;
        $app1 = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
        $com = "\xFF\xFE".pack('n', strlen($comment) + 2).$comment;

        return substr($jpeg, 0, 2).$app1.$com.substr($jpeg, 2);
    }

    public function test_store_creates_webp_variants_and_records_dimensions(): void
    {
        $media = $this->manager()->store($this->upload('Poză Atelier 1.JPG', $this->imageBytes('jpeg', 2400, 1350)), 'Servicii / Parbrize', $this->editor->id, ['alt' => 'Atelier']);

        $this->assertSame('public', $media->disk);
        $this->assertSame('image/jpeg', $media->mime);
        $this->assertSame(2400, $media->width);
        $this->assertSame(1350, $media->height);
        $this->assertSame('Atelier', $media->alt);
        $this->assertSame($this->editor->id, $media->uploaded_by);
        $this->assertSame('servicii/parbrize', $media->folder);
        $this->assertMatchesRegularExpression('#^media/\d{4}/\d{2}/[a-z0-9]{40}\.jpg$#', $media->path);
        $this->assertStringEndsWith('.jpg', $media->filename);
        $this->assertGreaterThan(0, $media->size);

        Storage::disk('public')->assertExists($media->path);

        $expected = ['webp_480', 'webp_768', 'webp_1200', 'webp_1920'];
        $this->assertSame($expected, array_values(array_filter(array_keys($media->variants), fn (string $key): bool => str_starts_with($key, 'webp_'))));

        foreach ($expected as $key) {
            $path = $media->variants[$key];
            $width = (int) substr($key, 5);

            Storage::disk('public')->assertExists($path);
            $this->assertStringEndsWith("_{$width}.webp", $path);

            [$w, $h, $type] = getimagesizefromstring(Storage::disk('public')->get($path));
            $this->assertSame($width, $w);
            $this->assertSame(IMAGETYPE_WEBP, $type);
            $this->assertEqualsWithDelta($width * 1350 / 2400, $h, 1);

            $this->assertSame(Storage::disk('public')->url($path), $media->variantUrl($key));
        }

        $srcset = $this->manager()->srcset($media);
        $this->assertStringContainsString('_480.webp 480w', $srcset);
        $this->assertStringContainsString('_1920.webp 1920w', $srcset);

        // AVIF variants exist exactly when the server's GD can write them.
        $this->assertSame(function_exists('imageavif') && $this->manager()->supportsAvif(), isset($media->variants['avif_480']));
    }

    public function test_variants_are_never_upscaled(): void
    {
        $medium = $this->manager()->store($this->upload('mediu.png', $this->imageBytes('png', 1000, 500)));
        $this->assertSame(['webp_480', 'webp_768'], array_values(array_filter(array_keys($medium->variants), fn ($k) => str_starts_with($k, 'webp_'))));
        $this->assertSame('image/png', $medium->mime);
        $this->assertStringEndsWith('.png', $medium->path);

        $small = $this->manager()->store($this->upload('mic.webp', $this->imageBytes('webp', 300, 200)));
        $this->assertSame(['webp_300'], array_values(array_filter(array_keys($small->variants), fn ($k) => str_starts_with($k, 'webp_'))));
        $this->assertSame(300, $small->width);
    }

    public function test_exif_and_comments_are_stripped_from_the_stored_original(): void
    {
        $bytes = $this->jpegWithMetadata('GPS-SECRET-46.5425N-24.5575E', 'comentariu-privat');
        $this->assertStringContainsString('GPS-SECRET', $bytes);

        $media = $this->manager()->store($this->upload('cu-exif.jpg', $bytes));
        $stored = Storage::disk('public')->get($media->path);

        $this->assertStringNotContainsString('GPS-SECRET', $stored);
        $this->assertStringNotContainsString('Exif', $stored);
        $this->assertStringNotContainsString('comentariu-privat', $stored);
        $this->assertNotFalse(@imagecreatefromstring($stored));

        foreach ($media->variants as $path) {
            $this->assertStringNotContainsString('GPS-SECRET', Storage::disk('public')->get($path));
        }
    }

    public function test_php_in_jpeg_polyglot_is_stored_with_a_random_name_safe_extension_and_without_the_payload(): void
    {
        $payload = '<?php system($_GET["c"]); __halt_compiler(); ?>';
        $bytes = $this->jpegWithMetadata($payload, $payload, 800, 600).$payload;

        foreach (['shell.php', 'shell.php.jpg', 'shell.jpg.php', '../../shell.phtml', 'shell.pHp5'] as $name) {
            $media = $this->manager()->store($this->upload($name, $bytes));
            $stored = Storage::disk('public')->get($media->path);

            $this->assertMatchesRegularExpression('#^media/\d{4}/\d{2}/[a-z0-9]{40}\.jpg$#', $media->path, $name);
            $this->assertStringNotContainsString('shell', $media->path);
            $this->assertSame('image/jpeg', $media->mime);
            $this->assertStringNotContainsString('<?php', $stored, $name);
            $this->assertStringNotContainsString('system(', $stored, $name);
            $this->assertDoesNotMatchRegularExpression('/\.(php\d?|phtml|phar)$/i', $media->filename, $name);
            $this->assertStringNotContainsString('/', $media->filename);
            $this->assertStringNotContainsString('..', $media->filename);

            foreach ($media->variants as $path) {
                $this->assertMatchesRegularExpression('#^media/\d{4}/\d{2}/[a-z0-9]{40}_\d+\.(webp|avif)$#', $path);
                $this->assertStringNotContainsString('<?php', Storage::disk('public')->get($path));
            }
        }

        // Nothing executable was written anywhere on the disk.
        foreach (Storage::disk('public')->allFiles() as $file) {
            $this->assertMatchesRegularExpression('/\.(jpg|png|webp|avif|gif|svg)$/', $file);
        }
    }

    public function test_fake_images_and_disallowed_types_are_rejected(): void
    {
        $cases = [
            'php renamed to jpg' => ['poza.jpg', '<?php echo "x"; ?>'],
            'html renamed to png' => ['poza.png', '<html><body><script>alert(1)</script></body></html>'],
            'jpeg magic bytes only' => ['poza.jpg', "\xFF\xD8\xFF\xE0".str_repeat('A', 200)],
            'gif header with php' => ['poza.gif', 'GIF89a<?php system("id"); ?>'],
            'pdf' => ['document.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"],
            'empty' => ['gol.jpg', ''],
            'svg with only script' => ['rau.svg', '<script>alert(1)</script>'],
        ];

        foreach ($cases as $label => [$name, $bytes]) {
            try {
                $this->manager()->store($this->upload($name, $bytes));
                $this->fail("{$label} was accepted.");
            } catch (MediaException $exception) {
                $this->assertNotSame('', $exception->getMessage());
                $this->assertStringNotContainsString('cms.media', $exception->getMessage(), 'Error messages are translated.');
            }
        }

        $this->assertSame(0, Media::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_svg_is_sanitised_before_being_stored(): void
    {
        $svg = <<<'SVG'
        <?xml version="1.0"?>
        <!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
        <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="120" height="60" viewBox="0 0 120 60" onload="alert(1)">
          <script>alert(document.cookie)</script>
          <foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><img src="x" onerror="alert(1)"/></body></foreignObject>
          <a xlink:href="javascript:alert(1)"><rect width="120" height="60" fill="#0a3d62" onclick="alert(2)"/></a>
          <rect x="2" y="2" width="10" height="10" fill="#c00" onmouseover="alert(3)"/>
          <use xlink:href="https://evil.test/x.svg#a"/>
          <image href="https://evil.test/track.png" width="1" height="1"/>
          <circle cx="30" cy="30" r="20" fill="#fff" style="background:url(javascript:alert(1))"/>
          <text x="5" y="50">Text</text>
        </svg>
        SVG;

        $media = $this->manager()->store($this->upload('logo.svg', $svg), 'logo');
        $stored = Storage::disk('public')->get($media->path);

        $this->assertSame('image/svg+xml', $media->mime);
        $this->assertStringEndsWith('.svg', $media->path);
        $this->assertSame(120, $media->width);
        $this->assertSame(60, $media->height);
        $this->assertEmpty($media->variants);

        foreach (['<script', 'onload', 'onclick', 'onerror', 'javascript:', 'foreignObject', 'evil.test', '<!DOCTYPE', '<!ENTITY', 'root:', 'alert('] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $stored);
        }

        $this->assertStringContainsString('<rect', $stored);
        $this->assertStringContainsString('<circle', $stored);

        // An SVG that references an external entity (XXE) cannot be parsed once the DOCTYPE is dropped: rejected.
        $this->expectException(MediaException::class);
        $this->manager()->store($this->upload('xxe.svg', '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>'));
    }

    public function test_delete_removes_the_original_and_every_variant(): void
    {
        $media = $this->manager()->store($this->upload('a.jpg', $this->imageBytes('jpeg', 1300, 800)));
        $paths = [$media->path, ...array_values($media->variants)];
        $this->assertGreaterThanOrEqual(4, count($paths));

        $this->manager()->delete($media);

        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }

        $this->assertNull(Media::query()->find($media->id));
    }

    public function test_usage_report_lists_where_an_image_is_used(): void
    {
        $media = Media::factory()->create();
        $usage = app(MediaUsage::class);

        $this->assertFalse($usage->isUsed($media));

        Service::factory()->create(['title' => 'Înlocuire parbriz', 'hero_media_id' => $media->id]);
        settings()->set('seo.default_og_image_media_id', $media->id);

        $list = $usage->for($media);
        $this->assertTrue($usage->isUsed($media));
        $this->assertContains('Servicii: Înlocuire parbriz', $list);
        $this->assertCount(2, $list);
    }

    public function test_library_upload_edit_move_and_usage_safe_delete(): void
    {
        $this->asEditor();

        Livewire::test(ListMedia::class)
            ->callAction('upload', data: [
                'files' => [
                    $this->upload('unu.jpg', $this->imageBytes('jpeg', 900, 600)),
                    $this->upload('doi.png', $this->imageBytes('png', 500, 500)),
                    $this->upload('fals.jpg', '<?php echo 1; ?>'),
                ],
                'folder' => 'Atelier',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame(2, Media::query()->count());
        $first = Media::query()->where('filename', 'unu.jpg')->firstOrFail();
        $second = Media::query()->where('filename', 'doi.png')->firstOrFail();
        $this->assertSame('atelier', $first->folder);
        $this->assertSame($this->editor->id, $first->uploaded_by);

        Livewire::test(ListMedia::class)
            ->assertCanSeeTableRecords([$first, $second])
            ->callTableAction('edit', $first, data: ['alt' => 'Cabina de vopsit', 'title' => 'Cabină', 'folder' => 'atelier/cabina'])
            ->assertHasNoTableActionErrors()
            ->filterTable('missing_alt', 'missing')
            ->assertCanSeeTableRecords([$second])
            ->assertCanNotSeeTableRecords([$first])
            ->resetTableFilters()
            ->searchTable('Cabina')
            ->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$second]);

        $first->refresh();
        $this->assertSame('Cabina de vopsit', $first->alt);
        $this->assertSame('atelier/cabina', $first->folder);

        Livewire::test(ListMedia::class)
            ->callTableBulkAction('moveToFolder', [$first, $second], data: ['folder' => 'Galerie 2026']);
        $this->assertSame(['galerie-2026', 'galerie-2026'], Media::query()->orderBy('id')->pluck('folder')->all());

        // The first image is used by a service: the bulk action keeps it, the row action warns before deleting.
        Service::factory()->create(['title' => 'Vopsitorie auto', 'hero_media_id' => $first->id]);
        $secondPath = $second->path;

        Livewire::test(ListMedia::class)
            ->callTableBulkAction('deleteUnused', [$first, $second])
            ->assertNotified();

        $this->assertNotNull(Media::query()->find($first->id));
        $this->assertNull(Media::query()->find($second->id));
        Storage::disk('public')->assertMissing($secondPath);
        Storage::disk('public')->assertExists($first->path);

        Livewire::test(ListMedia::class)
            ->mountTableAction('delete', $first)
            ->assertMountedActionModalSee('Vopsitorie auto')
            ->callMountedTableAction();

        $this->assertNull(Media::query()->find($first->id));
        Storage::disk('public')->assertMissing($first->path);
        $this->assertNull(Service::query()->where('title', 'Vopsitorie auto')->value('hero_media_id'));
    }

    public function test_deleting_a_media_removes_its_gallery_items(): void
    {
        $media = $this->manager()->store($this->upload('a.jpg', $this->imageBytes('jpeg', 600, 400)));
        $album = GalleryAlbum::factory()->create();
        $item = GalleryItem::query()->create(['album_id' => $album->id, 'media_id' => $media->id, 'sort_order' => 1]);

        $this->manager()->delete($media);

        $this->assertNull(GalleryItem::query()->find($item->id));
    }

    public function test_library_is_read_only_or_hidden_without_permissions(): void
    {
        $media = Media::factory()->create();

        $viewer = $this->userWithRole('limited');
        $viewer->givePermissionTo('media.view');
        $this->actingAs($viewer);

        Livewire::test(ListMedia::class)
            ->assertCanSeeTableRecords([$media])
            ->assertActionHidden('upload')
            ->assertTableActionHidden('edit', $media)
            ->assertTableActionHidden('delete', $media);

        $this->asLimited();
        Livewire::test(ListMedia::class)->assertForbidden();
    }

    public function test_media_picker_searches_the_library_and_uploads_new_images(): void
    {
        $bumper = Media::factory()->create(['filename' => 'bara-fata.jpg', 'alt' => 'Bară față reparată', 'folder' => 'portofoliu']);
        $other = Media::factory()->create(['filename' => 'parbriz.jpg', 'alt' => null, 'folder' => 'servicii']);

        $this->assertSame([$bumper->id], array_keys(MediaPicker::optionsFor(MediaPicker::searchQuery('bară')->get())));
        $this->assertSame([$other->id], array_keys(MediaPicker::optionsFor(MediaPicker::searchQuery('servicii')->get())));
        $this->assertStringContainsString('bara-fata.jpg', MediaPicker::optionLabel($bumper));
        $this->assertStringNotContainsString('<script', MediaPicker::optionLabel(Media::factory()->create(['filename' => '<script>alert(1)</script>.jpg', 'title' => '<script>alert(1)</script>', 'folder' => '<script>'])));
        $this->assertContains('portofoliu', MediaPicker::folders());

        $this->asEditor();
        $id = MediaPicker::storeUpload(['file' => $this->upload('nou.jpg', $this->imageBytes('jpeg', 700, 500)), 'alt' => 'Imagine nouă', 'folder' => 'slideshow']);
        $created = Media::query()->findOrFail($id);
        $this->assertSame('Imagine nouă', $created->alt);
        $this->assertSame('slideshow', $created->folder);
        Storage::disk('public')->assertExists($created->path);

        // The picker value must be an existing media id.
        Livewire::test(CreateSlide::class)
            ->fillForm(['title' => 'Slide', 'media_id' => 999999])
            ->call('create')
            ->assertHasFormErrors(['media_id']);

        Livewire::test(CreateSlide::class)
            ->fillForm(['title' => 'Slide', 'media_id' => $created->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->asLimited();
        try {
            MediaPicker::storeUpload(['file' => $this->upload('x.jpg', $this->imageBytes('jpeg', 100, 100))]);
            $this->fail('Upload without media.create was accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_media_import_command_imports_a_directory_once(): void
    {
        $directory = storage_path('framework/testing/media-import-'.uniqid());
        File::ensureDirectoryExists($directory.'/sub');
        File::put($directory.'/unu.jpg', $this->imageBytes('jpeg', 800, 600));
        File::put($directory.'/sub/doi.png', $this->imageBytes('png', 500, 300));
        File::put($directory.'/fals.jpg', '<?php echo 1; ?>');
        File::put($directory.'/note.txt', 'ignored');

        try {
            $this->artisan('media:import', ['path' => $directory, '--folder' => 'Import vechi'])
                ->expectsOutputToContain('2 importate')
                ->assertSuccessful();

            $this->assertSame(2, Media::query()->where('folder', 'import-vechi')->count());
            $this->assertNotEmpty(Media::query()->where('filename', 'unu.jpg')->firstOrFail()->variants);

            $this->artisan('media:import', ['path' => $directory, '--folder' => 'Import vechi'])
                ->expectsOutputToContain('0 importate, 2 sărite')
                ->assertSuccessful();
            $this->assertSame(2, Media::query()->count());

            $this->artisan('media:import', ['path' => $directory.'/nu-exista'])->assertFailed();
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
