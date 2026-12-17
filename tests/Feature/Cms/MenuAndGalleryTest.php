<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\Cms\GalleryAlbumResource;
use App\Filament\Resources\Cms\GalleryAlbumResource\RelationManagers\ItemsRelationManager as GalleryItems;
use App\Filament\Resources\Cms\MenuResource;
use App\Filament\Resources\Cms\MenuResource\RelationManagers\ItemsRelationManager as MenuItems;
use App\Models\GalleryAlbum;
use App\Models\GalleryItem;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Service;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class MenuAndGalleryTest extends CmsTestCase
{
    protected function menuItems(Menu $menu)
    {
        return Livewire::test(MenuItems::class, ['ownerRecord' => $menu, 'pageClass' => MenuResource\Pages\EditMenu::class]);
    }

    protected function galleryItems(GalleryAlbum $album)
    {
        return Livewire::test(GalleryItems::class, ['ownerRecord' => $album, 'pageClass' => GalleryAlbumResource\Pages\EditGalleryAlbum::class]);
    }

    public function test_menu_create_and_edit(): void
    {
        $this->asEditor();

        Livewire::test(MenuResource\Pages\CreateMenu::class)
            ->fillForm(['name' => 'Meniu test', 'key' => 'Meniu Test'])
            ->call('create')
            ->assertHasFormErrors(['key']);

        Livewire::test(MenuResource\Pages\CreateMenu::class)
            ->fillForm(['name' => 'Meniu test', 'key' => 'meniu-test'])
            ->call('create')
            ->assertHasNoFormErrors();

        $menu = Menu::findByKey('meniu-test');
        $this->assertNotNull($menu);

        Livewire::test(MenuResource\Pages\EditMenu::class, ['record' => $menu->getRouteKey()])
            ->fillForm(['name' => 'Meniu redenumit'])
            ->call('save')
            ->assertHasNoFormErrors();

        $menu->refresh();
        $this->assertSame('Meniu redenumit', $menu->name);
        $this->assertSame('meniu-test', $menu->key, 'The key is locked after creation.');
    }

    public function test_menu_items_link_to_records_or_custom_urls_nest_and_reorder(): void
    {
        $menu = Menu::factory()->create();
        $page = Page::factory()->create(['title' => 'Despre noi']);
        $service = Service::factory()->create(['title' => 'Vopsitorie']);
        $this->asEditor();

        $this->menuItems($menu)
            ->callTableAction('create', data: ['label' => 'Despre', 'linkable_type' => 'page', 'linkable_id' => $page->id, 'is_visible' => true])
            ->assertHasNoTableActionErrors();

        $about = MenuItem::query()->where('label', 'Despre')->firstOrFail();
        $this->assertSame('page', $about->linkable_type);
        $this->assertSame($page->id, $about->linkable_id);
        $this->assertNull($about->url);
        $this->assertTrue($about->linkable->is($page));
        $this->assertSame($menu->id, $about->menu_id);
        $this->assertSame('_self', $about->target);

        $this->menuItems($menu)
            ->callTableAction('create', data: ['label' => 'Vopsitorie', 'parent_id' => $about->id, 'linkable_type' => 'service', 'linkable_id' => $service->id])
            ->assertHasNoTableActionErrors();

        $this->menuItems($menu)
            ->callTableAction('create', data: ['label' => 'Extern', 'url' => 'https://exemplu.ro', 'open_in_new_tab' => true])
            ->assertHasNoTableActionErrors();

        $child = MenuItem::query()->where('label', 'Vopsitorie')->firstOrFail();
        $external = MenuItem::query()->where('label', 'Extern')->firstOrFail();

        $this->assertSame($about->id, $child->parent_id);
        $this->assertSame('service', $child->linkable_type);
        $this->assertSame('_blank', $external->target);
        $this->assertSame('https://exemplu.ro', $external->url);
        $this->assertNull($external->linkable_type);
        $this->assertSame(['Despre', 'Extern'], $menu->items()->pluck('label')->all());
        $this->assertSame(['Vopsitorie'], $about->children()->pluck('label')->all());

        // Validation: a custom link needs a safe URL, a record link needs an existing record.
        $this->menuItems($menu)
            ->callTableAction('create', data: ['label' => 'Rău', 'url' => 'javascript:alert(1)'])
            ->assertHasTableActionErrors(['url']);
        $this->menuItems($menu)
            ->callTableAction('create', data: ['label' => 'Gol'])
            ->assertHasTableActionErrors(['url']);
        $this->menuItems($menu)
            ->callTableAction('create', data: ['label' => 'Lipsă', 'linkable_type' => 'page', 'linkable_id' => 99999])
            ->assertHasTableActionErrors(['linkable_id']);

        // Edit: switch the record link to a custom URL.
        $this->menuItems($menu)
            ->callTableAction('edit', $about, data: ['label' => 'Despre noi', 'linkable_type' => null, 'url' => '/despre-noi', 'open_in_new_tab' => false])
            ->assertHasNoTableActionErrors();

        $about->refresh();
        $this->assertSame('Despre noi', $about->label);
        $this->assertSame('/despre-noi', $about->url);
        $this->assertNull($about->linkable_type);
        $this->assertNull($about->linkable_id);

        // Reorder.
        $this->menuItems($menu)->call('reorderTable', [(string) $external->id, (string) $about->id, (string) $child->id]);
        $this->assertSame(['Extern', 'Despre noi'], $menu->items()->pluck('label')->all());

        // Delete.
        $this->menuItems($menu)->callTableAction('delete', $external);
        $this->assertNull(MenuItem::query()->find($external->id));
    }

    public function test_menu_items_are_read_only_without_update_permission(): void
    {
        $menu = Menu::factory()->create();
        $item = MenuItem::factory()->create(['menu_id' => $menu->id]);

        $viewer = $this->userWithRole('limited');
        $viewer->givePermissionTo('menus.view');
        $this->actingAs($viewer);

        $this->assertTrue(MenuItems::canViewForRecord($menu, MenuResource\Pages\EditMenu::class));

        $this->menuItems($menu)
            ->assertCanSeeTableRecords([$item])
            ->assertTableActionHidden('create')
            ->assertTableActionHidden('edit', $item)
            ->assertTableActionHidden('delete', $item);

        $this->asLimited();
        $this->assertFalse(MenuItems::canViewForRecord($menu, MenuResource\Pages\EditMenu::class));
    }

    public function test_gallery_album_create_edit_and_items_bulk_upload_library_caption_reorder(): void
    {
        $cover = Media::factory()->create();
        $this->asEditor();

        Livewire::test(GalleryAlbumResource\Pages\CreateGalleryAlbum::class)
            ->fillForm(['title' => 'Atelierul nostru', 'description' => 'Poze', 'cover_media_id' => $cover->id, 'sort_order' => 1, 'is_published' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $album = GalleryAlbum::query()->where('slug', 'atelierul-nostru')->firstOrFail();

        Livewire::test(GalleryAlbumResource\Pages\EditGalleryAlbum::class, ['record' => $album->getRouteKey()])
            ->fillForm(['title' => 'Atelier', 'is_published' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Atelier', $album->refresh()->title);

        // Bulk upload: two real images and one fake are sent; the fake is refused, the others become album items.
        $this->galleryItems($album)
            ->callTableAction('bulkUpload', data: ['files' => [
                UploadedFile::fake()->createWithContent('unu.jpg', $this->imageBytes('jpeg', 900, 600)),
                UploadedFile::fake()->createWithContent('doi.png', $this->imageBytes('png', 600, 400)),
                UploadedFile::fake()->createWithContent('fals.jpg', '<?php echo "x"; ?>'),
            ]])
            ->assertHasNoTableActionErrors();

        $items = $album->items()->orderBy('sort_order')->get();
        $this->assertCount(2, $items);
        $this->assertSame(['unu.jpg', 'doi.png'], $items->map(fn (GalleryItem $item) => $item->media->filename)->all());
        $this->assertSame('galerie/atelierul-nostru', $items[0]->media->folder);
        Storage::disk('public')->assertExists($items[0]->media->path);

        // Add from the library (already present media are not duplicated).
        $library = Media::factory()->create();
        $this->galleryItems($album)
            ->callTableAction('addFromLibrary', data: ['media_ids' => [$library->id, $items[0]->media_id]])
            ->assertHasNoTableActionErrors();

        $this->assertSame(3, $album->items()->count());

        // Caption + reorder + remove (the media itself stays in the library).
        $this->galleryItems($album)->callTableAction('edit', $items[0], data: ['caption' => 'Cabina de vopsit'])->assertHasNoTableActionErrors();
        $this->assertSame('Cabina de vopsit', $items[0]->refresh()->caption);

        $this->galleryItems($album)->call('reorderTable', [(string) $items[1]->id, (string) $items[0]->id]);
        $this->assertLessThan($items[0]->refresh()->sort_order, $items[1]->refresh()->sort_order);

        $mediaId = $items[1]->media_id;
        $this->galleryItems($album)->callTableAction('delete', $items[1]);
        $this->assertNull(GalleryItem::query()->find($items[1]->id));
        $this->assertNotNull(Media::query()->find($mediaId));
    }
}
