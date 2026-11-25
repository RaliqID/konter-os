<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SetTenantContext;
use App\Models\User;
use Database\Seeders\TenantSeeder;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantMiddlewareTest extends TestCase
{
    public function test_unauthenticated_request_to_tenant_route_returns_401(): void
    {
        $response = $this->getJson('/api/v1/user');

        $response->assertStatus(401);
    }

    public function test_resolve_tenant_ignores_spoofed_header_and_sets_local_pg_context(): void
    {
        Route::middleware(['auth:sanctum', 'tenant.resolve', 'tenant.context'])
            ->get('/api/v1/_test/tenant-probe', function (Request $request): array {
                $row = DB::selectOne("SELECT current_setting('app.tenant_id', true) AS tenant_id, current_user AS db_user");

                return [
                    'attr_tenant_id' => $request->attributes->get('tenant_id'),
                    'header_present' => $request->headers->has('X-Tenant-Id'),
                    'pg_tenant_id' => $row?->tenant_id,
                    'pg_user' => $row?->db_user,
                ];
            });

        $user = new User;
        $user->forceFill([
            'id' => '01900000-0000-7000-8000-000000000099',
            'tenant_id' => TenantSeeder::DEFAULT_TENANT_ID,
            'name' => 'Kasir Uji',
            'email' => 'kasir-probe@konter.local',
            'status' => 'active',
        ]);

        $spoofedTenantId = '01900000-0000-7000-8000-ffffffffffff';

        $response = $this->actingAs($user, 'sanctum')
            ->withHeader('X-Tenant-Id', $spoofedTenantId)
            ->getJson('/api/v1/_test/tenant-probe');

        $response->assertStatus(200)
            ->assertExactJson([
                'attr_tenant_id' => TenantSeeder::DEFAULT_TENANT_ID,
                'header_present' => false,
                'pg_tenant_id' => TenantSeeder::DEFAULT_TENANT_ID,
                'pg_user' => 'konter_app',
            ]);

        // Verify SET LOCAL did not leak onto the connection outside the transaction.
        $after = DB::connection('pgsql_app')->selectOne("SELECT current_setting('app.tenant_id', true) AS tenant_id");
        $this->assertTrue($after?->tenant_id === null || $after?->tenant_id === '');
    }

    public function test_middleware_priority_orders_tenant_context_before_route_binding(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $priority = $router->middlewarePriority;

        $authPos = array_search(Authenticate::class, $priority, true);
        $resolvePos = array_search(ResolveTenant::class, $priority, true);
        $contextPos = array_search(SetTenantContext::class, $priority, true);
        $bindingPos = array_search(SubstituteBindings::class, $priority, true);

        $this->assertIsInt($authPos);
        $this->assertIsInt($resolvePos);
        $this->assertIsInt($contextPos);
        $this->assertIsInt($bindingPos);

        $this->assertLessThan($resolvePos, $authPos);
        $this->assertLessThan($contextPos, $resolvePos);
        $this->assertLessThan($bindingPos, $contextPos);
    }
}
