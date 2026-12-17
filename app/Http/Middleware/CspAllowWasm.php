<?php

namespace App\Http\Middleware;

use App\Platform\Security\Csp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `csp.wasm`: relaxes the public CSP for one page so self-hosted WebAssembly
 * (tesseract.js OCR) can run: script-src 'wasm-unsafe-eval', worker-src blob:.
 */
class CspAllowWasm
{
    public function handle(Request $request, Closure $next): Response
    {
        app(Csp::class)->allowWasm();

        return $next($request);
    }
}
