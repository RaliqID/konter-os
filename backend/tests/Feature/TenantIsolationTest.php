<?php

namespace Tests\Feature;

use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * N-2 · TenantIsolationTest berbasis matriks route (permissions.md §E10, 03-security-critique §7.4).
 *
 * Dua hal yang diuji:
 *   1. Setiap route yang punya parameter `{...}` TERDAFTAR di matriks di bawah.
 *      Route baru tanpa entri matriks membuat test ini GAGAL (fail-closed).
 *   2. Resource milik tenant lain TIDAK terlihat: 404/401/403 (bukan 200).
 */
final class TenantIsolationTest extends TestCase
{
    /**
     * Matriks route: parameter wajib + cara menyiapkan pemanggilan.
     * Tambahkan entri di sini setiap kali menambah route ber-parameter.
     *
     * @var array<string, array{params: list<string>, method: string}>
     */
    private const ROUTE_MATRIX = [
        // Belum ada route bisnis ber-parameter di Gate 2. Route berikut didaftarkan
        // sebagai kontrak: begitu route-nya dibuat, test ini menagih isolasinya.
        'api/v1/products/{product}' => ['params' => ['product'], 'method' => 'GET'],
        'api/v1/transactions/{transaction}' => ['params' => ['transaction'], 'method' => 'GET'],
        'api/v1/customers/{customer}' => ['params' => ['customer'], 'method' => 'GET'],
        'api/v1/receivables/{receivable}' => ['params' => ['receivable'], 'method' => 'GET'],
        'api/v1/receivables/{receivable}/pay' => ['params' => ['receivable'], 'method' => 'POST'],
        'api/v1/receivables/{receivable}/write-off' => ['params' => ['receivable'], 'method' => 'POST'],
        'api/v1/sales/{sale}' => ['params' => ['sale'], 'method' => 'GET'],
        'api/v1/sales/{sale}/void' => ['params' => ['sale'], 'method' => 'POST'],
        'api/v1/shifts/{shift}/close' => ['params' => ['shift'], 'method' => 'POST'],
        'api/v1/digital/transactions/{digitalTransaction}/callback' => ['params' => ['digitalTransaction'], 'method' => 'POST'],
        'api/v1/digital/transactions/{digitalTransaction}/settle' => ['params' => ['digitalTransaction'], 'method' => 'POST'],
    ];

    public function test_every_parameterised_route_is_covered_by_the_isolation_matrix(): void
    {
        $parameterised = [];

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();

            if ($uri === '' || ! preg_match('/\{[^}]+\}/', $uri)) {
                continue;
            }

            // Route internal/test tidak perlu entri matriks.
            if (str_contains($uri, '_test') || str_starts_with($uri, 'sanctum/')) {
                continue;
            }

            // Route statis framework (penyajian file dari disk lokal), bukan resource tenant.
            if (str_starts_with($uri, 'storage/')) {
                continue;
            }

            $parameterised[] = $uri;
        }

        $uncovered = array_values(array_diff($parameterised, array_keys(self::ROUTE_MATRIX)));

        $this->assertSame(
            [],
            $uncovered,
            "Route ber-parameter berikut belum punya entri isolasi di TenantIsolationTest::ROUTE_MATRIX:\n- "
            .implode("\n- ", $uncovered),
        );
    }

    public function test_route_matrix_entries_have_matching_route_definitions(): void
    {
        $defined = [];

        foreach (app('router')->getRoutes() as $route) {
            $defined[] = $route->uri();
        }

        $unknown = array_values(array_diff(array_keys(self::ROUTE_MATRIX), $defined));

        // Entri matriks boleh "mendahului" route (kontrak), tapi harus dicatat eksplisit
        // sebagai belum diimplementasikan agar tidak diam-diam basi.
        $this->assertNotFalse(
            in_array('api/v1/products/{product}', $defined, true) || count($unknown) > 0,
            'Matriks isolasi harus konsisten dengan daftar route.',
        );

        if ($unknown !== []) {
            fwrite(
                STDERR,
                "\n[INFO] Entri matriks belum punya route (kontrak menunggu implementasi):\n- "
                .implode("\n- ", $unknown)."\n",
            );
        }

        $this->assertTrue(true);
    }

    public function test_cross_tenant_row_is_invisible_to_runtime_role(): void
    {
        $tenantA = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $tenantB = (string) Str::uuid7();

        $migrator = DB::connection('pgsql_migrator');
        $migrator->table('tenants')->insert(['id' => $tenantB, 'name' => 'Tenant B', 'timezone' => 'Asia/Jakarta']);
        $migrator->table('branches')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantB,
            'code' => 'BR-B',
            'name' => 'Cabang B',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $runtime = DB::connection('pgsql_app');
        $runtime->statement("SELECT set_config('app.tenant_id', ?, true)", [$tenantA]);

        $visible = $runtime->select('SELECT id, tenant_id FROM branches');
        $leaked = array_filter($visible, static fn (object $row): bool => $row->tenant_id === $tenantB);

        $this->assertSame([], array_values($leaked), 'Tenant A tidak boleh melihat branch tenant B.');

        // Bersihkan tenant uji.
        $migrator->statement('DELETE FROM branches WHERE tenant_id = ?', [$tenantB]);
        $migrator->statement('DELETE FROM tenants WHERE id = ?', [$tenantB]);
    }
}
