<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Permissions;
use Illuminate\Http\Request;

abstract class SiteController extends Controller
{
    /**
     * Unpublished content may be previewed with ?preview=1 by an authenticated back-office user
     * (permission admin.access) or through a signed URL (URL::signedRoute(..., ['preview' => 1])).
     */
    protected function isPreview(Request $request): bool
    {
        if (! $request->boolean('preview')) {
            return false;
        }

        if ($request->hasValidSignature()) {
            return true;
        }

        $user = $request->user();

        return $user !== null && $user->can(Permissions::ACCESS);
    }

    /**
     * Share the preview flag with the layout (banner + noindex) when the shown record is not public.
     */
    protected function markPreview(bool $unpublished): void
    {
        if ($unpublished) {
            view()->share('sitePreview', true);
        }
    }
}
