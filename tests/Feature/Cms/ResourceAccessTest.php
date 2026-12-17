<?php

namespace Tests\Feature\Cms;

use App\Filament\Pages\Cms\SeoManager;
use App\Filament\Resources\Cms;
use App\Models\FormSubmission;
use App\Models\Media;
use App\Models\Page;
use App\Models\Service;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every CMS resource: list / create / edit screens render for an editor and are forbidden for the `limited` role;
 * navigation, permission mapping and global search follow the module permissions.
 */
class ResourceAccessTest extends CmsTestCase
{
    /**
     * @return array<string, array{0: class-string, 1: string}>
     */
    public static function resources(): array
    {
        return [
            'pages' => [Cms\PageResource::class, 'pages'],
            'services' => [Cms\ServiceResource::class, 'services'],
            'menus' => [Cms\MenuResource::class, 'menus'],
            'slides' => [Cms\SlideResource::class, 'slides'],
            'banners' => [Cms\BannerResource::class, 'banners'],
            'home sections' => [Cms\HomeSectionResource::class, 'pages'],
            'faqs' => [Cms\FaqResource::class, 'faqs'],
            'gallery' => [Cms\GalleryAlbumResource::class, 'gallery'],
            'portfolio' => [Cms\PortfolioItemResource::class, 'portfolio'],
            'before after' => [Cms\BeforeAfterResource::class, 'before_after'],
            'blog categories' => [Cms\PostCategoryResource::class, 'blog'],
            'blog' => [Cms\PostResource::class, 'blog'],
            'testimonials' => [Cms\TestimonialResource::class, 'testimonials'],
            'forms' => [Cms\FormDefinitionResource::class, 'forms'],
            'form submissions' => [Cms\FormSubmissionResource::class, 'forms'],
            'redirects' => [Cms\RedirectResource::class, 'redirects'],
            'media' => [Cms\MediaResource::class, 'media'],
        ];
    }

    #[DataProvider('resources')]
    public function test_screens_render_for_editor_and_are_forbidden_for_limited(string $resource, string $module): void
    {
        $record = $resource::getModel()::factory()->create();
        $pages = $resource::getPages();

        $this->assertSame($module, $resource::getPermissionModule());
        $this->assertContains($resource::getNavigationGroup(), ['Conținut', 'SEO']);

        $this->asEditor();
        $this->assertTrue($resource::canViewAny());
        $this->assertTrue($resource::canDelete($record));

        Livewire::test($pages['index']->getPage())->assertOk()->assertCanSeeTableRecords([$record]);

        if (isset($pages['create'])) {
            $this->assertTrue($resource::canCreate());
            Livewire::test($pages['create']->getPage())->assertOk();
        }

        if (isset($pages['edit'])) {
            $this->assertTrue($resource::canEdit($record));
            Livewire::test($pages['edit']->getPage(), ['record' => $record->getRouteKey()])->assertOk();
        }

        if (isset($pages['view'])) {
            Livewire::test($pages['view']->getPage(), ['record' => $record->getRouteKey()])->assertOk();
        }

        $this->asLimited();
        $this->assertFalse($resource::canViewAny());
        $this->assertFalse($resource::canCreate());
        $this->assertFalse($resource::canEdit($record));
        $this->assertFalse($resource::canDelete($record));
        $this->assertFalse($resource::canDeleteAny());
        $this->assertFalse($resource::canReorder());
        $this->assertFalse($resource::canGloballySearch());

        Livewire::test($pages['index']->getPage())->assertForbidden();
        $this->get($resource::getUrl('index'))->assertForbidden();

        foreach (['create', 'edit', 'view'] as $name) {
            if (! isset($pages[$name])) {
                continue;
            }

            $parameters = $name === 'create' ? [] : ['record' => $record->getRouteKey()];
            Livewire::test($pages[$name]->getPage(), $parameters)->assertForbidden();
            $this->get($resource::getUrl($name, $parameters))->assertForbidden();
        }
    }

    #[DataProvider('resources')]
    public function test_view_only_permission_cannot_change_anything(string $resource, string $module): void
    {
        $record = $resource::getModel()::factory()->create();

        $viewer = $this->userWithRole('limited');
        $viewer->givePermissionTo($module.'.view');
        $this->actingAs($viewer);

        $this->assertTrue($resource::canViewAny());
        $this->assertFalse($resource::canCreate());
        $this->assertFalse($resource::canEdit($record));
        $this->assertFalse($resource::canDelete($record));
        $this->assertFalse($resource::canReorder());

        $pages = $resource::getPages();
        Livewire::test($pages['index']->getPage())->assertOk();

        if (isset($pages['create'])) {
            Livewire::test($pages['create']->getPage())->assertForbidden();
        }

        if (isset($pages['edit'])) {
            Livewire::test($pages['edit']->getPage(), ['record' => $record->getRouteKey()])->assertForbidden();
        }
    }

    public function test_form_submissions_are_read_only_even_for_editors(): void
    {
        $submission = FormSubmission::factory()->create();

        $this->asEditor();

        $this->assertFalse(Cms\FormSubmissionResource::canCreate());
        $this->assertFalse(Cms\FormSubmissionResource::canEdit($submission));
        $this->assertArrayNotHasKey('edit', Cms\FormSubmissionResource::getPages());
        $this->assertArrayNotHasKey('create', Cms\FormSubmissionResource::getPages());
    }

    public function test_main_resources_are_globally_searchable_by_title(): void
    {
        $this->asEditor();

        $expected = [
            Cms\PageResource::class => 'title',
            Cms\ServiceResource::class => 'title',
            Cms\PostResource::class => 'title',
            Cms\PortfolioItemResource::class => 'title',
            Cms\GalleryAlbumResource::class => 'title',
            Cms\FaqResource::class => 'question',
            Cms\MenuResource::class => 'name',
            Cms\SlideResource::class => 'title',
            Cms\BannerResource::class => 'title',
            Cms\FormDefinitionResource::class => 'name',
            Cms\RedirectResource::class => 'from_path',
            Cms\MediaResource::class => 'filename',
        ];

        foreach ($expected as $resource => $attribute) {
            $this->assertTrue($resource::canGloballySearch(), $resource);
            $this->assertContains($attribute, $resource::getGloballySearchableAttributes(), $resource);
        }

        Page::factory()->create(['title' => 'Reparații prin asigurare']);
        Service::factory()->create(['title' => 'Reparații parbriz']);
        Media::factory()->create(['filename' => 'reparatii-atelier.jpg']);

        $results = Cms\PageResource::getGlobalSearchResults('Reparații');
        $this->assertCount(1, $results);
        $this->assertSame('Reparații prin asigurare', (string) $results->first()->title);
        $this->assertStringContainsString('/admin/cms/pages/', $results->first()->url);
        $this->assertCount(1, Cms\ServiceResource::getGlobalSearchResults('parbriz'));
        $this->assertCount(1, Cms\MediaResource::getGlobalSearchResults('atelier'));
    }

    public function test_every_cms_resource_and_page_is_registered_in_the_panel_with_a_unique_slug(): void
    {
        $registered = Filament::getPanel('admin')->getResources();
        $slugs = [];

        foreach (self::resources() as [$resource]) {
            $this->assertContains($resource, $registered);
            $slugs[] = $resource::getSlug();
        }

        $this->assertSame($slugs, array_unique($slugs));
        $this->assertContains(SeoManager::class, Filament::getPanel('admin')->getPages());
    }
}
