<?php

namespace App\Http\Controllers;

use App\Services\TenantAssertionVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantSsoController extends Controller
{
    public function showLogin(): View
    {
        return view('tenant.login');
    }

    public function consume(Request $request, TenantAssertionVerifier $verifier): RedirectResponse
    {
        $origin = (string) $request->header('Origin');
        $trustedOrigin = rtrim((string) config('license.portal_origin'), '/');
        if ($trustedOrigin === '' || ! hash_equals($trustedOrigin, rtrim($origin, '/'))) {
            abort(403, 'The sign-in origin is not trusted.');
        }
        $data = $request->validate(['assertion' => ['required', 'string', 'max:12000']]);
        $identity = $verifier->verify($data['assertion'], (string) config('license.portal_assertion_audience'));

        $request->session()->regenerate();
        $request->session()->put([
            'tenant_membership_id' => $identity->membership->id,
            'tenant_company_id' => $identity->membership->company_id,
            'tenant_principal_id' => $identity->principal->id,
            'tenant_mfa_verified_at' => (int) $identity->claims['mfa_verified_at'],
        ]);

        return redirect()->route('tenant.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['tenant_membership_id', 'tenant_company_id', 'tenant_principal_id', 'tenant_mfa_verified_at']);
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        return redirect()->route('tenant.login');
    }
}
