<?php

namespace Tests\Feature\Site;

use App\Models\HomeSection;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Service;
use App\Models\Slide;
use App\Models\Testimonial;
use Illuminate\Support\Carbon;

class HomeAndLayoutTest extends SiteTestCase
{
    public function test_home_without_content_or_company_data_prints_no_placeholders(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('href="tel:"', $html);
        $this->assertStringNotContainsString('href="mailto:"', $html);
        $this->assertStringNotContainsString('wa.me', $html);
        $this->assertStringNotContainsString('Lorem', $html);
        $this->assertStringNotContainsString('CUI', $html);
        $this->assertStringNotContainsString(__('site.home.reviews.title'), $html);
        $this->assertStringNotContainsString('<iframe', $html);
    }

    public function test_company_data_from_settings_is_rendered(): void
    {
        $this->company([
            'legal_name' => 'FIRMA TEST SRL', 'cui' => '123456', 'phone' => '+40 700 000 001',
            'email' => 'contact@example.test', 'address' => 'Strada Exemplu nr. 1', 'city' => 'Orașul Test',
        ]);

        $this->get('/contact')->assertOk()
            ->assertSee('href="tel:+40700000001"', false)
            ->assertSee('mailto:contact@example.test', false)
            ->assertSee('Strada Exemplu nr. 1')
            ->assertSee('FIRMA TEST SRL');
    }

    public function test_years_of_activity_are_computed_from_founding_date(): void
    {
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->company(['founded_on' => '2002-11-22']);
        Slide::factory()->create(['title' => 'Titlu slide', 'is_active' => true]);
        \App\Models\Page::factory()->create(['slug' => 'despre-noi', 'title' => 'Despre noi']);

        $this->get('/')->assertOk()->assertSee('2002')->assertSee('24 de ani');

        Carbon::setTestNow('2028-12-01 10:00:00');
        $this->app->forgetScopedInstances();
        $this->get('/despre-noi')->assertOk()->assertSee('>26<', false)->assertSee('de ani de activitate, din 2002');
        Carbon::setTestNow();
    }

    public function test_no_activity_stat_without_founding_date(): void
    {
        $this->get('/')->assertOk()->assertDontSee('de ani');
    }

    public function test_slides_render_picture_with_responsive_sources_and_service_cta(): void
    {
        $service = Service::factory()->create(['slug' => 'parbrize', 'title' => 'Parbrize', 'is_published' => true]);
        Slide::factory()->create([
            'title' => 'Parbriz lovit?', 'text' => 'Îl evaluăm.', 'cta_label' => 'Solicită evaluare', 'cta_url' => '/cerere-oferta',
            'media_id' => $this->media()->id, 'service_id' => $service->id, 'is_active' => true, 'sort_order' => 1,
        ]);
        Slide::factory()->create(['title' => 'Slide inactiv', 'is_active' => false]);

        $this->get('/')->assertOk()
            ->assertSee('Parbriz lovit?')
            ->assertSee('Solicită evaluare')
            ->assertSee('<picture', false)
            ->assertSee('type="image/webp"', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertDontSee('Slide inactiv');
    }

    public function test_reviews_show_only_published_verified_testimonials(): void
    {
        HomeSection::factory()->create(['key' => 'reviews', 'title' => 'Ce spun clienții', 'is_visible' => true]);
        Testimonial::factory()->create(['author_name' => 'Neverificat', 'content' => 'Text neverificat.', 'is_published' => true, 'is_verified' => false]);
        Testimonial::factory()->create(['author_name' => 'Nepublicat', 'content' => 'Text nepublicat.', 'is_published' => false, 'is_verified' => true, 'source' => 'google', 'source_url' => 'https://example.test/r/1']);

        $this->get('/')->assertOk()->assertDontSee('Ce spun clienții')->assertDontSee('Text neverificat.');

        Testimonial::factory()->create(['author_name' => 'Client Real', 'content' => 'Lucrare predată la timp.', 'is_published' => true, 'is_verified' => true, 'source' => 'google', 'source_url' => 'https://example.test/r/2']);

        $this->get('/')->assertOk()
            ->assertSee('Ce spun clienții')->assertSee('Lucrare predată la timp.')
            ->assertDontSee('Text neverificat.')->assertDontSee('Text nepublicat.');
    }

    public function test_home_sections_follow_cms_order_and_visibility(): void
    {
        HomeSection::factory()->create(['key' => 'process', 'title' => 'Pașii noștri', 'sort_order' => 2, 'is_visible' => true,
            'content' => ['items' => [['title' => 'Ne scrii', 'description' => 'Descrii problema.']]]]);
        HomeSection::factory()->create(['key' => 'advantages', 'title' => 'Avantaje clare', 'sort_order' => 1, 'is_visible' => true,
            'content' => ['items' => [['title' => 'Consultanță gratuită', 'description' => 'Prima evaluare.']]]]);
        HomeSection::factory()->create(['key' => 'fleets', 'title' => 'Secțiune ascunsă', 'sort_order' => 3, 'is_visible' => false]);

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Avantaje clare', 'Consultanță gratuită', 'Pașii noștri'])
            ->assertDontSee('Secțiune ascunsă');
    }

    public function test_map_is_not_loaded_before_consent_click(): void
    {
        $this->company([
            'address' => 'Strada Exemplu nr. 1', 'maps_embed_url' => 'https://www.google.com/maps/embed?pb=test',
            'maps_url' => 'https://maps.example.test/dir',
        ]);

        $this->get('/contact')->assertOk()
            ->assertDontSee('<iframe', false)
            ->assertSee(__('site.map.load'))
            ->assertSee('https://maps.example.test/dir', false);
    }

    public function test_footer_legal_menu_renders_external_links_with_noopener(): void
    {
        $menu = Menu::factory()->create(['key' => 'footer-legal', 'name' => 'Legal']);
        MenuItem::factory()->create(['menu_id' => $menu->id, 'label' => 'ANPC', 'url' => 'https://anpc.ro/', 'is_visible' => true, 'sort_order' => 1]);
        MenuItem::factory()->create(['menu_id' => $menu->id, 'label' => 'Termeni', 'url' => '/termeni-si-conditii', 'is_visible' => true, 'sort_order' => 2]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<a href="https://anpc\.ro/"[^>]*rel="noopener"[^>]*>\s*ANPC#', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*/termeni-si-conditii"\s*>\s*Termeni#', $html);
    }

    public function test_main_menu_from_cms_replaces_default_navigation(): void
    {
        $menu = Menu::factory()->create(['key' => 'main', 'name' => 'Principal']);
        MenuItem::factory()->create(['menu_id' => $menu->id, 'label' => 'Meniu personalizat', 'url' => '/servicii', 'is_visible' => true]);

        $this->get('/')->assertOk()->assertSee('Meniu personalizat');
    }

    public function test_layout_has_skip_link_and_tracking_attributes_without_pii(): void
    {
        $this->company(['phone' => '+40 700 000 001']);
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('href="#continut"', $html);
        preg_match_all('/data-track(?:-[a-z]+)?="([^"]*)"/', $html, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $value) {
            $this->assertMatchesRegularExpression('/^[a-z0-9_\-\/]*$/', $value, 'tracking attributes carry identifiers only');
        }
    }
}
