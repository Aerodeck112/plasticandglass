<?php

namespace Tests\Feature\Site;

use App\Models\BeforeAfter;
use App\Models\Faq;
use App\Models\GalleryAlbum;
use App\Models\GalleryItem;
use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\Redirect;
use App\Models\Service;
use PHPUnit\Framework\Attributes\DataProvider;

class RoutesTest extends SiteTestCase
{
    /** @return array<string, array{string}> */
    public static function staticPaths(): array
    {
        return [
            'home' => ['/'],
            'services' => ['/servicii'],
            'about' => ['/despre-noi'],
            'insurance' => ['/reparatii-prin-asigurare'],
            'claims' => ['/dosare-de-dauna'],
            'business' => ['/solutii-pentru-companii'],
            'fleets' => ['/flote-auto'],
            'portfolio' => ['/portofoliu'],
            'gallery' => ['/galerie-foto'],
            'before-after' => ['/inainte-si-dupa'],
            'blog' => ['/blog'],
            'faq' => ['/intrebari-frecvente'],
            'contact' => ['/contact'],
        ];
    }

    #[DataProvider('staticPaths')]
    public function test_every_fixed_page_renders_with_an_empty_database(string $path): void
    {
        $this->seedNamedPages();
        $response = $this->get($path);

        $response->assertOk();
        $response->assertSee('<html lang="ro"', false);
        $response->assertSee('<main', false);
        $this->assertSame(1, substr_count($response->getContent(), '<h1'), 'exactly one h1 on '.$path);
    }

    #[DataProvider('staticPaths')]
    public function test_fixed_pages_have_no_inline_styles_or_handlers(string $path): void
    {
        $this->seedNamedPages();
        $html = $this->get($path)->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/<[^>]+\sstyle\s*=/i', $html, 'inline style attribute on '.$path);
        $this->assertDoesNotMatchRegularExpression('/<[^>]+\son[a-z]+\s*=\s*["\']/i', $html, 'inline event handler on '.$path);
        $this->assertDoesNotMatchRegularExpression('/<style\b(?![^>]*\bnonce=)/i', $html, 'style element without nonce on '.$path);
        // Scripts: external files, JSON data blocks or nonce'd blocks only.
        preg_match_all('/<script\b([^>]*)>/i', $html, $scripts);
        foreach ($scripts[1] as $attributes) {
            $this->assertMatchesRegularExpression('/\b(src|nonce)=|type="application\/(ld\+)?json"/i', $attributes, 'inline script on '.$path);
        }
    }

    /** The five fixed-URL pages take their text from the CMS; without a published record they are a 404. */
    private function seedNamedPages(): void
    {
        foreach (['despre-noi', 'reparatii-prin-asigurare', 'dosare-de-dauna', 'solutii-pentru-companii', 'flote-auto'] as $slug) {
            Page::factory()->create(['slug' => $slug, 'title' => 'Titlu '.$slug, 'excerpt' => 'Rezumat.']);
        }
    }

    public function test_fixed_url_pages_without_a_published_cms_record_are_404(): void
    {
        Page::factory()->create(['slug' => 'flote-auto', 'title' => 'Flote', 'is_published' => false]);

        $this->get('/despre-noi')->assertNotFound();
        $this->get('/flote-auto')->assertNotFound();
    }

    public function test_service_page_shows_database_content(): void
    {
        $service = Service::factory()->create([
            'slug' => 'inlocuire-parbrize',
            'title' => 'Înlocuire parbrize',
            'excerpt' => 'Montaj în atelier.',
            'is_published' => true,
            'animation' => 'windshield',
            'process_steps' => [['title' => 'Demontăm parbrizul vechi', 'description' => 'Protejăm caroseria.']],
            'faqs' => [['question' => 'Cât durează montajul?', 'answer' => 'Depinde de model.']],
        ]);

        $this->get('/servicii')->assertOk()->assertSee('Înlocuire parbrize');
        $this->get('/servicii/'.$service->slug)
            ->assertOk()
            ->assertSee('Înlocuire parbrize')
            ->assertSee('Demontăm parbrizul vechi')
            ->assertSee('Cât durează montajul?')
            ->assertSee('data-pg-module="stepper"', false);
    }

    public function test_unpublished_service_is_404_for_guests_and_previewable_by_admins(): void
    {
        $service = Service::factory()->create(['slug' => 'polish', 'title' => 'Polish auto', 'is_published' => false]);

        $this->get('/servicii/polish')->assertNotFound();
        $this->get('/servicii/polish?preview=1')->assertNotFound();
        $this->get('/servicii')->assertOk()->assertDontSee('Polish auto');

        $this->actingAs($this->adminUser())
            ->get('/servicii/polish?preview=1')
            ->assertOk()
            ->assertSee('Polish auto')
            ->assertSee('noindex', false)
            ->assertSee(__('site.preview.banner'));
    }

