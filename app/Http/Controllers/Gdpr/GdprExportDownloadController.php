<?php

namespace App\Http\Controllers\Gdpr;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\GdprRequest;
use App\Models\User;
use App\Services\Gdpr\PersonalDataExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Authorised + audited download of a personal-data export archive from the private disk.
 * Only signed-in, active back-office users holding `gdpr.process` may download.
 */
class GdprExportDownloadController extends Controller
{
    public function __invoke(Request $request, string $export, PersonalDataExporter $exporter): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->is_active && $user->can('admin.access'), 403);
        abort_unless($user->can('gdpr.process'), 403);

        $meta = $exporter->find($export);

        abort_if($meta === null, 404);

        $subject = ! empty($meta['request_id'])
            ? GdprRequest::query()->find($meta['request_id'])
            : (! empty($meta['customer_id']) ? Customer::withTrashed()->find($meta['customer_id']) : null);

        audit('gdpr.export_downloaded', $subject, ['export' => $meta['id']]);

        return Storage::disk($meta['disk'])->download($meta['path'], $meta['filename'], [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
