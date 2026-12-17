<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\LlmsTxt;
use Illuminate\Http\Response;

/**
 * /llms.txt (experimental, see App\Services\Seo\LlmsTxt).
 */
class LlmsController extends Controller
{
    public function __invoke(LlmsTxt $llms): Response
    {
        abort_unless($llms->enabled(), 404);

        return response($llms->render(), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
