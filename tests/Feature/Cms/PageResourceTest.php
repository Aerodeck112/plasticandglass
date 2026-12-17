<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\Cms\PageResource;
use App\Filament\Resources\Cms\PageResource\Pages\CreatePage;
use App\Filament\Resources\Cms\PageResource\Pages\EditPage;
use App\Filament\Resources\Cms\PageResource\Pages\ListPages;
use App\Models\Page;
use Livewire\Livewire;

class PageResourceTest extends CmsTestCase
{
    public function test_list_shows_pages_and_legal_badge(): void
    {
        $page = Page::factory()->create(['title' => 'Politica de confidențialitate', 'is_legal' => true, 'needs_legal_review' => true]);

        $this->asEditor();
        $this->get(PageResource::getUrl('index'))->assertOk();

        Livewire::test(ListPages::class)
            ->assertCanSeeTableRecords([$page])
            ->assertSee('Necesită validare juridică');
    }

    public function test_create_generates_a_transliterated_unique_slug_and_sanitises_the_body(): void
    {
        Page::factory()->create(['slug' => 'intrebari-si-raspunsuri-despre-tinichigerie']);

        $this->asEditor();

        Livewire::test(CreatePage::class)
            ->fillForm([
                'title' => 'Întrebări și răspunsuri despre țiglă & tinichigerie',
                'slug' => null,
                'body' => '<p>Salut <strong>lume</strong></p><script>alert(1)</script><p onclick="x()">ok <a href="javascript:alert(1)">link</a></p>',
                'template' => 'default',
                'is_published' => true,
                'meta_title' => 'Titlu SEO',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $page = Page::query()->where('title', 'like', 'Întrebări%')->firstOrFail();

        $this->assertSame('intrebari-si-raspunsuri-despre-tigla-tinichigerie', $page->slug);
        $this->assertTrue($page->is_published);
        $this->assertSame('Titlu SEO', $page->meta_title);
        $this->assertStringContainsString('<strong>lume</strong>', $page->body);
        $this->assertStringNotContainsString('script', $page->body);
        $this->assertStringNotContainsString('onclick', $page->body);
        $this->assertStringNotContainsString('javascript', $page->body);
    }

    public function test_duplicate_title_gets_a_suffixed_slug_and_explicit_duplicate_slug_is_rejected(): void
    {
        Page::factory()->create(['title' => 'Despre noi', 'slug' => 'despre-noi']);

        $this->asEditor();

        Livewire::test(CreatePage::class)
            ->fillForm(['title' => 'Despre noi', 'slug' => null, 'template' => 'default'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(Page::query()->where('slug', 'despre-noi-2')->exists());

        Livewire::test(CreatePage::class)
            ->fillForm(['title' => 'Altă pagină', 'slug' => 'despre-noi', 'template' => 'default'])
            ->call('create')
            ->assertHasFormErrors(['slug']);
    }

    public function test_edit_updates_page_with_blocks_and_legal_flags(): void
    {
        $page = Page::factory()->create(['title' => 'Termeni', 'slug' => 'termeni', 'is_published' => false]);

        $this->asEditor();

        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
            ->assertFormSet(['title' => 'Termeni', 'slug' => 'termeni'])
            ->fillForm([
                'title' => 'Termeni și condiții',
                'is_legal' => true,
                'needs_legal_review' => true,
                'blocks' => [
                    ['type' => 'steps', 'title' => 'Cum lucrăm', 'items' => [['title' => 'Constatare', 'text' => 'Verificăm dauna', 'icon' => 'camera']]],
                    ['type' => 'cta', 'title' => 'Sunați-ne', 'cta_label' => 'Contact', 'cta_url' => '/contact'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $page->refresh();

        $this->assertSame('Termeni și condiții', $page->title);
        $this->assertSame('termeni', $page->slug, 'Slug of an existing page must not change when the title changes.');
        $this->assertTrue($page->is_legal);
        $this->assertTrue($page->needs_legal_review);
        $this->assertCount(2, $page->blocks);
        $blocks = array_values($page->blocks);
        $this->assertSame('steps', $blocks[0]['type']);
        $this->assertSame('Constatare', array_values($blocks[0]['items'])[0]['title']);
        $this->assertSame('camera', array_values($blocks[0]['items'])[0]['icon']);
        $this->assertSame('/contact', $blocks[1]['cta_url']);
        $this->assertArrayNotHasKey('items', $blocks[1]);
    }

    public function test_publish_and_unpublish_actions(): void
    {
        $page = Page::factory()->create(['is_published' => false, 'published_at' => null]);

        $this->asEditor();

        Livewire::test(ListPages::class)->callTableAction('publish', $page);
        $this->assertTrue($page->refresh()->is_published);
        $this->assertNotNull($page->published_at);

        Livewire::test(ListPages::class)->callTableAction('unpublish', $page);
        $this->assertFalse($page->refresh()->is_published);

        Livewire::test(ListPages::class)->callTableBulkAction('enable_is_published', [$page]);
        $this->assertTrue($page->refresh()->is_published);
    }

    public function test_limited_role_is_denied(): void
    {
        $page = Page::factory()->create();

        $this->asLimited();

        $this->get(PageResource::getUrl('index'))->assertForbidden();
        $this->get(PageResource::getUrl('create'))->assertForbidden();
        $this->get(PageResource::getUrl('edit', ['record' => $page]))->assertForbidden();

        Livewire::test(ListPages::class)->assertForbidden();
        Livewire::test(CreatePage::class)->assertForbidden();
        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])->assertForbidden();
    }
}