    public function test_user_without_panel_permission_cannot_preview(): void
    {
        Service::factory()->create(['slug' => 'polish', 'is_published' => false]);
        $user = \App\Models\User::factory()->create(['is_active' => true]);

        $this->actingAs($user)->get('/servicii/polish?preview=1')->assertNotFound();
    }

    public function test_cms_page_via_catch_all_and_unpublished_is_404(): void
    {
        Page::factory()->create(['slug' => 'pagina-noua', 'title' => 'Pagină nouă', 'body' => '<p>Text din CMS.</p>']);
        Page::factory()->create(['slug' => 'ascunsa', 'title' => 'Ascunsă', 'is_published' => false]);

        $this->get('/pagina-noua')->assertOk()->assertSee('Pagină nouă')->assertSee('Text din CMS.');
        $this->get('/ascunsa')->assertNotFound();
        $this->get('/nu-exista')->assertNotFound()->assertSee(__('site.404.title'));
    }

    public function test_page_blocks_render_and_body_html_is_sanitised(): void
    {
        Page::factory()->create([
            'slug' => 'cu-blocuri',
            'title' => 'Cu blocuri',
            'body' => '<p>Corp</p><script>alert(1)</script><p onclick="x()">Clic</p>',
            'blocks' => [
                ['type' => 'text', 'data' => ['heading' => 'Titlu bloc', 'html' => '<p>Paragraf bloc</p>']],
                ['type' => 'cta', 'data' => ['heading' => 'Hai la atelier', 'text' => 'Detalii', 'button_label' => 'Scrie-ne', 'button_url' => '/contact']],
                ['type' => 'faq', 'data' => ['heading' => 'Întrebări', 'items' => [['question' => 'De ce?', 'answer' => 'De aceea.']]]],
            ],
        ]);

        $this->get('/cu-blocuri')
            ->assertOk()
            ->assertSee('Titlu bloc')->assertSee('Paragraf bloc')->assertSee('Hai la atelier')->assertSee('Scrie-ne')->assertSee('De ce?')
            ->assertDontSee('alert(1)', false)
            ->assertDontSee('onclick', false);
    }

    public function test_legal_page_hides_review_notice_publicly(): void
    {
        Page::factory()->create([
            'slug' => 'termeni-si-conditii', 'title' => 'Termeni și condiții', 'template' => 'legal',
            'is_legal' => true, 'needs_legal_review' => true, 'body' => '<h2>Art. 1</h2><p>Text.</p>',
        ]);

        $this->get('/termeni-si-conditii')->assertOk()->assertSee('Termeni și condiții')->assertDontSee(__('site.legal.review_title'));
    }

    public function test_legal_review_notice_is_shown_only_in_admin_preview(): void
    {
        Page::factory()->create([
            'slug' => 'politica-cookies', 'title' => 'Politica de cookie-uri', 'template' => 'legal',
            'is_legal' => true, 'needs_legal_review' => true, 'is_published' => false,
        ]);

        $this->get('/politica-cookies')->assertNotFound();
        $this->actingAs($this->adminUser())->get('/politica-cookies?preview=1')->assertOk()->assertSee(__('site.legal.review_title'));
    }

    public function test_service_and_article_pages_link_to_related_content(): void
    {
        $parbriz = Service::factory()->create(['slug' => 'inlocuire-parbriz', 'title' => 'Înlocuire parbriz', 'is_published' => true, 'sort_order' => 9]);
        Service::factory()->create(['slug' => 'reparatie-parbriz', 'title' => 'Reparație parbriz', 'short_title' => 'Reparație parbriz', 'is_published' => true, 'sort_order' => 8]);
        Service::factory()->create(['slug' => 'diagnosticare-auto', 'title' => 'Diagnosticare auto', 'short_title' => 'Diagnosticare auto', 'is_published' => true, 'sort_order' => 1]);
        $post = Post::factory()->create(['slug' => 'cand-se-inlocuieste-un-parbriz', 'title' => 'Când se înlocuiește un parbriz', 'status' => 'published', 'published_at' => now()->subDay(), 'body' => '<p>Text.</p>']);
        Post::factory()->create(['slug' => 'intretinerea-flotei', 'title' => 'Întreținerea flotei', 'status' => 'published', 'published_at' => now()->subHour(), 'body' => '<p>Text.</p>']);

        // Service page: the related service comes first although it sorts last; the article on the same topic is linked, the unrelated one is not.
        $this->get(route('site.services.show', $parbriz->slug))->assertOk()
            ->assertSeeInOrder([__('site.services.others_title'), 'Reparație parbriz', 'Diagnosticare auto'])
            ->assertSee(__('site.services.articles_title'))
            ->assertSee('Când se înlocuiește un parbriz')
            ->assertDontSee('Întreținerea flotei');

        // Article page: services on the same topic are suggested.
        $this->get(route('site.blog.show', $post->slug))->assertOk()
            ->assertSee(__('site.blog.related_services'))
            ->assertSee(route('site.services.show', 'inlocuire-parbriz'), false);
    }

