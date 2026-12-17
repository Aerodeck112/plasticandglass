<?php

namespace App\Http\Controllers\Site;

use App\Models\PortfolioItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PortfolioController extends SiteController
{
    public function index(Request $request): View
    {
        $service = $request->query('serviciu');

        $items = PortfolioItem::query()->published()->with(['coverMedia', 'service'])
            ->when(is_string($service) && $service !== '', fn ($q) => $q->whereHas('service', fn ($s) => $s->where('slug', $service)))
            ->orderByDesc('completed_on')->orderByDesc('id')
            ->paginate(12)->withQueryString();

        $services = \App\Models\Service::query()->published()->ordered()
            ->whereHas('portfolioItems', fn ($q) => $q->published())->get(['id', 'slug', 'title', 'short_title']);

        return view('site.portfolio.index', ['items' => $items, 'services' => $services, 'activeService' => is_string($service) ? $service : null]);
    }

    public function show(Request $request, string $slug): View
    {
        $item = PortfolioItem::query()->where('slug', $slug)->with(['coverMedia', 'service'])->firstOrFail();
        abort_unless($item->is_published || $this->isPreview($request), 404);
        $this->markPreview(! $item->is_published);

        return view('site.portfolio.show', [
            'item' => $item,
            'gallery' => $item->galleryMedia(),
            'related' => PortfolioItem::query()->published()->whereKeyNot($item->getKey())->with('coverMedia')
                ->when($item->service_id, fn ($q) => $q->orderByRaw('service_id = ? desc', [$item->service_id]))
                ->orderByDesc('id')->limit(3)->get(),
        ]);
    }
}
