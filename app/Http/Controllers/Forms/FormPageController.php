<?php

namespace App\Http\Controllers\Forms;

use App\Http\Controllers\Controller;
use App\Platform\Security\Csp;
use App\Services\Forms\FormRepository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stand-alone pages of the main forms (/cerere-oferta, /reparatii-prin-asigurare/solicitare, /programari)
 * and the thank-you page.
 */
class FormPageController extends Controller
{
    public function show(Request $request, FormRepository $forms, string $form): Response
    {
        $schema = $forms->findOrFail($form);

        $response = response()->view('forms.show', [
            'schema' => $schema,
            'formKey' => $form,
            'embed' => $request->boolean('embed'),
        ]);

        // The page prints per-visitor tokens (CSRF, time-trap, draft) – it must never be cached by a proxy.
        $response->headers->set('Cache-Control', 'no-store, private');

        if (collect($schema->fields())->contains('type', 'ocr') && settings('forms.ocr_enabled', true)) {
            $this->allowWasm($request, $response);
        }

        return $response;
    }

    /**
     * In-browser OCR (tesseract.js) compiles WebAssembly: this page – and only this page – gets
     * `'wasm-unsafe-eval'` in script-src. Worker, core and language data are same-origin files.
     */
    protected function allowWasm(Request $request, Response $response): void
    {
        if (! class_exists(Csp::class) || ! config('platform.security.csp.enabled', true)) {
            return;
        }

        $csp = app(Csp::class);

        if (method_exists($csp, 'allowWasm')) {
            // Platform facility: adds 'wasm-unsafe-eval' (+ worker blob:) for this request only.
            $csp->allowWasm();

            return;
        }

        $policy = $csp->publicPolicy($request);
        $policy['script-src'][] = "'wasm-unsafe-eval'";
        $parts = [];

        foreach ($policy as $name => $sources) {
            $sources = array_values(array_unique(array_filter($sources, fn ($s) => $s !== null && $s !== '')));
            $parts[] = $sources === [] ? $name : $name.' '.implode(' ', $sources);
        }

        $response->headers->set($csp->headerName(), implode('; ', $parts));
    }

    public function thanks(Request $request): Response
    {
        $result = $request->session()->get('forms.thanks');

        if (! is_array($result) || empty($result['reference'])) {
            return redirect()->to(url('/'));
        }

        // The analytics event is offered to the page once; a refresh shows the number again without re-tracking.
        $track = empty($result['tracked']) ? ($result['track'] ?? null) : null;
        $request->session()->put('forms.thanks.tracked', true);

        $response = response()->view('forms.thanks', ['result' => $result, 'track' => $track]);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
