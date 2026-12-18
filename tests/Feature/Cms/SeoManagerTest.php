<?php

namespace Tests\Feature\Cms;

use App\Enums\PostStatus;
use App\Filament\Pages\Cms\SeoManager;
use App\Models\AuditLog;
use App\Models\Media;
use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\Service;
use App\Services\Seo\RobotsTxt;
use Livewire\Livewire;

class SeoManagerTest extends CmsTestCase
{
    protected function row(string $key): array
    {
        return collect(Livewire::test(SeoManager::class)->instance()->getRows())->firstWhere('key', $key);
    }

    public function test_lists_pages_services_posts_and_portfolio_with_lengths_and_warnings(): void
    {
        $good = Page::factory()->create([
            'title' => 'Despre noi',
            'meta_title' => 'Despre atelierul nostru de reparații auto',            // 40 chars
            'meta_description' => str_repeat('Descriere corectă a paginii. ', 4),      // ~116 chars
            'robots' => null,
        ]);
        $missing = Service::factory()->create(['title' => 'Vopsitorie', 'meta_title' => null, 'meta_description' => null, 'robots' => null]);
        $long = Post::factory()->create([
            'title' => 'Articol',
            'status' => PostStatus::Draft,
            'meta_title' => str_repeat('Titlu foarte lung ', 5),
            'meta_description' => str_repeat('x', 200),
        ]);
        $dupA = PortfolioItem::factory()->create(['title' => 'Lucrare A', 'meta_title' => 'Același titlu SEO pentru două lucrări', 'meta_description' => str_repeat('Aceeași descriere. ', 5), 'robots' => 'noindex,follow']);
        $dupB = PortfolioItem::factory()->create(['title' => 'Lucrare B', 'meta_title' => 'Același titlu SEO pentru două lucrări', 'meta_description' => str_repeat('Aceeași descriere. ', 5)]);

        $this->asEditor();

        $this->get(SeoManager::getUrl())
            ->assertOk()
            ->assertSee('Despre noi')
            ->assertSee('Vopsitorie')
            ->assertSee('Lucrare A')
            ->assertSee('Titlu duplicat')
            ->assertSee('Setări SEO globale');

        $goodRow = $this->row('page-'.$good->id);
        $this->assertSame([], $goodRow['warnings']);
        $this->assertSame(mb_strlen('Despre atelierul nostru de reparații auto'), $goodRow['title_length']);
        $this->assertNotNull($goodRow['edit_url']);

        $missingRow = $this->row('service-'.$missing->id);
        $this->assertContains('Titlu SEO lipsă (se folosește titlul)', $missingRow['warnings']);
        $this->assertContains('Descriere lipsă', $missingRow['warnings']);
        $this->assertContains('Titlu prea scurt', $missingRow['warnings']);

        $longRow = $this->row('post-'.$long->id);
        $this->assertContains('Titlu prea lung', $longRow['warnings']);
        $this->assertContains('Descriere prea lungă', $longRow['warnings']);
        $this->assertFalse($longRow['published']);
        $this->assertGreaterThan(160, $longRow['description_length']);

        foreach ([$dupA, $dupB] as $item) {
            $row = $this->row('portfolio-'.$item->id);
            $this->assertContains('Titlu duplicat', $row['warnings']);
            $this->assertContains('Descriere duplicată', $row['warnings']);
        }

        $this->assertContains('Exclusă din indexare (noindex)', $this->row('portfolio-'.$dupA->id)['warnings']);

        // Filters.
        $component = Livewire::test(SeoManager::class)->set('type', 'portfolio');
        $this->assertSame(['portfolio'], collect($component->instance()->getRows())->pluck('type')->unique()->values()->all());

        $component = Livewire::test(SeoManager::class)->set('onlyIssues', true);
        $this->assertNotContains('page-'.$good->id, collect($component->instance()->getRows())->pluck('key')->all());

        $component = Livewire::test(SeoManager::class)->set('search', 'vopsit');
        $this->assertSame(['service-'.$missing->id], collect($component->instance()->getRows())->pluck('key')->all());
    }

