<?php

namespace App\Http\Controllers\Site;

use App\Models\Service;
use App\Services\Seo\InternalLinks;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use App\View\Site\Html;
use App\View\Site\SiteData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ServiceController extends SiteController
{
    public function index(SiteData $site): View
    {
        $services = Service::query()->published()->ordered()->with('heroMedia')->get();

        return view('site.services.index', [
            'services' => $services,
            'groups' => $services->groupBy(fn (Service $s) => filled($s->category) ? $s->category : ''),
        ]);
    }

    public function show(Request $request, string $slug, InternalLinks $links): View
    {
        $service = Service::query()->where('slug', $slug)->with('heroMedia')->firstOrFail();
        abort_unless($service->is_published || $this->isPreview($request), 404);
        $this->markPreview(! $service->is_published);

        $faqs = collect(Html::items($service->faqs))
            ->map(fn (array $f) => ['question' => $f['title'], 'answer' => $f['text']])
            ->concat($service->serviceFaqs()->published()->ordered()->get()
                ->map(fn ($f) => ['question' => $f->question, 'answer' => $f->answer]))
            ->filter(fn (array $f) => filled($f['answer']))
            ->unique('question')->values();

        return view('site.services.show', [
            'service' => $service,
            'steps' => Html::items($service->process_steps),
            'benefits' => Html::items($service->benefits),
            'faqs' => $faqs,
            'pairs' => $service->beforeAfters()->published()->ordered()
                ->whereNotNull('before_media_id')->whereNotNull('after_media_id')
                ->with(['beforeMedia', 'afterMedia'])->limit(3)->get(),
            'portfolio' => $service->portfolioItems()->published()->with('coverMedia')
                ->orderByDesc('completed_on')->orderByDesc('id')->limit(3)->get(),
            // Internal linking: the most related services first (same category / topic), then the rest in menu order.
            'others' => $links->relatedServices($service, 8),
            'articles' => EloquentCollection::make($links->relatedPosts($service, 3))->load('coverMedia'),
        ]);
    }
}
