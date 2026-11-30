<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Exceptions\LicenseException;
use Illuminate\Validation\ValidationException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\AuthenticateInstance;
use App\Http\Middleware\ConfigureTrustedProxies;
use App\Http\Middleware\RequireAdminPermission;
use App\Http\Middleware\AuthenticateTenantAssertion;
use App\Http\Middleware\AuthenticateTenantSession;
use App\Http\Middleware\SecurityHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(ConfigureTrustedProxies::class);
        $middleware->append(AssignRequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->validateCsrfTokens(except: ['tenant/sso/assertion']);
        $middleware->alias([
            'instance.auth' => AuthenticateInstance::class,
            'admin.permission' => RequireAdminPermission::class,
            'tenant.assertion' => AuthenticateTenantAssertion::class,
            'tenant.session' => AuthenticateTenantSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('v1', 'v1/*', 'api', 'api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (LicenseException $error, Request $request) {
            if (! $request->is('v1', 'v1/*')) {
                return null;
            }
            return response()->json([
                'error' => ['code' => $error->errorCode, 'message' => $error->getMessage()],
                'requestId' => $request->attributes->get('request_id'),
            ], $error->httpStatus);
        });
        $exceptions->render(function (ValidationException $error, Request $request) {
            if (! $request->is('v1', 'v1/*')) {
                return null;
            }
            return response()->json([
                'error' => ['code' => 'VALIDATION_FAILED', 'message' => 'One or more fields are invalid.', 'fields' => $error->errors()],
                'requestId' => $request->attributes->get('request_id'),
            ], 422);
        });
    })->create();
