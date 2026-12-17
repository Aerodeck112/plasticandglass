<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\FormSubmission;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a private attachment of a public form submission to an authorised back-office user.
 *
 * Allowed only when the signed-in user is active, may open the admin panel, holds `forms.view` and the attachment
 * belongs to a form submission – or to the lead created from a submission, in which case `leads.view` is needed too.
 * Files live on the `private` disk and are never exposed by URL.
 */
class MediaAttachmentDownloadController extends Controller
{
    public function __invoke(Request $request, Attachment $attachment): StreamedResponse
    {
        $user = $request->user();

        abort_if($user === null, 403);
        abort_unless((bool) $user->is_active && $user->can('admin.access') && $user->can('forms.view'), 403);

        $owner = $attachment->attachable;

        $allowed = match (true) {
            $owner instanceof FormSubmission => true,
            $owner instanceof Lead => $user->can('leads.view') && FormSubmission::query()->where('lead_id', $owner->getKey())->exists(),
            default => false,
        };

        abort_unless($allowed, 403);

        $disk = Storage::disk($attachment->disk ?: 'private');

        abort_unless(filled($attachment->path) && $disk->exists($attachment->path), 404);

        audit('attachment.downloaded', $attachment, ['via' => 'form_submission']);

        $name = trim((string) preg_replace('/[^\pL\pN _.\-()]+/u', '-', basename((string) $attachment->original_name)), ' .-') ?: 'document';

        return $disk->download($attachment->path, $name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
