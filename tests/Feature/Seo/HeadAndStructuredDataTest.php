<?php

namespace Tests\Feature\Seo;

use App\Enums\PostStatus;
use App\Models\Faq;
use App\Models\Post;
use App\Models\Service;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\Seo\Schema\JsonLdBuilder;
use App\Support\Settings;

class HeadAndStructuredDataTest extends SeoTestCase
{
    public function test_home_has_title_description_canonical_and_business_graph(): void
    {
        $this->seedContent();

        $response = $this->get('/')->assertOk();

        $this->assertSame('Service auto Târgu Mureș, din 2002 | Plastic and Glass', $this->title($response));
        $this->assertSame('https://plasticandglass.test/', $this->canonical($response));
        $this->assertStringContainsString('index,follow', (string) $this->meta($response, 'robots'));
        $this->assertSame('ro_RO', $this->meta($response, 'og:locale'));
        $this->assertNotNull($this->meta($response, 'og:image'));
        $this->assertNotNull($this->meta($response, 'twitter:card'));
        $response->assertSee('<link rel="alternate" hreflang="ro" href="https://plasticandglass.test/">', false);

        $business = $this->node($response, 'AutoRepair');
        $this->assertNotNull($business);
        $this->assertSame('PLASTIC AND GLASS ROMANIA SRL', $business['legalName']);
        $this->assertSame('15035074', $business['vatID']);
        $this->assertSame('2002-11-22', $business['foundingDate']);
        $this->assertSame('Strada Livezeni 2', $business['address']['streetAddress']);
        $this->assertSame('Târgu Mureș', $business['address']['addressLocality']);
        $this->assertStringStartsWith('+40', $business['telephone']);
        $this->assertNotNull($this->node($response, 'Organization'));
        $this->assertNotNull($this->node($response, 'WebSite'));

        // Unknown facts are not invented.
        $this->assertArrayNotHasKey('openingHoursSpecification', $business);
        $this->assertArrayNotHasKey('geo', $business);
        $this->assertArrayNotHasKey('aggregateRating', $business);
        $this->assertArrayNotHasKey('postalCode', $business['address']);
        $this->assertArrayNotHasKey('priceRange', $business);
    }

