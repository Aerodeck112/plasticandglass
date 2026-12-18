<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\Cms\PageResource\Pages\EditPage;
use App\Filament\Resources\Cms\PostResource\Pages\EditPost;
use App\Filament\Resources\Cms\ServiceResource\Pages\EditService;
use App\Filament\Resources\Cms\Support\PreviewAction;
use App\Models\Page;
use App\Models\Post;
use App\Models\Service;
use Livewire\Livewire;

class PreviewActionTest extends CmsTestCase
{
    public function test_unpublished_content_gets_a_preview_link_that_only_staff_can_open(): void
    {
        $page = Page::factory()->create(['slug' => 'pagina-ciorna', 'title' => 'Pagină ciornă', 'is_published' => false]);
        $service = Service::factory()->create(['slug' => 'serviciu-ciorna', 'title' => 'Serviciu ciornă', 'is_published' => false]);
        $post = Post::factory()->create(['slug' => 'articol-ciorna', 'title' => 'Articol ciornă', 'status' => 'draft', 'body' => '<p>Text.</p>']);

        $this->asEditor();

        foreach ([[EditPage::class, $page], [EditService::class, $service], [EditPost::class, $post]] as [$component, $record]) {
            $url = PreviewAction::urlFor($record);
            $this->assertStringEndsWith('?preview=1', (string) $url);

            Livewire::test($component, ['record' => $record->getKey()])
                ->assertActionVisible('preview')
                ->assertActionHasLabel('preview', 'Previzualizează')
                ->assertActionHasUrl('preview', $url)
                ->assertActionShouldOpenUrlInNewTab('preview');

            // The signed-in editor sees the draft with the preview banner …
            $this->get($url)->assertOk()->assertSee($record->title)->assertSee(__('site.preview.banner'));
        }

        // … a visitor gets a 404 for the very same links.
        auth()->logout();
        foreach ([$page, $service, $post] as $record) {
            $this->get(PreviewAction::urlFor($record))->assertNotFound();
        }
    }

    public function test_published_content_links_to_its_public_address(): void
    {
        $service = Service::factory()->create(['slug' => 'serviciu-public', 'is_published' => true]);
        $this->asEditor();

        $this->assertSame(route('site.services.show', 'serviciu-public'), PreviewAction::urlFor($service));

        Livewire::test(EditService::class, ['record' => $service->getKey()])
            ->assertActionHasLabel('preview', 'Vezi pe site')
            ->assertActionHasUrl('preview', route('site.services.show', 'serviciu-public'));
    }
}
