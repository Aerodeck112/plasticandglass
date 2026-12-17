<?php

namespace App\Http\Controllers\Portal;

use App\Models\Attachment;
use App\Models\Lead;
use App\Services\Forms\Uploads\UploadRejected;
use App\Services\Portal\PortalDocuments;
use App\Services\Portal\PortalStaffNotifier;
use App\Services\Portal\PortalStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class RequestController extends PortalController
{
    public const MAX_FILES_PER_UPLOAD = 8;

    public const MAX_UPLOADS_PER_LEAD = 40;

    public function show(Request $request, int $lead, PortalStatus $status, PortalDocuments $documents): View
    {
        $lead = $this->lead($request, $lead);
        $lead->load(['stage', 'vehicle', 'service', 'formSubmissions', 'appointments', 'workOrders']);
        $lead->setRelation('quotes', $documents->quotes($this->customer($request))->where('lead_id', $lead->getKey())->latest('id')->get());

        return view('portal.request', [
            'lead' => $lead,
            'status' => $status,
            'timeline' => $status->timeline($lead),
            'documents' => $documents->for($this->customer($request), $lead),
            'canUpload' => ! $lead->isClosed(),
        ]);
    }

    public function upload(Request $request, int $lead, PortalDocuments $documents, PortalStaffNotifier $staff): RedirectResponse
    {
        $lead = $this->lead($request, $lead);
        $back = redirect()->route('portal.requests.show', ['lead' => $lead->getKey()]);

        abort_if($lead->isClosed(), 403);

        $files = array_values(array_filter((array) $request->file('files', []), fn ($f) => $f instanceof UploadedFile));
        $existing = Attachment::query()->where('attachable_type', $lead->getMorphClass())->where('attachable_id', $lead->getKey())->where('uploaded_via', 'portal')->count();
        $key = 'portal-upload:'.$this->customer($request)->getKey();

        if ($files === []) {
            return $back->withErrors(['files' => __('portal.upload.none')]);
        }

        if (count($files) > self::MAX_FILES_PER_UPLOAD || $existing + count($files) > self::MAX_UPLOADS_PER_LEAD || RateLimiter::tooManyAttempts($key, 10)) {
            return $back->withErrors(['files' => __('portal.upload.too_many', ['max' => self::MAX_FILES_PER_UPLOAD])]);
        }

        RateLimiter::hit($key, 3600);

        $stored = 0;
        $errors = [];

        foreach ($files as $file) {
            try {
                $documents->storeUpload($lead, $file);
                $stored++;
            } catch (UploadRejected $e) {
                $errors[] = $e->getMessage();
            }
        }

        if ($stored > 0) {
            audit('portal.documents_uploaded', $lead, ['count' => $stored]);
            $staff->notify('portal.document_uploaded', $lead->assignee, __('portal.staff.documents_uploaded', ['reference' => $lead->reference, 'count' => $stored]), PortalStaffNotifier::adminUrlFor($lead));
        }

        return $errors === []
            ? $back->with('portal.success', trans_choice('portal.upload.done', $stored, ['count' => $stored]))
            : $back->with($stored > 0 ? 'portal.success' : 'portal.none', trans_choice('portal.upload.done', $stored, ['count' => $stored]))->withErrors(['files' => array_values(array_unique($errors))]);
    }
}
