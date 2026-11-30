<?php

namespace App\Http\Middleware;

use App\Services\InstanceCredentialAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateInstance
{
    public function __construct(private readonly InstanceCredentialAuthenticator $authenticator) {}

    public function handle(Request $request, Closure $next): Response
    {
        $instance = $this->authenticator->authenticate(
            $request->header('X-Instance-Id'),
            $request->bearerToken(),
        );

        if (! $instance) {
            return response()->json([
                'error' => ['code' => 'INVALID_INSTANCE_CREDENTIAL', 'message' => 'The instance credential is invalid.'],
                'requestId' => $request->attributes->get('request_id'),
            ], 401);
        }

        if ($instance->allowed_ip && ! $this->ipMatches($instance->allowed_ip, $request->ip())) {
            return response()->json([
                'error' => ['code' => 'INSTANCE_IP_MISMATCH', 'message' => 'This instance is not allowed to connect from this IP address.'],
                'requestId' => $request->attributes->get('request_id'),
            ], 403);
        }

        if ($instance->status !== 'active') {
            return response()->json([
                'error' => ['code' => 'INSTANCE_DISABLED', 'message' => 'This instance is disabled.'],
                'requestId' => $request->attributes->get('request_id'),
            ], 403);
        }

        $request->attributes->set('license_instance', $instance);

        return $next($request);
    }

    private function ipMatches(string $allowedIp, ?string $requestIp): bool
    {
        if (! $requestIp) {
            return false;
        }

        $allowedPacked = inet_pton($allowedIp);
        $requestPacked = inet_pton($requestIp);

        return is_string($allowedPacked) && is_string($requestPacked) && hash_equals($allowedPacked, $requestPacked);
    }
}
