<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenant
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Resolve tenant strictly from authenticated session/user, never from request headers or body (D-007).
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        $tenantId = $user->getAttribute('tenant_id');

        if (! is_string($tenantId) || ! Str::isUuid($tenantId)) {
            abort(403, 'Tenant context is unavailable.');
        }

        if ($request->hasSession() && $request->session()->has('tenant_id')) {
            $sessionTenantId = $request->session()->get('tenant_id');
            if (! is_string($sessionTenantId) || $sessionTenantId !== $tenantId) {
                abort(403, 'Tenant session mismatch.');
            }
        }

        // Defense-in-depth: remove spoofed tenant header so downstream code never reads it.
        $request->headers->remove('X-Tenant-Id');

        $this->tenantContext->set($tenantId);
        $request->attributes->set('tenant_id', $tenantId);

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }
}
