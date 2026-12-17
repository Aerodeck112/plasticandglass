<?php

namespace App\Http\Controllers\Forms;

use App\Http\Controllers\Controller;
use App\Services\Forms\FormRepository;
use App\Services\Forms\Uploads\TempUploadStore;
use App\Services\Forms\Uploads\UploadRejected;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Temporary uploads of a form draft: one file per request, bound to the visitor's session and signed draft token.
 */
class UploadController extends Controller
{
    public function __construct(protected FormRepository $forms, protected TempUploadStore $store) {}

    public function store(Request $request, string $form): JsonResponse
    {
        $schema = $this->forms->findOrFail($form);

        if (! $this->store->verifyDraftToken($request->session(), $request->input('draft', $request->header('X-Draft-Token')))) {
            return response()->json(['message' => __('forms.upload.session_expired')], 419);
        }

        $field = $schema->field((string) $request->input('field'));
        $file = $request->file('file');

        if (! $field || $field['type'] !== 'file') {
            return response()->json(['message' => __('forms.upload.failed')], 422);
        }

        if (! $file instanceof UploadedFile) {
            // PHP dropped the body (post_max_size) or nothing was sent.
            return response()->json(['message' => __('forms.upload.too_large', ['max' => (int) ($field['max_size_mb'] ?? 10)])], 422);
        }

        try {
            $upload = $this->store->put($request->session(), $schema, $field, $file);
        } catch (UploadRejected $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['file' => $upload->toArray()], 201)->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, string $form, string $upload): JsonResponse|RedirectResponse
    {
        $this->forms->findOrFail($form);

        $token = $request->input('draft', $request->header('X-Draft-Token'));
        $deleted = $this->store->verifyDraftToken($request->session(), $token) && $this->store->delete($request->session(), $form, $upload);

        if ($request->expectsJson()) {
            return response()->json(['deleted' => $deleted], $deleted ? 200 : 404);
        }

        // No-JS: the "Elimină" button posts the whole form here; send the visitor back with what they typed.
        return redirect()->to(strtok(url()->previous(), '#').'#form-'.$form)
            ->withInput(array_merge($request->except(['_token', '_method']), ['_form' => $form]));
    }

    public function order(Request $request, string $form): JsonResponse
    {
        $schema = $this->forms->findOrFail($form);
        $field = $schema->field((string) $request->input('field'));

        if (! $field || $field['type'] !== 'file' || ! $this->store->verifyDraftToken($request->session(), $request->input('draft', $request->header('X-Draft-Token')))) {
            return response()->json(['ok' => false], 422);
        }

        $this->store->reorder($request->session(), $form, $field['name'], array_slice((array) $request->input('ids', []), 0, 50));

        return response()->json(['ok' => true]);
    }
}