    public function test_inline_edit_updates_the_seo_fields_of_a_record(): void
    {
        $service = Service::factory()->create(['title' => 'Vopsitorie', 'meta_title' => null, 'meta_description' => null]);
        $image = Media::factory()->create();
        $this->asEditor();

        Livewire::test(SeoManager::class)
            ->mountAction('editSeo', ['type' => 'service', 'id' => $service->id])
            ->assertMountedActionModalSee('SEO: Vopsitorie')
            ->fillForm([
                'meta_title' => '  Vopsitorie auto în cabină profesională  ',
                'meta_description' => 'Descriere SEO scrisă de mână pentru pagina serviciului de vopsitorie auto.',
                'robots' => 'noindex,follow',
                'og_image_media_id' => $image->id,
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified();

        $service->refresh();
        $this->assertSame('Vopsitorie auto în cabină profesională', $service->meta_title);
        $this->assertSame('noindex,follow', $service->robots);
        $this->assertSame($image->id, $service->og_image_media_id);

        // Over-long values and unsafe canonical URLs are refused.
        Livewire::test(SeoManager::class)
            ->mountAction('editSeo', ['type' => 'service', 'id' => $service->id])
            ->fillForm(['meta_title' => str_repeat('x', 300), 'canonical_url' => 'javascript:alert(1)'])
            ->callMountedAction()
            ->assertHasFormErrors(['meta_title', 'canonical_url']);

        $this->assertSame('Vopsitorie auto în cabină profesională', $service->refresh()->meta_title);
    }

    public function test_global_settings_are_saved_in_the_seo_group(): void
    {
        $image = Media::factory()->create();
        $this->asEditor();

        Livewire::test(SeoManager::class)
            ->callAction('settings', data: [
                'title_suffix' => ' | Atelier',
                'default_meta_title' => 'Titlul primei pagini',
                'default_meta_description' => 'Descriere implicită.',
                'default_og_image_media_id' => $image->id,
                'allow_indexing' => false,
                'llms_txt_enabled' => false,
                'google_site_verification' => 'abc-DEF_123',
                'area_served' => '',
                'aggregate_rating_enabled' => false,
                'robots_extra_disallow' => ['/cautare', '/intern/*', '/cautare'],
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame(' | Atelier', settings('seo.title_suffix'));
        $this->assertSame('Titlul primei pagini', settings('seo.default_meta_title'));
        $this->assertSame($image->id, (int) settings('seo.default_og_image_media_id'));
        $this->assertTrue((bool) settings('seo.discourage_indexing'));
        $this->assertFalse((bool) settings('seo.llms_txt_enabled'));
        $this->assertSame('abc-DEF_123', settings('seo.google_site_verification'));
        $this->assertNull(settings('seo.area_served'));
        $this->assertSame(['/cautare', '/intern/*'], settings('seo.robots_extra_disallow'));
        $this->assertTrue(AuditLog::query()->where('action', 'seo.settings_updated')->exists());

        // The form is pre-filled from the stored values.
        Livewire::test(SeoManager::class)
            ->mountAction('settings')
            ->assertActionDataSet(['title_suffix' => ' | Atelier', 'allow_indexing' => false, 'google_site_verification' => 'abc-DEF_123']);

        // A pasted <meta> tag is refused.
        Livewire::test(SeoManager::class)
            ->callAction('settings', data: ['google_site_verification' => '<meta name="google-site-verification" content="x">'])
            ->assertHasActionErrors(['google_site_verification']);

        Livewire::test(SeoManager::class)
            ->callAction('settings', data: ['robots_extra_disallow' => ["/ok\nAllow: /admin"]])
            ->assertHasActionErrors();

        $this->assertSame(['/cautare', '/intern/*'], settings('seo.robots_extra_disallow'));

        // The public robots.txt (Site team) reads the same keys.
        settings()->set('seo.discourage_indexing', false);
        $this->assertStringContainsString('Disallow: /intern/*', app(RobotsTxt::class)->render());
    }

    public function test_access_is_gated_by_seo_permissions(): void
    {
        $service = Service::factory()->create(['meta_title' => 'Titlu vechi']);

        $this->asLimited();
        $this->assertFalse(SeoManager::canAccess());
        $this->get(SeoManager::getUrl())->assertForbidden();

        $viewer = $this->userWithRole('limited');
        $viewer->givePermissionTo('seo.view');
        $this->actingAs($viewer);

        $this->get(SeoManager::getUrl())->assertOk();

        Livewire::test(SeoManager::class)
            ->assertActionHidden('settings')
            ->assertActionHidden('editSeo', ['type' => 'service', 'id' => $service->id]);

        $this->assertSame('Titlu vechi', $service->refresh()->meta_title);
    }
}
