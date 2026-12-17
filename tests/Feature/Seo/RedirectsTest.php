<?php

namespace Tests\Feature\Seo;

use App\Models\Redirect;

class RedirectsTest extends SeoTestCase
{
    public function test_legacy_urls_redirect_permanently_and_count_hits(): void
    {
        $this->seedContent();

        $this->get('/vopsitorie-auto/')->assertStatus(301)->assertRedirect('https://plasticandglass.test/servicii/vopsitorie-auto');
        $this->get('/tinichigerie')->assertStatus(301)->assertRedirect('https://plasticandglass.test/servicii/tinichigerie-auto');
        $this->get('/vopsitorie-auto')->assertStatus(301);

        $row = Redirect::query()->where('from_path', '/vopsitorie-auto')->firstOrFail();
        $this->assertSame(2, $row->hits);
        $this->assertNotNull($row->last_hit_at);
    }

    public function test_every_seeded_redirect_points_to_a_page_that_answers_200(): void
    {
        $this->seedContent();
        $targets = Redirect::query()->where('status_code', 301)->pluck('to_url')->unique();
        $this->assertGreaterThan(5, $targets->count());

        foreach ($targets as $target) {
            // /galerie-foto has no album without imported photos but still answers 200 (empty state).
            $this->get($target)->assertOk();
        }
    }

    public function test_retired_urls_answer_410(): void
    {
        $this->seedContent();

        foreach (['/crm/', '/crm', '/author/plastic/', '/feed/', '/wp-login.php', '/xmlrpc.php', '/wp-json/wp/v2/posts', '/wp-content/uploads/2021/01/a.jpg', '/crm-sw.js', '/glass/index.html'] as $path) {
            $this->get($path)->assertStatus(410);
        }
    }

    public function test_wordpress_patterns_and_query_permalinks(): void
    {
        $this->seedContent();

        $this->get('/galerie/page/7/')->assertStatus(301)->assertRedirect('https://plasticandglass.test/galerie-foto');
        $this->get('/service-auto-targu-mures/img-2031/')->assertStatus(301)->assertRedirect('https://plasticandglass.test/galerie-foto');
        $this->get('/?attachment_id=55')->assertStatus(301)->assertRedirect('https://plasticandglass.test/galerie-foto');
        $this->assertSame('https://plasticandglass.test', rtrim((string) $this->get('/?elementor_library=default-kit')->assertStatus(301)->headers->get('Location'), '/'));
    }

    public function test_upper_case_paths_are_canonicalised(): void
    {
        $this->seedContent();

        $this->get('/Contact')->assertStatus(301)->assertRedirect('https://plasticandglass.test/contact');
    }

    public function test_tracking_parameters_survive_the_redirect(): void
    {
        $this->seedContent();

        $location = (string) $this->get('/tinichigerie/?utm_source=facebook&utm_campaign=iarna')->assertStatus(301)->headers->get('Location');

        $this->assertStringStartsWith('https://plasticandglass.test/servicii/tinichigerie-auto?', $location);
        $this->assertStringContainsString('utm_source=facebook', $location);
        $this->assertStringContainsString('utm_campaign=iarna', $location);
    }

    public function test_stored_redirect_to_a_foreign_host_is_refused(): void
    {
        Redirect::query()->create(['from_path' => '/promo', 'to_url' => 'https://evil.example/phish', 'status_code' => 301, 'is_active' => true]);
        Redirect::query()->create(['from_path' => '/promo2', 'to_url' => '//evil.example/phish', 'status_code' => 301, 'is_active' => true]);
        Redirect::query()->create(['from_path' => '/promo3', 'to_url' => 'javascript:alert(1)', 'status_code' => 301, 'is_active' => true]);

        foreach (['/promo', '/promo2', '/promo3'] as $path) {
            $response = $this->get($path);
            $this->assertNotSame(301, $response->getStatusCode(), $path);
            $this->assertStringNotContainsString('evil.example', (string) $response->headers->get('Location'));
        }
    }

    public function test_redirect_loops_are_not_followed(): void
    {
        Redirect::query()->create(['from_path' => '/a-loop', 'to_url' => '/a-loop/', 'status_code' => 301, 'is_active' => true]);
        Redirect::query()->create(['from_path' => '/contact', 'to_url' => '/contact', 'status_code' => 301, 'is_active' => true]);

        $this->assertNotSame(301, $this->get('/a-loop')->getStatusCode());
        $this->get('/contact')->assertOk();
    }

    public function test_inactive_redirects_and_admin_paths_are_ignored(): void
    {
        Redirect::query()->create(['from_path' => '/vechi', 'to_url' => '/contact', 'status_code' => 301, 'is_active' => false]);
        Redirect::query()->create(['from_path' => '/admin/login', 'to_url' => '/contact', 'status_code' => 301, 'is_active' => true]);

        $this->get('/vechi')->assertNotFound();
        $this->assertNotSame('https://plasticandglass.test/contact', $this->get('/admin/login')->headers->get('Location'));
    }

    public function test_post_requests_are_never_redirected(): void
    {
        $this->seedContent();

        $this->assertNotSame(301, $this->post('/tinichigerie')->getStatusCode());
    }
}
