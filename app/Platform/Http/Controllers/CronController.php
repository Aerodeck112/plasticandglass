<?php

namespace App\Platform\Http\Controllers;

use App\Platform\Cron\WebCron;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * Web-cron endpoint: GET /cron/{secret}. Answers 404 for a wrong secret (no oracle), JSON otherwise.
 */
class CronController extends Controller
{
    public function __invoke(string $secret, WebCron $cron): JsonResponse
    {
        if (! $cron->verify($secret)) {
            abort(404);
        }

        return response()->json($cron->run())->header('Cache-Control', 'no-store');
    }
}
