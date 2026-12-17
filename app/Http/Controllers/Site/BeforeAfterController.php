<?php

namespace App\Http\Controllers\Site;

use App\Models\BeforeAfter;
use Illuminate\Contracts\View\View;

class BeforeAfterController extends SiteController
{
    public function __invoke(): View
    {
        $pairs = BeforeAfter::query()->published()->ordered()
            ->whereNotNull('before_media_id')->whereNotNull('after_media_id')
            ->with(['beforeMedia', 'afterMedia', 'service'])->get()
            ->filter(fn (BeforeAfter $pair) => $pair->beforeMedia && $pair->afterMedia)->values();

        return view('site.before-after', ['pairs' => $pairs]);
    }
}
