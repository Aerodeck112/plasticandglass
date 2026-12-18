<?php

namespace Tests\Feature\Forms;

use App\Models\Attachment;
use App\Models\Lead;
use App\Services\Forms\FormCatalog;
use App\Services\Forms\Uploads\TempUploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class UploadTest extends FormsTestCase
{
    protected function draft(): string
    {
        $html = $this->get(route('forms.quote'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="draft" value="([^"]+)"/', $html, $m));

        return $m[1];
    }

    protected function upload(string $draft, UploadedFile $file, string $field = 'photos')
    {
        return $this->postJson(route('forms.uploads.store', ['form' => FormCatalog::QUOTE]), ['draft' => $draft, 'field' => $field, 'file' => $file]);
    }

    protected function tempFiles(): array
    {
        return array_values(array_filter(Storage::disk('private')->allFiles(TempUploadStore::DIRECTORY), fn ($p) => ! str_ends_with($p, '.json') && ! str_contains($p, '/.work/')));
    }

    public function test_async_upload_is_bound_to_the_session_and_used_by_the_submission(): void
    {
        $draft = $this->draft();

        $this->upload($draft, $this->jpeg('talon.jpg'), 'car_doc')->assertCreated()->assertJsonStructure(['file' => ['id', 'name', 'size', 'image']]);
        $this->upload($draft, $this->jpeg('p1.jpg', 800, 600))->assertCreated();
        $this->assertCount(2, $this->tempFiles());
        $this->assertStringStartsWith('tmp-uploads/', $this->tempFiles()[0]);

        // The form is then sent WITHOUT files: the server uses the session bucket.
        $this->post(route('forms.submit', ['form' => FormCatalog::QUOTE]), $this->quotePayload())->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));

        $this->assertSame(2, Attachment::where('attachable_id', Lead::firstOrFail()->id)->count());
        $this->assertCount(0, $this->tempFiles());
    }

    public function test_upload_needs_a_valid_draft_token_and_a_file_field(): void
    {
        $draft = $this->draft();

        $this->upload('1.forged', $this->jpeg())->assertStatus(419);
        $this->upload($draft, $this->jpeg(), 'car_plate')->assertStatus(422);
        $this->assertCount(0, $this->tempFiles());
    }

    public function test_dangerous_or_invalid_files_are_rejected(): void
    {
        $draft = $this->draft();

        // PHP source renamed to .jpg
        $this->upload($draft, UploadedFile::fake()->createWithContent('poza.jpg', "<?php echo 'x'; ?>"))->assertStatus(422);
        // Executable type
        $this->upload($draft, UploadedFile::fake()->createWithContent('script.php', "<?php echo 'x'; ?>"))->assertStatus(422);
        // SVG (scriptable image)
        $this->upload($draft, UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))->assertStatus(422);
        // PDF with active content
        $this->upload($draft, $this->pdf('activ.pdf', "3 0 obj\n<< /S /JavaScript /JS (app.alert(1)) >>\nendobj\n"))->assertStatus(422);
        // Oversize (limit 10 MB)
        $this->upload($draft, UploadedFile::fake()->create('mare.pdf', 11 * 1024, 'application/pdf'))->assertStatus(422);

        $this->assertCount(0, $this->tempFiles());
    }

    public function test_images_are_re_encoded_so_exif_metadata_is_stripped(): void
    {
        $draft = $this->draft();
        $photo = $this->jpeg('poza.jpg', 640, 480, true);
        $this->assertStringContainsString('SECRET-GPS', file_get_contents($photo->getRealPath()));

        $response = $this->upload($draft, $photo);
        $response->assertCreated();

        $stored = Storage::disk('private')->get($this->tempFiles()[0]);
        $this->assertStringNotContainsString('SECRET-GPS', $stored);
        $this->assertNotFalse(@imagecreatefromstring($stored));
    }

    public function test_polyglot_image_with_appended_code_never_reaches_storage_intact(): void
    {
        $draft = $this->draft();
        $polyglot = $this->jpeg('poza.jpg');
        file_put_contents($polyglot->getRealPath(), file_get_contents($polyglot->getRealPath())."<?php system('id'); ?>");

        $response = $this->upload($draft, $polyglot);

        // Either refused outright (platform inspector) or re-encoded without the payload – never stored as sent.
        $this->assertContains($response->status(), [201, 422]);

        foreach ($this->tempFiles() as $path) {
            $this->assertStringNotContainsString('<?php', Storage::disk('private')->get($path));
        }
    }

    public function test_another_session_cannot_see_or_delete_the_files(): void
    {
        $draft = $this->draft();
        $id = $this->upload($draft, $this->jpeg())->assertCreated()->json('file.id');

        // New visitor (fresh session + own draft token).
        $this->flushSession();
        $otherDraft = $this->draft();
        $this->deleteJson(route('forms.uploads.destroy', ['form' => FormCatalog::QUOTE, 'upload' => $id]), ['draft' => $otherDraft])->assertNotFound();
        $this->deleteJson(route('forms.uploads.destroy', ['form' => FormCatalog::QUOTE, 'upload' => $id]), ['draft' => $draft])->assertNotFound();
        $this->assertCount(1, $this->tempFiles());

        // The other visitor's submission does not pick up the foreign file (talon missing → validation error).
        $this->post(route('forms.submit', ['form' => FormCatalog::QUOTE]), $this->quotePayload())->assertSessionHasErrorsIn('form_cerere-oferta', ['car_doc']);
    }

    public function test_owner_can_delete_and_per_field_limit_is_enforced(): void
    {
        $draft = $this->draft();
        $id = $this->upload($draft, $this->jpeg('talon.jpg'), 'car_doc')->assertCreated()->json('file.id');
        $this->upload($draft, $this->jpeg('talon2.jpg', 700, 500), 'car_doc')->assertStatus(422); // max 1 file

        $this->deleteJson(route('forms.uploads.destroy', ['form' => FormCatalog::QUOTE, 'upload' => $id]), ['draft' => $draft])->assertOk()->assertJson(['deleted' => true]);
        $this->assertCount(0, $this->tempFiles());
    }

    public function test_purge_command_removes_only_old_temporary_uploads(): void
    {
        $draft = $this->draft();
        $this->upload($draft, $this->jpeg('vechi.jpg'))->assertCreated();

        $this->artisan('forms:purge-temp-uploads')->assertSuccessful();
        $this->assertCount(1, $this->tempFiles());

        $this->travel(25)->hours();
        $this->artisan('forms:purge-temp-uploads')->assertSuccessful();
        $this->assertCount(0, $this->tempFiles());
    }
}
