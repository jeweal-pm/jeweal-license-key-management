<?php

namespace App\Http\Middleware;

use App\Exceptions\LicenseException;
use App\Services\TenantAssertionVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateTenantAssertion
{
    public function __construct(private readonly TenantAssertionVerifier $verifier) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $identity = $this->verifier->verify(
                (string) $request->header('X-GMS-Actor-Assertion'),
                (string) config('license.actor_assertion_audience'),
            );
            if ($request->header('X-Instance-Id') !== $identity->instance->instance_id) {
                throw new LicenseException('INSTANCE_MISMATCH', 'The actor assertion does not match this instance.', 403);
            }
            $request->attributes->set('tenant_identity', $identity);
            $request->attributes->set('tenant_company_id', $identity->membership->company_id);
            $request->attributes->set('tenant_membership_id', $identity->membership->id);
        } catch (LicenseException $error) {
            return response()->json(['error' => ['code' => $error->errorCode, 'message' => $error->getMessage()], 'requestId' => $request->attributes->get('request_id')], $error->httpStatus);
        }

        return $next($request);
    }
}
