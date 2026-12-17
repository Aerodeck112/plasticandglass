<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\Attachment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a chat photo from the private disk to authorised staff only.
 */
class ConversationAttachmentController extends Controller
{
    public function __invoke(Attachment $attachment): StreamedResponse
    {
        $user = auth()->user();

        abort_unless($user !== null && $user->can('admin.access') && $user->can('ai_assistant.view'), 403);
        abort_unless($attachment->attachable_type === (new AiConversation)->getMorphClass(), 404);
        abort_unless($attachment->disk === 'private' && Storage::disk('private')->exists($attachment->path), 404);

        return Storage::disk('private')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
