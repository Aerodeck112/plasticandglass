<?php

namespace Tests\Feature\Site;

use App\Models\Banner;

class BannerTest extends SiteTestCase
{
    public function test_no_banner_markup_is_rendered_when_there_is_no_current_banner(): void
    {
        Banner::factory()->create(['placement' => 'top-bar', 'title' => 'Inactiv', 'is_active' => false]);
        Banner::factory()->create(['placement' => 'top-bar', 'title' => 'Expirat', 'is_active' => true, 'ends_at' => now()->subDay()]);
        Banner::factory()->create(['placement' => 'home-top', 'title' => 'Viitor', 'is_active' => true, 'starts_at' => now()->addDay()]);

        $this->get('/')->assertOk()
            ->assertDontSee('data-pg-banner', false)
            ->assertDontSee('Inactiv')->assertDontSee('Expirat')->assertDontSee('Viitor');
    }

    public function test_top_bar_and_footer_banners_are_rendered_on_every_page(): void
    {
        Banner::factory()->create([
            'placement' => 'top-bar', 'title' => 'Program de sărbători', 'text' => 'Detalii pe pagina de contact.',
            'cta_label' => 'Vezi programul', 'cta_url' => '/contact', 'is_active' => true, 'starts_at' => null, 'ends_at' => null,
        ]);
        Banner::factory()->create(['placement' => 'footer', 'title' => 'Anunț subsol', 'is_active' => true, 'starts_at' => null, 'ends_at' => null]);

        foreach (['/', '/contact'] as $url) {
            $html = $this->get($url)->assertOk()
                ->assertSee('data-pg-banner="top-bar"', false)
                ->assertSee('Program de sărbători')
                ->assertSee('Vezi programul')
                ->assertSee('data-pg-banner="footer"', false)
                ->assertSee('Anunț subsol')
                ->getContent();

            // The announcement bar comes before the header, the footer banner right before the footer.
            $this->assertLessThan(strpos($html, 'data-pg-header'), strpos($html, 'data-pg-banner="top-bar"'));
            $this->assertLessThan(strpos($html, 'pg-footer'), strpos($html, 'data-pg-banner="footer"'));
        }
    }

    public function test_placement_banners_only_show_on_their_page_in_sort_order(): void
    {
        $base = ['is_active' => true, 'starts_at' => null, 'ends_at' => null];
        Banner::factory()->create($base + ['placement' => 'home-top', 'title' => 'Al doilea', 'sort_order' => 2]);
        Banner::factory()->create($base + ['placement' => 'home-top', 'title' => 'Primul', 'sort_order' => 1]);
        Banner::factory()->create($base + ['placement' => 'home-bottom', 'title' => 'Jos pe prima pagină']);
        Banner::factory()->create($base + ['placement' => 'services', 'title' => 'Doar la servicii']);
        Banner::factory()->create($base + ['placement' => 'blog', 'title' => 'Doar pe blog']);

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Primul', 'Al doilea', 'Jos pe prima pagină'])
            ->assertDontSee('Doar la servicii')->assertDontSee('Doar pe blog');

        $this->get(route('site.services.index'))->assertOk()->assertSee('Doar la servicii')->assertDontSee('Primul');
        $this->get(route('site.blog.index'))->assertOk()->assertSee('Doar pe blog')->assertDontSee('Doar la servicii');
    }

    public function test_unsafe_banner_links_are_not_rendered(): void
    {
        Banner::factory()->create([
            'placement' => 'home-top', 'title' => 'Cu link periculos', 'cta_label' => 'Apasă', 'cta_url' => 'javascript:alert(1)',
            'is_active' => true, 'starts_at' => null, 'ends_at' => null,
        ]);

        $this->get('/')->assertOk()->assertSee('Cu link periculos')->assertDontSee('javascript:alert', false);
    }
}
