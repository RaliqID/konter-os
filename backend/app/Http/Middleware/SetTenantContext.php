<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class SetTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Execute downstream request inside a PostgreSQL transaction with SET LOCAL app.tenant_id (D-007, D-018).
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || ! Str::isUuid($tenantId)) {
            abort(403, 'Tenant context has not been resolved.');
        }

        $configuredConnection = config('tenancy.runtime_connection', 'pgsql_app');
        $runtimeConnection = is_string($configuredConnection) && $configuredConnection !== ''
            ? $configuredConnection
            : DB::getDefaultConnection();

        $previousDefault = DB::getDefaultConnection();

        try {
            /** @var Response $response */
            $response = DB::connection($runtimeConnection)->transaction(
                static function () use ($request, $next, $runtimeConnection, $tenantId): Response {
                    DB::connection($runtimeConnection)->selectOne(
                        "SELECT set_config('app.tenant_id', ?, true)",
                        [$tenantId],
                    );

                    DB::setDefaultConnection($runtimeConnection);

                    return $next($request);
                },
            );

            return $response;
        } finally {
            DB::setDefaultConnection($previousDefault);
        }
    }
}
