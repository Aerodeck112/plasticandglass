<?php

namespace Tests\Feature\Content;

use App\Enums\PostStatus;
use App\Models\BeforeAfter;
use App\Models\Faq;
use App\Models\GalleryAlbum;
use App\Models\GalleryItem;
use App\Models\HomeSection;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Slide;
use App\Models\Testimonial;
use App\Support\Settings;
use Database\Seeders\BaseDataSeeder;
use Database\Seeders\InitialContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InitialContentSeederTest extends TestCase
{
    use RefreshDatabase;

    private const MODELS = [
        Media::class, Service::class, Page::class, Slide::class, HomeSection::class, Menu::class, MenuItem::class, Faq::class,
        GalleryAlbum::class, GalleryItem::class, BeforeAfter::class, PortfolioItem::class, PostCategory::class, Post::class,
        Redirect::class, Testimonial::class, Setting::class,
    ];

    /**
     * @return array<class-string, int>
     */
    private function counts(): array
    {
        $counts = [];

        foreach (self::MODELS as $model) {
            $counts[$model] = $model::query()->count();
        }

        return $counts;
    }

    public function test_seeder_with_photos_is_idempotent_and_seeds_the_expected_content(): void
    {
        Storage::fake('public');
        $this->seed(BaseDataSeeder::class);

        $this->seed(InitialContentSeeder::class);
        $first = $this->counts();

        $this->seed(InitialContentSeeder::class);
        $this->assertSame($first, $this->counts(), 'a second run must not create anything');

        $this->assertSame(23, $first[Media::class]);
        $this->assertSame(12, $first[Service::class]);
        $this->assertSame(10, Service::query()->where('is_published', true)->count());
        $this->assertEqualsCanonicalizing(['climatizare-auto', 'electrica-auto'], Service::query()->where('is_published', false)->pluck('slug')->all());
        $this->assertSame(5, $first[Slide::class]);
        $this->assertSame(13, $first[HomeSection::class]);
        $this->assertSame(10, $first[Post::class]);
        $this->assertSame(0, $first[Testimonial::class], 'no testimonials are ever seeded');
        $this->assertSame(4, $first[GalleryAlbum::class]);

        // Every photo has a Romanian alt text and exists on the public disk.
        foreach (Media::query()->get() as $media) {
            $this->assertNotEmpty($media->alt, $media->filename);
            Storage::disk('public')->assertExists($media->path);
        }

        $pair = BeforeAfter::query()->sole();
        $this->assertFalse($pair->is_illustrative);
        $this->assertNotNull($pair->before_media_id);
        $this->assertNotSame($pair->before_media_id, $pair->after_media_id);
        $this->assertSame(1, PortfolioItem::query()->where('is_published', true)->count());
        $this->assertNotEmpty(HomeSection::query()->where('key', 'workshop')->sole()->content['media_ids']);
    }

    public function test_blog_articles_are_ai_flagged_drafts_of_the_required_length(): void
    {
        $this->seedWithoutMedia();

        $posts = Post::query()->get();
        $this->assertCount(10, $posts);

        foreach ($posts as $post) {
            $this->assertSame(PostStatus::Draft, $post->status, $post->slug);
            $this->assertTrue($post->ai_generated, $post->slug);
            $this->assertNull($post->published_at);
            $this->assertNotNull($post->category_id);
            $words = count(preg_split('/\s+/u', trim(html_entity_decode(strip_tags($post->body)))));
            $this->assertGreaterThanOrEqual(700, $words, $post->slug);
            $this->assertLessThanOrEqual(1100, $words, $post->slug);
        }
    }

    public function test_confirmed_company_identity_is_seeded_and_unknown_facts_stay_empty(): void
    {
        $this->seedWithoutMedia();
        $settings = app(Settings::class);

        $this->assertSame('PLASTIC AND GLASS ROMANIA SRL', $settings->get('company.legal_name'));
        $this->assertSame('15035074', $settings->get('company.cui'));
        $this->assertSame('J2002000981264', $settings->get('company.reg_com'));
        $this->assertSame('ROONRC.J2002000981264', $settings->get('company.euid'));
        $this->assertSame('2002-11-22', $settings->get('company.founded_on'));

        foreach (['company.schedule', 'company.postal_code', 'company.whatsapp', 'company.geo_lat', 'company.geo_lng', 'company.vat_rate', 'company.iban'] as $key) {
            $this->assertNull($settings->get($key), $key);
        }

        $this->assertFalse((bool) $settings->get('analytics.advanced_consent_mode'));
        $this->assertFalse((bool) $settings->get('seo.aggregate_rating_enabled'));
        $this->assertFalse((bool) $settings->get('analytics.meta_capi_enabled'));
    }

    public function test_seeder_never_overwrites_what_the_administrator_changed(): void
    {
        $this->seed(BaseDataSeeder::class);
        app(Settings::class)->set('company.phone', '+40 365 000 000');
        $this->seedWithoutMedia(base: false);

        Service::query()->where('slug', 'vopsitorie-auto')->update(['title' => 'Titlu editat']);
        Page::query()->where('slug', 'termeni-si-conditii')->update(['body' => '<p>Text revizuit de avocat.</p>', 'needs_legal_review' => false]);
        MenuItem::query()->where('label', 'Portofoliu')->delete();
        $items = MenuItem::query()->count();

        $this->seedWithoutMedia(base: false);

        $this->assertSame('+40 365 000 000', app(Settings::class)->get('company.phone'));
        $this->assertSame('Titlu editat', Service::query()->where('slug', 'vopsitorie-auto')->value('title'));
        $this->assertSame('<p>Text revizuit de avocat.</p>', Page::query()->where('slug', 'termeni-si-conditii')->value('body'));
        $this->assertSame($items, MenuItem::query()->count());
    }

    public function test_legal_pages_are_published_complete_and_flagged_for_review(): void
    {
        $this->seedWithoutMedia();

        $legal = Page::query()->where('is_legal', true)->get()->keyBy('slug');
        $this->assertEqualsCanonicalizing(
            ['politica-de-confidentialitate', 'politica-cookies', 'termeni-si-conditii', 'drepturile-tale-gdpr'],
            $legal->keys()->all(),
        );

        foreach ($legal as $slug => $page) {
            $this->assertTrue($page->is_published, $slug);
            $this->assertTrue($page->needs_legal_review, $slug);
            $this->assertStringNotContainsString('{{', $page->body, $slug);
            $this->assertStringNotContainsString('[', strip_tags($page->body), $slug.': no bracketed placeholders');
            $this->assertStringContainsString('PLASTIC AND GLASS ROMANIA SRL', $page->body, $slug);
        }

        $privacy = $legal['politica-de-confidentialitate']->body;
        foreach (['15035074', 'J2002000981264', 'ROONRC.J2002000981264', 'Strada Livezeni 2', 'plasticandglass@yahoo.com', 'ANSPDCP', '/gdpr/cerere', 'art. 6 alin. (1)'] as $needle) {
            $this->assertStringContainsString($needle, $privacy, $needle);
        }

        $cookies = $legal['politica-cookies']->body;
        foreach ([config('session.cookie'), 'XSRF-TOKEN', 'pg_consent', 'pg_attr', '506/2004'] as $needle) {
            $this->assertStringContainsString($needle, $cookies, $needle);
        }

        $terms = $legal['termeni-si-conditii']->body;
        foreach (['anpc.ro', 'reclamatiisal.anpc.ro', 'consumer-redress.ec.europa.eu'] as $needle) {
            $this->assertStringContainsString($needle, $terms, $needle);
        }

        $footer = Menu::query()->where('key', 'footer-legal')->sole()->allItems()->pluck('url')->all();
        foreach (['/politica-de-confidentialitate', '/politica-cookies', '/termeni-si-conditii', '#setari-cookie', 'https://anpc.ro/', 'https://reclamatiisal.anpc.ro/'] as $url) {
            $this->assertContains($url, $footer);
        }
    }

    public function test_redirect_map_is_imported_without_patterns_or_self_redirects(): void
    {
        $this->seedWithoutMedia();

        $this->assertSame('/servicii/vopsitorie-auto', Redirect::query()->where('from_path', '/vopsitorie-auto')->value('to_url'));
        $this->assertSame(410, Redirect::query()->where('from_path', '/crm')->value('status_code'));
        $this->assertSame(0, Redirect::query()->whereColumn('from_path', 'to_url')->count());
        $this->assertSame(0, Redirect::query()->where('from_path', 'like', '%{%')->orWhere('from_path', 'like', '%*%')->count());
        $this->assertNull(Redirect::query()->where('from_path', '/despre-noi')->first(), 'same path after slash normalisation');
    }

    private function seedWithoutMedia(bool $base = true): void
    {
        if ($base) {
            $this->seed(BaseDataSeeder::class);
        }

        InitialContentSeeder::$withMedia = false;

        try {
            $this->seed(InitialContentSeeder::class);
        } finally {
            InitialContentSeeder::$withMedia = true;
        }
    }
}
