<?php

namespace App\Platform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Admin PWA documents. The service worker is served from /admin/sw.js so its scope can be /admin.
 */
class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        $icons = '/'.trim((string) config('platform.pwa.icons_path', 'pwa/icons'), '/');
        $version = (string) config('platform.version');

        return response()->json([
            'id' => '/admin',
            'name' => (string) config('platform.pwa.name', 'Plastic and Glass CRM'),
            'short_name' => (string) config('platform.pwa.short_name', 'P&G CRM'),
            'description' => 'Panoul CRM Plastic and Glass',
            'lang' => 'ro',
            'dir' => 'ltr',
            'start_url' => '/admin',
            'scope' => '/admin',
            'display' => 'standalone',
            'orientation' => 'any',
            'theme_color' => (string) config('platform.pwa.theme_color', '#111827'),
            'background_color' => (string) config('platform.pwa.background_color', '#111827'),
            'icons' => [
                ['src' => "{$icons}/icon-192.png?v={$version}", 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => "{$icons}/icon-512.png?v={$version}", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => "{$icons}/maskable-192.png?v={$version}", 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => "{$icons}/maskable-512.png?v={$version}", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function serviceWorker(): Response
    {
        $source = public_path('pwa/sw.js');

        abort_unless(is_file($source), 404);

        // The cache name changes with the application version → a new worker is installed after every update.
        $version = preg_replace('/[^A-Za-z0-9._-]/', '', (string) config('platform.version')).'-'.substr(md5((string) filemtime($source)), 0, 8);
        $body = str_replace('__VERSION__', $version, (string) file_get_contents($source));

        return response($body, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/admin',
            'Cache-Control' => 'no-cache, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
