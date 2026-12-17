<?php

namespace App\Services\Forms\Spam;

use Illuminate\Http\Request;

/**
 * Optional captcha hook – OFF by default (no third-party captcha ships with the application).
 *
 * To enable one later: bind an implementation of this interface in a service provider and set the setting
 * `forms.captcha_provider` to any non-empty name. SpamGuard then calls verify() on every submission; `false`
 * marks the submission as spam (stored, no lead). The implementation is responsible for rendering its widget
 * (and for the CSP / consent implications of loading a third-party script).
 */
interface CaptchaVerifier
{
    public function verify(Request $request): bool;
}
