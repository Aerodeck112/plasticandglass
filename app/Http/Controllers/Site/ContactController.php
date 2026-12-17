<?php

namespace App\Http\Controllers\Site;

use App\Models\Page;
use App\View\Site\SiteData;
use Illuminate\Contracts\View\View;

class ContactController extends SiteController
{
    public function __invoke(SiteData $site): View
    {
        // Optional CMS page "contact" supplies the intro text and SEO fields; the page works without it.
        return view('site.contact', [
            'page' => Page::query()->published()->where('slug', 'contact')->first(),
            'form' => $site->partial('forms.partials.contact'),
        ]);
    }
}
