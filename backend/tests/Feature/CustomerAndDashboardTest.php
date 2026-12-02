<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CustomerAndDashboardTest extends TestCase
{
    private string $tenantId;

    private string $otherTenantId;

    private string $branchId;

    private string $cashierId;

    private string $ownerId;

    private string $customerId;

    private string $otherCustomerId;

    private string $customerName;

    private string $runTag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runTag = Str::lower(Str::random(10));
        $this->tenantId = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $migrator = DB::connection('pgsql_migrator');

        $this->branchId = (string) $migrator->table('branches')
            ->where('tenant_id', $this->tenantId)
            ->where('code', 'MAIN')
            ->value('id');

        if ($this->branchId === '') {
            $this->branchId = (string) Str::uuid7();
            $migrator->table('branches')->insert([
                'id' => $this->branchId,
                'tenant_id' => $this->tenantId,
                'code' => 'MAIN',
                'name' => 'Toko Utama',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
            ]);
        }

        $this->cashierId = $this->makeUser($this->tenantId, $this->branchId, 'Staff Dash', 'staff-dash-'.$this->runTag.'@konter.local', ['staff']);
        $this->ownerId = $this->makeUser($this->tenantId, $this->branchId, 'Owner Dash', 'owner-dash-'.$this->runTag.'@konter.local', ['owner']);

        $this->customerId = (string) Str::uuid7();
        $this->customerName = 'Pelanggan Uji '.$this->runTag;
        $migrator->table('customers')->insert([
            'id' => $this->customerId,
            'tenant_id' => $this->tenantId,
            'name' => $this->customerName,
            'phone_enc' => Crypt::encryptString('081234567890'),
            'note' => 'Catatan pelanggan uji',
        ]);

        $this->otherTenantId = (string) Str::uuid7();
        $migrator->table('tenants')->insert([
            'id' => $this->otherTenantId,
            'name' => 'Konter Lain '.$this->runTag,
            'timezone' => 'Asia/Jakarta',
            'business_cutoff_time' => '23:59:59',
        ]);

        $this->otherCustomerId = (string) Str::uuid7();
        $migrator->table('customers')->insert([
            'id' => $this->otherCustomerId,
            'tenant_id' => $this->otherTenantId,
            'name' => 'Pelanggan Tenant Lain '.$this->runTag,
            'phone_enc' => Crypt::encryptString('089999999999'),
        ]);
    }

    public function test_customers_index_and_show_mask_phone_for_kasir_and_reveal_for_owner(): void
    {
        $kasirList = $this->actingAs($this->userModel($this->cashierId, $this->tenantId, 'Kasir Dash'), 'sanctum')
            ->getJson('/api/v1/customers?q='.$this->runTag);

        $kasirList->assertStatus(200);
        $this->assertSame(1, $kasirList->json('meta.count'));
        $this->assertSame($this->customerId, $kasirList->json('data.0.id'));
        $this->assertSame($this->customerName, $kasirList->json('data.0.name'));
        $this->assertNull($kasirList->json('data.0.phone'));

        $ownerList = $this->actingAs($this->userModel($this->ownerId, $this->tenantId, 'Owner Dash'), 'sanctum')
            ->getJson('/api/v1/customers?search='.$this->runTag);

        $ownerList->assertStatus(200);
        $this->assertSame('081234567890', $ownerList->json('data.0.phone'));

        $kasirShow = $this->actingAs($this->userModel($this->cashierId, $this->tenantId, 'Kasir Dash'), 'sanctum')
            ->getJson('/api/v1/customers/'.$this->customerId);

        $kasirShow->assertStatus(200);
        $this->assertNull($kasirShow->json('data.phone'));
        $this->assertSame('Catatan pelanggan uji', $kasirShow->json('data.note'));

        $ownerShow = $this->actingAs($this->userModel($this->ownerId, $this->tenantId, 'Owner Dash'), 'sanctum')
            ->getJson('/api/v1/customers/'.$this->customerId);

        $ownerShow->assertStatus(200);
        $this->assertSame('081234567890', $ownerShow->json('data.phone'));
    }

    public function test_customer_show_returns_404_for_cross_tenant_or_invalid_uuid(): void
    {
        $owner = $this->userModel($this->ownerId, $this->tenantId, 'Owner Dash');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/customers/'.$this->otherCustomerId)
            ->assertStatus(404);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/customers/bukan-uuid')
            ->assertStatus(404);
    }

    public function test_dashboard_summary_hides_profit_and_cash_balance_from_kasir_but_shows_to_owner(): void
    {
        $ownerResponse = $this->actingAs($this->userModel($this->ownerId, $this->tenantId, 'Owner Dash'), 'sanctum')
            ->getJson('/api/v1/dashboard/summary');

        $ownerResponse->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'business_date',
                    'revenue',
                    'profit',
                    'transaction_count',
                    'cash_balance',
                    'receivables_due',
                    'low_stock_count',
                ],
            ]);

        $this->assertNotNull($ownerResponse->json('data.profit'));
        $this->assertNotNull($ownerResponse->json('data.cash_balance'));
        $this->assertIsString($ownerResponse->json('data.revenue'));
        $this->assertIsString($ownerResponse->json('data.profit'));
        $this->assertIsString($ownerResponse->json('data.cash_balance'));
        $this->assertIsString($ownerResponse->json('data.receivables_due'));
        $this->assertIsInt($ownerResponse->json('data.transaction_count'));
        $this->assertIsInt($ownerResponse->json('data.low_stock_count'));

        $kasirResponse = $this->actingAs($this->userModel($this->cashierId, $this->tenantId, 'Kasir Dash'), 'sanctum')
            ->getJson('/api/v1/dashboard/summary');

        $kasirResponse->assertStatus(200);
        $this->assertNull($kasirResponse->json('data.profit'));
        $this->assertNull($kasirResponse->json('data.cash_balance'));
        $this->assertSame($ownerResponse->json('data.revenue'), $kasirResponse->json('data.revenue'));
        $this->assertSame($ownerResponse->json('data.transaction_count'), $kasirResponse->json('data.transaction_count'));
        $this->assertSame($ownerResponse->json('data.receivables_due'), $kasirResponse->json('data.receivables_due'));
        $this->assertSame($ownerResponse->json('data.low_stock_count'), $kasirResponse->json('data.low_stock_count'));
    }

    private function userModel(string $id, string $tenantId, string $name): User
    {
        $user = new User;
        $user->forceFill([
            'id' => $id,
            'tenant_id' => $tenantId,
            'name' => $name,
            'email' => $id.'@konter.local',
            'status' => 'active',
        ]);

        return $user;
    }

    /**
     * @param  list<string>  $roleCodes
     */
    private function makeUser(string $tenantId, string $branchId, string $name, string $email, array $roleCodes): string
    {
        $migrator = DB::connection('pgsql_migrator');
        $userId = (string) Str::uuid7();

        $migrator->table('users')->insert([
            'id' => $userId,
            'tenant_id' => $tenantId,
            'name' => $name,
            'email' => $email,
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
            'default_branch_id' => $branchId,
        ]);

        foreach ($roleCodes as $roleCode) {
            $roleId = (string) $migrator->table('roles')
                ->where('tenant_id', $tenantId)
                ->where('code', $roleCode)
                ->value('id');

            if ($roleId === '') {
                $roleId = (string) Str::uuid7();
                $migrator->table('roles')->insert([
                    'id' => $roleId,
                    'tenant_id' => $tenantId,
                    'code' => $roleCode,
                    'name' => ucfirst($roleCode),
                ]);
            }

            $migrator->table('user_role_assignments')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'role_id' => $roleId,
                'branch_id' => null,
            ]);
        }

        return $userId;
    }
}
