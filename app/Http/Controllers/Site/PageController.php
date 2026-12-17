<?php

namespace App\Http\Controllers\Site;

use App\Models\Faq;
use App\Models\Page;
use App\Models\Redirect;
use App\View\Site\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Throwable;

class PageController extends SiteController
{
    /** slug => dedicated template (structure by the site, text by the CMS). */
    private const TEMPLATES = [
        'despre-noi' => 'site.pages.about',
        'reparatii-prin-asigurare' => 'site.pages.insurance',
        'dosare-de-dauna' => 'site.pages.claims',
        'solutii-pentru-companii' => 'site.pages.business',
        'flote-auto' => 'site.pages.fleets',
    ];

    /**
     * Fixed-URL pages (about, insurance, claims, business, fleets).
     */
    public function named(Request $request, string $slug): View
    {
        return $this->render($request, $this->find($request, $slug));
    }

    /**
     * CMS catch-all: any other published page by slug, else a stored redirect, else 404.
     */
    public function show(Request $request, string $slug): View|RedirectResponse
    {
        if (isset(SiteData::PAGE_ROUTES[$slug])) {
            return redirect()->route(SiteData::PAGE_ROUTES[$slug], [], 301);
        }

        $page = Page::query()->where('slug', $slug)->first();
        if ($page === null || (! $this->isPublic($page) && ! $this->isPreview($request))) {
            if ($redirect = $this->storedRedirect($request)) {
                return $redirect;
            }
            abort(404);
        }

        return $this->render($request, $page);
    }

    private function find(Request $request, string $slug): Page
    {
        $page = Page::query()->where('slug', $slug)->first();
        abort_if($page === null, 404);
        abort_unless($this->isPublic($page) || $this->isPreview($request), 404);

        return $page;
    }

    private function isPublic(Page $page): bool
    {
        return $page->is_published && ($page->published_at === null || $page->published_at->isPast());
    }

    private function render(Request $request, Page $page): View
    {
        $unpublished = ! $this->isPublic($page);
        $this->markPreview($unpublished);

        $view = self::TEMPLATES[$page->slug] ?? ($page->is_legal ? 'site.pages.legal' : 'site.pages.default');

        return view($view, [
            'page' => $page,
            'faqs' => in_array($page->slug, ['reparatii-prin-asigurare', 'dosare-de-dauna'], true)
                ? Faq::query()->published()->whereNull('service_id')
                    ->whereIn('category', ['asigurare', 'daune', 'Asigurare', 'Daune', 'Dosare de daună'])->ordered()->limit(8)->get()
                : collect(),
            // Shown only to people who can already see unpublished content – never to the public.
            'showLegalNotice' => $page->is_legal && $page->needs_legal_review && $this->isPreview($request),
        ]);
    }

    private function storedRedirect(Request $request): ?RedirectResponse
    {
        try {
            $redirect = Redirect::findForPath('/'.ltrim($request->path(), '/'));
        } catch (Throwable) {
            return null;
        }
        if ($redirect === null || blank($redirect->to_url)) {
            return null;
        }

        $redirect->registerHit();

        return redirect($redirect->to_url, in_array((int) $redirect->status_code, [301, 302, 307, 308], true) ? (int) $redirect->status_code : 301);
    }
}
