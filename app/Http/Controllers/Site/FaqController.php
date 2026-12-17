<?php

namespace App\Http\Controllers\Site;

use App\Models\Faq;
use Illuminate\Contracts\View\View;

class FaqController extends SiteController
{
    public function __invoke(): View
    {
        $faqs = Faq::query()->published()->ordered()->with('service:id,slug,title,short_title,is_published')->get();

        $groups = $faqs->groupBy(function (Faq $faq) {
            if (filled($faq->category)) {
                return (string) $faq->category;
            }

            return $faq->service && $faq->service->is_published
                ? (string) ($faq->service->short_title ?: $faq->service->title)
                : '';
        });

        // The unnamed group ("General") goes first.
        $groups = $groups->sortBy(fn ($items, $name) => $name === '' ? 0 : 1);

        return view('site.faq', ['groups' => $groups, 'total' => $faqs->count()]);
    }
}
