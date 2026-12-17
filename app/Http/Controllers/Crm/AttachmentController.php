<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Services\Crm\AttachmentAccess;
use App\Services\Crm\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authorised access to private files. Every request re-checks the permission of the module that owns the record
 * the file belongs to (IDOR-safe: a guessed id never bypasses the check). Files are never exposed by public URL.
 */
class AttachmentController extends Controller
{
    public function download(Request $request, Attachment $attachment): Response
    {
        $this->authorizeAccess($request, $attachment);
        abort_unless($attachment->existsOnDisk(), 404);

        $inline = ! $request->boolean('download') && ($attachment->isImage() || $attachment->mime === 'application/pdf');

        audit('attachment.downloaded', $attachment, ['inline' => $inline]);

        return Storage::disk($attachment->disk ?: 'private')->response(
            $attachment->path,
            $attachment->original_name,
            [
                'Content-Type' => $attachment->mime ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }

    public function thumbnail(Request $request, Attachment $attachment, AttachmentService $service): Response
    {
        $this->authorizeAccess($request, $attachment);

        $bytes = $service->thumbnail($attachment, (int) $request->integer('size', 320));
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    protected function authorizeAccess(Request $request, Attachment $attachment): void
    {
        abort_unless(AttachmentAccess::canView($request->user(), $attachment), 403);
    }
}
