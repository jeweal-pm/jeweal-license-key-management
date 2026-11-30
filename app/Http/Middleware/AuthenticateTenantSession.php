<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateTenantSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $membershipId = $request->session()->get('tenant_membership_id');
        $membership = $membershipId ? DB::table('customer_admin_memberships as m')
            ->join('customer_admin_principals as p', 'p.id', '=', 'm.customer_admin_principal_id')
            ->where('m.id', $membershipId)->where('m.status', 'active')->where('m.is_super_admin', true)
            ->where('p.status', 'active')->select('m.*', 'p.login_email', 'p.display_name', 'p.provider_issuer', 'p.provider_subject')->first() : null;

        if (! $membership) {
            $request->session()->forget(['tenant_membership_id', 'tenant_company_id', 'tenant_principal_id']);
            return redirect()->route('tenant.login')->withErrors(['identity' => 'Your license portal membership is no longer active. Sign in again.']);
        }

        $request->attributes->set('tenant_membership', $membership);
        $request->attributes->set('tenant_company_id', $membership->company_id);
        return $next($request);
    }
}