    public function test_schedule_note_is_shown_with_the_schedule_and_never_alone(): void
    {
        $this->company(['schedule_note' => 'Sâmbăta lucrăm doar cu programare.']);
        $this->get('/contact')->assertOk()->assertDontSee('Sâmbăta lucrăm doar cu programare.');

        $this->company(['schedule' => "Luni–Vineri 08:00–17:00"]);
        $this->get('/contact')->assertOk()->assertSee('Sâmbăta lucrăm doar cu programare.');
    }

    public function test_stored_redirect_is_followed_for_unknown_paths(): void
    {
        Redirect::factory()->create(['from_path' => '/servicii-vechi', 'to_url' => '/servicii', 'status_code' => 301, 'is_active' => true]);

        $this->get('/servicii-vechi')->assertStatus(301)->assertRedirect('/servicii');
    }

    public function test_stored_redirect_to_an_external_host_is_never_issued_by_the_page_catch_all(): void
    {
        Redirect::factory()->create(['from_path' => '/promo-extern', 'to_url' => 'https://evil.example/phish', 'status_code' => 301, 'is_active' => true]);
        Redirect::factory()->create(['from_path' => '/promo-extern-2', 'to_url' => '//evil.example/phish', 'status_code' => 302, 'is_active' => true]);

        $this->get('/promo-extern')->assertNotFound();
        $this->get('/promo-extern-2')->assertNotFound();
    }

    public function test_portfolio_blog_faq_gallery_and_before_after_show_published_content_only(): void
    {
        $item = PortfolioItem::factory()->create(['slug' => 'lucrare-a', 'title' => 'Lucrare A', 'is_published' => true]);
        PortfolioItem::factory()->create(['slug' => 'lucrare-b', 'title' => 'Lucrare B', 'is_published' => false]);
        $post = Post::factory()->create(['slug' => 'articol-a', 'title' => 'Articol A', 'status' => 'published', 'published_at' => now()->subDay(), 'body' => '<p>Conținut articol.</p>']);
        Post::factory()->create(['slug' => 'articol-b', 'title' => 'Articol B', 'status' => 'draft']);
        Faq::factory()->create(['question' => 'Întrebare vizibilă?', 'answer' => 'Da.', 'is_published' => true]);
        Faq::factory()->create(['question' => 'Întrebare ascunsă?', 'answer' => 'Nu.', 'is_published' => false]);
        $album = GalleryAlbum::factory()->create(['title' => 'Album atelier', 'is_published' => true]);
        GalleryItem::factory()->create(['album_id' => $album->id, 'media_id' => $this->media()->id]);
        BeforeAfter::factory()->create([
            'title' => 'Aripă refăcută', 'is_published' => true, 'is_illustrative' => true,
            'before_media_id' => $this->media()->id, 'after_media_id' => $this->media()->id,
        ]);

        $this->get('/portofoliu')->assertOk()->assertSee('Lucrare A')->assertDontSee('Lucrare B');
        $this->get('/portofoliu/'.$item->slug)->assertOk()->assertSee('Lucrare A');
        $this->get('/portofoliu/lucrare-b')->assertNotFound();
        $this->get('/blog')->assertOk()->assertSee('Articol A')->assertDontSee('Articol B');
        $this->get('/blog/'.$post->slug)->assertOk()->assertSee('Conținut articol.');
        $this->get('/blog/articol-b')->assertNotFound();
        $this->get('/intrebari-frecvente')->assertOk()->assertSee('Întrebare vizibilă?')->assertDontSee('Întrebare ascunsă?');
        $this->get('/galerie-foto')->assertOk()->assertSee('Album atelier')->assertSee('<picture', false);
        $this->get('/inainte-si-dupa')->assertOk()->assertSee('Aripă refăcută')->assertSee(__('site.ba.illustrative'))->assertSee('role="slider"', false);
    }
}
