<?php

namespace Tests\Feature;

use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * N-3 · RlsBypassTest (03-security-critique §7.4 #2).
 *
 * Kenapa test ini harus ada: superuser dan pemilik tabel SELALU menembus RLS.
 * Test yang dijalankan sebagai superuser akan lulus palsu. Karena itu setiap query
 * di sini menurunkan privilege dengan `SET ROLE konter_app` supaya yang diuji
 * benar-benar policy PostgreSQL, bukan hak superuser.
 */
final class RlsBypassTest extends TestCase
{
    private string $migratorRole = 'konter_migrator';

    public function test_runtime_role_is_not_superuser_and_cannot_bypass_rls(): void
    {
        $row = (array) DB::connection('pgsql_migrator')->selectOne(
            "SELECT rolsuper, rolbypassrls FROM pg_roles WHERE rolname = 'konter_app'",
        );

        $this->assertFalse((bool) $row['rolsuper'], 'konter_app tidak boleh superuser.');
        $this->assertFalse((bool) $row['rolbypassrls'], 'konter_app tidak boleh BYPASSRLS.');
    }

    public function test_app_role_cannot_read_rows_of_another_tenant(): void
    {
        $tenantA = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $tenantB = (string) Str::uuid7();

        $migrator = DB::connection('pgsql_migrator');
        $migrator->table('tenants')->insert(['id' => $tenantB, 'name' => 'Tenant B', 'timezone' => 'Asia/Jakarta']);
        $migrator->table('branches')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantB,
            'code' => 'BR-'.substr(str_replace('-', '', $tenantB), 0, 8),
            'name' => 'Cabang Tenant B',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $runtime = DB::connection('pgsql_app');
        $runtime->beginTransaction();

        try {
            // Turunkan privilege: tanpa ini RLS ditembus oleh superuser dan test lulus palsu.
            $runtime->statement('SET LOCAL ROLE konter_app');
            $runtime->statement("SELECT set_config('app.tenant_id', ?, true)", [$tenantA]);

            $currentRole = (array) $runtime->selectOne('SELECT current_user AS role_name');
            $this->assertSame('konter_app', $currentRole['role_name']);

            $rows = $runtime->select('SELECT tenant_id FROM branches');
            $tenantIds = array_map(static fn (object $row): string => $row->tenant_id, $rows);

            $this->assertNotContains($tenantB, $tenantIds, 'Policy RLS bocor: tenant lain terlihat.');
        } finally {
            $runtime->rollBack();
        }

        $migrator->statement('DELETE FROM branches WHERE tenant_id = ?', [$tenantB]);
        $migrator->statement('DELETE FROM tenants WHERE id = ?', [$tenantB]);
    }

    public function test_app_role_cannot_insert_row_for_another_tenant(): void
    {
        $tenantA = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $tenantB = (string) Str::uuid7();

        $migrator = DB::connection('pgsql_migrator');
        $migrator->table('tenants')->insert(['id' => $tenantB, 'name' => 'Tenant B', 'timezone' => 'Asia/Jakarta']);

        $runtime = DB::connection('pgsql_app');
        $runtime->beginTransaction();

        try {
            $runtime->statement('SET LOCAL ROLE konter_app');
            $runtime->statement("SELECT set_config('app.tenant_id', ?, true)", [$tenantA]);

            $this->expectExceptionMessageMatches('/row-level security|permission denied/i');

            $runtime->table('branches')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantB,
                'code' => 'BR-X',
                'name' => 'Cabang Selundupan',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
            ]);
        } finally {
            if ($runtime->transactionLevel() > 0) {
                $runtime->rollBack();
            }
            $migrator->statement('DELETE FROM tenants WHERE id = ?', [$tenantB]);
        }
    }

    public function test_app_role_cannot_read_audit_logs_of_another_tenant(): void
    {
        $tenantA = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $runtime = DB::connection('pgsql_app');

        $runtime->beginTransaction();

        try {
            $runtime->statement('SET LOCAL ROLE konter_app');
            $runtime->statement("SELECT set_config('app.tenant_id', ?, true)", [$tenantA]);

            $foreign = $runtime->select('SELECT tenant_id FROM audit_logs');
            $foreignTenants = array_unique(array_map(static fn (object $row): string => $row->tenant_id, $foreign));

            $this->assertNotContains('01900000-0000-7000-8000-ffffffffffff', $foreignTenants);
        } finally {
            $runtime->rollBack();
        }
    }

    public function test_app_role_has_no_update_or_delete_on_audit_logs(): void
    {
        $grants = DB::connection('pgsql_migrator')->select(
            "SELECT privilege_type FROM information_schema.role_table_grants
              WHERE table_name = 'audit_logs' AND grantee = 'konter_app'",
        );

        $privileges = array_map(static fn (object $row): string => strtoupper($row->privilege_type), $grants);

        $this->assertContains('INSERT', $privileges);
        $this->assertContains('SELECT', $privileges);
        $this->assertNotContains('UPDATE', $privileges, 'konter_app tidak boleh UPDATE audit_logs.');
        $this->assertNotContains('DELETE', $privileges, 'konter_app tidak boleh DELETE audit_logs.');
    }
}
