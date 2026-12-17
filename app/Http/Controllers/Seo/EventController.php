<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsEvent;
use App\Services\Analytics\EventRecorder;
use App\Services\Seo\Attribution;
use App\Services\Seo\Tracking\EventPolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * POST /pg/event – first-party, cookieless event intake from tracking.js. Unknown events are ignored (204),
 * parameters are reduced to the allow-list and scrubbed before anything is stored.
 */
class EventController extends Controller
{
    public function store(Request $request): Response
    {
        $name = $request->input('name');
        $params = $request->input('params');

        if (! settings('analytics.internal_enabled', true) || ! EventPolicy::allowsEvent($name)) {
            return response()->noContent();
        }

        $meta = EventPolicy::scrub(is_array($params) ? $params : []);
        $attribution = Attribution::fromRequest($request);
        $path = Attribution::cleanPath($request->input('path')) ?? Attribution::cleanPath(parse_url((string) $request->headers->get('referer'), PHP_URL_PATH));

        if (class_exists(EventRecorder::class)) {
            app(EventRecorder::class)->record($name, array_merge($meta, array_filter([
                'path' => $path,
                'utm_source' => $attribution['utm_source'],
                'utm_medium' => $attribution['utm_medium'],
                'utm_campaign' => $attribution['utm_campaign'],
            ])));
        } else {
            rescue(fn () => AnalyticsEvent::query()->create([
                'name' => Str::limit($name, 64, ''),
                'path' => $path,
                'source' => $attribution['utm_source'],
                'medium' => $attribution['utm_medium'],
                'campaign' => $attribution['utm_campaign'],
                'meta' => $meta ?: null,
            ]), null, true);
        }

        return response()->noContent();
    }
}
