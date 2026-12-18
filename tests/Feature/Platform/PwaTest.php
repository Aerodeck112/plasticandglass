<?php

namespace Tests\Feature\Platform;

use App\Platform\Pwa\IconGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class PwaTest extends PlatformTestCase
{
    use RefreshDatabase;

    public function test_manifest_is_scoped_to_the_admin_panel(): void
    {
        $response = $this->get('/admin/manifest.webmanifest')->assertOk();
        $manifest = $response->json();

        $this->assertStringContainsString('application/manifest+json', (string) $response->headers->get('Content-Type'));
        $this->assertSame('Plastic and Glass CRM', $manifest['name']);
        $this->assertSame('/admin', $manifest['scope']);
        $this->assertSame('/admin', $manifest['start_url']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('ro', $manifest['lang']);

        foreach ($manifest['icons'] as $icon) {
            $file = public_path(ltrim(strtok($icon['src'], '?'), '/'));
            $this->assertFileExists($file);
            [$width, $height] = getimagesize($file);
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }

        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));
    }

    public function test_service_worker_is_served_for_the_admin_scope_with_the_app_version(): void
    {
        $response = $this->get('/admin/sw.js')->assertOk();
        $body = (string) $response->getContent();

        $this->assertStringContainsString('javascript', (string) $response->headers->get('Content-Type'));
        $response->assertHeader('Service-Worker-Allowed', '/admin');
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression("/const VERSION = '".preg_quote((string) config('platform.version'), '/')."-[a-f0-9]{8}'/", $body);
        $this->assertStringNotContainsString('__VERSION__', $body);
    }

    public function test_service_worker_source_never_caches_private_data(): void
    {
        $sw = (string) file_get_contents(public_path('pwa/sw.js'));

        // Controlled update flow: no automatic takeover, only after the user's confirmation message.
        $this->assertSame(1, preg_match_all('/self\.skipWaiting\(\)/', $sw));
        $this->assertStringContainsString("event.data.type === 'SKIP_WAITING'", $sw);
        // Only GET, same-origin, plain 200, not no-store/private, never HTML.
        $this->assertStringContainsString("request.method !== 'GET'", $sw);
        $this->assertStringContainsString("cacheControl.includes('no-store')", $sw);
        $this->assertStringContainsString("contentType.includes('text/html')", $sw);
        // No catch-all caching and no cache.addAll of pages.
        $this->assertStringNotContainsString("'/admin'", preg_replace('/\/\*.*?\*\//s', '', $sw));

        $node = (new ExecutableFinder)->find('node');

        if ($node === null) {
            $this->markTestIncomplete('node is not available: URL corpus not evaluated against the real isCacheable().');
        }

        $script = <<<'JS'
            const fs = require('fs');
            const src = fs.readFileSync(process.argv[1], 'utf8');
            const self = { location: { origin: 'https://example.test' }, addEventListener() {} };
            const isCacheable = new Function('self', src + '; return isCacheable;')(self);
            const urls = JSON.parse(process.argv[2]);
            console.log(JSON.stringify(urls.map(u => isCacheable(new URL(u, 'https://example.test')))));
            JS;

        $never = [
            '/admin', '/admin/', '/admin/leads', '/admin/customers/5/edit', '/admin/platform/backups/1/download', '/admin/login',
            '/livewire/update', '/livewire-02b850ff/update', '/api/v1/leads', '/storage/media/photo.jpg', '/storage/claims/act.pdf',
            '/portal/dosar/abc', '/install', '/cron/secret', '/filament/exports/1/download', '/', '/contact', '/oferta/abc.pdf',
            '/build/manifest.json', '/build/assets/../../admin/leads', '/admin/manifest.webmanifest', '/admin/sw.js',
            '/build/assets/app.js/../../../admin', 'https://evil.example/build/assets/app-abc.js', '/export.csv', '/x.zip', '/index.php',
        ];
        $allowed = ['/build/assets/app-BxYz12.js', '/build/assets/app-BxYz12.css', '/js/filament/filament/app.js', '/css/filament/filament/app.css',
            '/fonts/filament/filament/inter/inter-latin-wght-normal.woff2', '/pwa/icons/icon-192.png', '/pwa/offline.html'];

        $process = new Process([$node, '-e', $script, public_path('pwa/sw.js'), json_encode([...$never, ...$allowed])]);
        $process->mustRun();
        $result = json_decode(trim($process->getOutput()), true);

        foreach ($never as $i => $url) {
            $this->assertFalse($result[$i], "must NEVER be cached: {$url}");
        }

        foreach ($allowed as $i => $url) {
            $this->assertTrue($result[count($never) + $i], "static asset should be cacheable: {$url}");
        }
    }

    public function test_offline_page_is_generic_and_admin_pages_are_not_storable(): void
    {
        $offline = (string) file_get_contents(public_path('pwa/offline.html'));
        $this->assertStringContainsString('lang="ro"', $offline);
        $this->assertStringNotContainsString('<script', $offline);

        $this->assertStringContainsString('no-store', (string) $this->get('/admin/login')->headers->get('Cache-Control'));

        $html = (string) $this->get('/admin/login')->getContent();
        $this->assertStringContainsString('/admin/manifest.webmanifest', $html);
        $this->assertStringContainsString('pwa/register.js', $html);
        $this->assertStringContainsString('versiunea '.config('platform.version'), $html);
    }

    public function test_icon_generator_draws_the_monogram_set_and_converts_a_source_logo(): void
    {
        $generator = new IconGenerator;
        $written = $generator->monogram($this->tmp.'/icons');
        $this->assertCount(6, $written);
        $this->assertSame([512, 512], array_slice(getimagesize($this->tmp.'/icons/icon-512.png'), 0, 2));

        $source = $this->tmp.'/logo.png';
        $image = imagecreatetruecolor(300, 120);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
        imagepng($image, $source);

        $generator->fromSource($source, $this->tmp.'/icons2');
        $this->assertSame([192, 192], array_slice(getimagesize($this->tmp.'/icons2/maskable-192.png'), 0, 2));

        $this->artisan('platform:pwa-icons', ['source' => $this->tmp.'/missing.png'])->assertFailed();
    }
}
