<?php

namespace App\Http\Controllers\Portal;

use App\Services\Portal\PortalAccessLinks;
use App\Services\Portal\PortalAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccessController extends PortalController
{
    public function __construct(protected PortalAuth $auth) {}

    public function login(Request $request): View|RedirectResponse
    {
        if ($this->auth->customer($request)) {
            return redirect()->route('portal.dashboard');
        }

        return view('portal.login');
    }

    /** Always the same neutral answer – whether or not the address belongs to a customer. */
    public function requestLink(Request $request, PortalAccessLinks $links): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255']], $this->messages());

        // Honeypot: bots get the neutral answer too, without any work being done.
        if (blank($request->input('website_url'))) {
            $links->requestByEmail($data['email']);
        }

        return redirect()->route('portal.login')->with('portal.link_requested', true);
    }

    /** Exchanges the token from the e-mailed link for a session, then leaves the token URL immediately. */
    public function exchange(Request $request, string $token): RedirectResponse
    {
        if (! $this->auth->attempt($request, $token)) {
            return redirect()->route('portal.login')->with('portal.notice', __('portal.access.invalid'));
        }

        return redirect()->route('portal.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->auth->logout($request);

        return redirect()->route('portal.login')->with('portal.notice', __('portal.access.logged_out'));
    }
}
