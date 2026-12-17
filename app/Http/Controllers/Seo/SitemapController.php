<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\Sitemap\SitemapBuilder;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(SitemapBuilder $sitemap): Response
    {
        return $this->xml($sitemap->index());
    }

    public function section(SitemapBuilder $sitemap, string $section): Response
    {
        $xml = $sitemap->section($section);

        abort_if($xml === null, 404);

        return $this->xml($xml);
    }

    protected function xml(string $xml): Response
    {
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
