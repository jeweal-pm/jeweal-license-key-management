<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdminPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $admin = $request->user();

        abort_unless($admin && $admin->status === 'active' && $admin->mfa_enabled_at, 403);
        abort_unless($admin->hasPermission($permission), 403);

        return $next($request);
    }
}