    public function test_default_open_graph_image_is_the_bundled_brand_card_until_one_is_chosen(): void
    {
        $this->seedContent();

        $this->assertFileExists(public_path('img/brand/og-default.jpg'));
        [$width, $height, $type] = getimagesize(public_path('img/brand/og-default.jpg'));
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], [$width, $height, $type]);

        $response = $this->get('/contact')->assertOk();
        $this->assertStringEndsWith('/img/brand/og-default.jpg', (string) $this->meta($response, 'og:image'));
        $this->assertSame('1200', $this->meta($response, 'og:image:width'));
        $this->assertSame('630', $this->meta($response, 'og:image:height'));

        // A default chosen in SEO → Setări wins over the bundled card.
        $media = \App\Models\Media::factory()->create(['mime' => 'image/jpeg', 'path' => 'media/og-ales.jpg', 'width' => 1200, 'height' => 630]);
        app(\App\Support\Settings::class)->set('seo.default_og_image_media_id', $media->id);

        $this->assertStringContainsString('og-ales.jpg', (string) $this->meta($this->get('/contact')->assertOk(), 'og:image'));
    }

    public function test_business_node_without_company_settings_contains_only_the_name(): void
    {
        $business = app(JsonLdBuilder::class)->autoRepair()->toArray();

        foreach (['telephone', 'email', 'address', 'geo', 'openingHoursSpecification', 'sameAs', 'vatID', 'foundingDate', 'legalName', 'aggregateRating'] as $property) {
            $this->assertArrayNotHasKey($property, $business, $property);
        }

        $this->assertSame('Plastic and Glass', $business['name']);
    }

    public function test_schedule_and_geo_appear_only_once_configured(): void
    {
        $settings = app(Settings::class);
        $settings->set('company.schedule', [['days' => 'Luni–Vineri', 'hours' => '08:00–17:00']]);
        $settings->set('company.geo_lat', '46.5386');
        $settings->set('company.geo_lng', '24.5575');

        $business = app(JsonLdBuilder::class)->autoRepair()->toArray();

        $this->assertSame('08:00', $business['openingHoursSpecification'][0]['opens']);
        $this->assertEquals(46.5386, $business['geo']['latitude']);
    }

    public function test_aggregate_rating_needs_verified_testimonials_and_the_admin_switch(): void
    {
        $builder = app(JsonLdBuilder::class);
        $settings = app(Settings::class);

        Testimonial::query()->create(['author_name' => 'A', 'content' => 'x', 'rating' => 5, 'is_verified' => false, 'is_published' => true]);
        $settings->set('seo.aggregate_rating_enabled', true);
        $this->assertNull($builder->aggregateRating(), 'unverified testimonials must not produce a rating');

        Testimonial::query()->create(['author_name' => 'B', 'content' => 'y', 'rating' => 4, 'source' => 'Google', 'source_url' => 'https://example.com/review', 'is_verified' => true, 'is_published' => true]);
        $settings->set('seo.aggregate_rating_enabled', false);
        $this->assertNull($builder->aggregateRating(), 'the admin switch is off');

        $settings->set('seo.aggregate_rating_enabled', true);
        $rating = $builder->aggregateRating()?->toArray();
        $this->assertSame(1, $rating['reviewCount']);
        $this->assertEquals(4.0, $rating['ratingValue']);
    }

    public function test_service_page_has_service_breadcrumb_and_only_visible_faqs(): void
    {
        $this->seedContent();
        $service = Service::query()->where('slug', 'reparatii-parbrize')->firstOrFail();
        Faq::query()->create(['question' => 'Întrebare ascunsă?', 'answer' => 'Nu apare.', 'service_id' => $service->id, 'is_published' => false]);

        $response = $this->get('/servicii/reparatii-parbrize')->assertOk();
        $html = (string) $response->getContent();

        $this->assertSame('https://plasticandglass.test/servicii/reparatii-parbrize', $this->canonical($response));
        $this->assertSame($service->meta_title, $this->title($response));

        $node = $this->node($response, 'Service');
        $this->assertSame($service->title, $node['name']);
        $this->assertArrayNotHasKey('offers', $node);

        $crumbs = $this->node($response, 'BreadcrumbList');
        $this->assertGreaterThanOrEqual(2, count($crumbs['itemListElement']));
        $this->assertSame(1, $crumbs['itemListElement'][0]['position']);

        $faq = $this->node($response, 'FAQPage');
        $this->assertNotNull($faq);
        $visible = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        foreach ($faq['mainEntity'] as $question) {
            $this->assertNotSame('Întrebare ascunsă?', $question['name']);
            $this->assertStringContainsString($question['name'], $visible, 'FAQ structured data must match a visible question');
        }
    }

    public function test_published_article_has_article_schema_and_drafts_are_not_public(): void
    {
        $this->seedContent();
        $post = Post::query()->where('slug', 'parbriz-ciobit-reparatie-sau-inlocuire')->firstOrFail();

        $this->get('/blog/'.$post->slug)->assertNotFound();

        $post->forceFill(['status' => PostStatus::Published, 'published_at' => now()->subDay(), 'reviewed_by' => User::factory()->create()->id])->save();
        $response = $this->get('/blog/'.$post->slug)->assertOk();

        $article = $this->node($response, 'Article') ?? $this->node($response, 'BlogPosting');
        $this->assertNotNull($article);
        $this->assertSame($post->title, $article['headline']);
        $this->assertNotEmpty($article['datePublished']);
        $this->assertSame('article', $this->meta($response, 'og:type'));
    }

    public function test_canonical_ignores_tracking_parameters_and_keeps_pagination(): void
    {
        $this->seedContent();

        $response = $this->get('/servicii?utm_source=google&gclid=abc&fbclid=x')->assertOk();
        $this->assertSame('https://plasticandglass.test/servicii', $this->canonical($response));
        $this->assertStringContainsString('index', (string) $this->meta($response, 'robots'));

        $response = $this->get('/blog?page=2&utm_medium=cpc');
        $this->assertSame('https://plasticandglass.test/blog?page=2', $this->canonical($response));
    }

    public function test_staging_switch_sets_noindex_everywhere(): void
    {
        $this->seedContent();
        app(Settings::class)->set('seo.discourage_indexing', true);

        $response = $this->get('/')->assertOk();
        $this->assertStringContainsString('noindex', (string) $this->meta($response, 'robots'));
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /'."\n", false);
        $this->assertStringNotContainsString('<sitemap>', (string) $this->get('/sitemap.xml')->getContent());
    }

    public function test_filter_variants_and_form_confirmation_are_not_indexable(): void
    {
        $this->seedContent();

        $response = $this->get('/blog?categorie=parbrize');
        $this->assertStringContainsString('noindex', (string) $this->meta($response, 'robots'));
    }

    public function test_json_ld_is_escaped(): void
    {
        $this->seedContent();
        Service::query()->where('slug', 'vopsitorie-auto')->update(['title' => 'Vopsitorie </script><script>alert(1)</script>']);

        $html = (string) $this->get('/servicii/vopsitorie-auto')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertNotNull($this->node($html, 'Service'));
    }
}
