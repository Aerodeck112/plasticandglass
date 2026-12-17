<?php

namespace App\Http\Controllers\Site;

use App\Models\GalleryAlbum;
use Illuminate\Contracts\View\View;

class GalleryController extends SiteController
{
    public function __invoke(): View
    {
        $albums = GalleryAlbum::query()->published()->ordered()
            ->with(['items' => fn ($q) => $q->ordered()->with('media')])
            ->get()
            ->filter(fn (GalleryAlbum $album) => $album->items->contains(fn ($item) => $item->media !== null))
            ->values();

        return view('site.gallery', ['albums' => $albums]);
    }
}
