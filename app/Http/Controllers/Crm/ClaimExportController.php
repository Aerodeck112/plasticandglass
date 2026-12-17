<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Services\Crm\ClaimExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * "Export dosar": ZIP with the PDF summary and every document / photo. Gated by `claims.export`, audited;
 * the temporary archive is deleted right after it has been streamed.
 */
class ClaimExportController extends Controller
{
    public function __invoke(Request $request, Claim $claim, ClaimExportService $service): BinaryFileResponse
    {
        abort_unless($request->user()?->can('claims.export') && $request->user()?->can('claims.view'), 403);

        $path = $service->build($claim);

        audit('claim.exported', $claim, ['files' => $claim->attachments()->count()]);

        return response()->download($path, $service->downloadName($claim), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }
}
