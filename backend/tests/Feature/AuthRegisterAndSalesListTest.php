<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AuthRegisterAndSalesListTest extends TestCase
{
    public function test_register_creates_tenant_and_sets_web_session_for_me(): void
    {
        $email = 'owner-'.Str::lower(Str::random(10)).'@konter.local';
        $password = 'rahasia-konter-1234';

        $registerResponse = $this->postJson('/api/v1/auth/register', [
            'store_name' => 'Konter Maju Jaya',
            'branch_name' => 'Cabang Pusat',
            'owner_name' => 'Budi Santoso',
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ]);

        $registerResponse->assertStatus(201);

        $meResponse = $this->getJson('/api/v1/auth/me');

        $meResponse->assertOk()
            ->assertJsonPath('data.tenant_name', 'Konter Maju Jaya')
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'tenant_id',
                    'tenant_name',
                    'roles',
                ],
            ]);

        $roles = $meResponse->json('data.roles');
        $this->assertIsArray($roles);
        $this->assertContains('owner', $roles);
    }

    public function test_create_customer_is_forbidden_for_staff_and_allowed_for_owner_and_kasir(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $runTag = Str::lower(Str::random(10));
        $password = 'rahasia-konter-1234';

        $reg = $this->postJson('/api/v1/auth/register', [
            'store_name' => 'Konter Role Test '.$runTag,
            'branch_name' => 'Cabang Utama',
            'owner_name' => 'Owner Test',
            'email' => 'owner-role-'.$runTag.'@konter.local',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(201);

        $tenantId = (string) $reg->json('data.tenant_id');
        $branchId = (string) $migrator->table('branches')->where('tenant_id', $tenantId)->value('id');
        $ownerId = (string) $migrator->table('users')->where('tenant_id', $tenantId)->value('id');

        /** @var User $owner */
        $owner = User::query()->findOrFail($ownerId);
        $staff = $this->makeUserWithRole($tenantId, $branchId, 'staff');
        $kasir = $this->makeUserWithRole($tenantId, $branchId, 'kasir');

        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/customers', [
            'name' => 'Pelanggan Owner',
            'phone' => '081234567891',
            'note' => 'Catatan owner',
        ])->assertStatus(201);

        $this->actingAs($staff, 'sanctum')->postJson('/api/v1/customers', [
            'name' => 'Pelanggan Ditolak',
            'phone' => '081234567890',
            'note' => 'Catatan staff',
        ])->assertStatus(403);

        $this->actingAs($kasir, 'sanctum')->postJson('/api/v1/customers', [
            'name' => 'Pelanggan Kasir',
            'phone' => '081234567892',
            'note' => 'Catatan kasir',
        ])->assertStatus(201);
    }

    public function test_sales_list_is_isolated_per_tenant(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $runTag = Str::lower(Str::random(10));
        $password = 'rahasia-konter-1234';

        $regA = $this->postJson('/api/v1/auth/register', [
            'store_name' => 'Konter A '.$runTag,
            'branch_name' => 'Cabang A',
            'owner_name' => 'Owner A',
            'email' => 'owner-a-'.$runTag.'@konter.local',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(201);

        $tenantA = (string) $regA->json('data.tenant_id');
        $branchA = (string) $migrator->table('branches')->where('tenant_id', $tenantA)->value('id');
        $ownerAId = (string) $migrator->table('users')->where('tenant_id', $tenantA)->value('id');

        $regB = $this->postJson('/api/v1/auth/register', [
            'store_name' => 'Konter B '.$runTag,
            'branch_name' => 'Cabang B',
            'owner_name' => 'Owner B',
            'email' => 'owner-b-'.$runTag.'@konter.local',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(201);

        $tenantB = (string) $regB->json('data.tenant_id');
        $branchB = (string) $migrator->table('branches')->where('tenant_id', $tenantB)->value('id');
        $ownerBId = (string) $migrator->table('users')->where('tenant_id', $tenantB)->value('id');

        $shiftAId = (string) Str::uuid7();
        $shiftBId = (string) Str::uuid7();

        foreach ([
            [$tenantA, $branchA, $ownerAId, $shiftAId],
            [$tenantB, $branchB, $ownerBId, $shiftBId],
        ] as [$tenantId, $branchId, $ownerId, $shiftId]) {
            $tillId = (string) $migrator->table('cash_accounts')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->value('id');

            $migrator->table('cash_shifts')->insert([
                'id' => $shiftId,
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'cash_account_id' => $tillId,
                'opened_by' => $ownerId,
                'opening_float' => '100000.00',
                'business_date' => now()->toDateString(),
                'status' => 'open',
                'opened_at' => now(),
            ]);
        }

        $saleAId = (string) Str::uuid7();
        $saleBId = (string) Str::uuid7();

        $migrator->table('transactions')->insert([
            [
                'id' => $saleAId,
                'tenant_id' => $tenantA,
                'branch_id' => $branchA,
                'doc_no' => 'INV-A-'.Str::upper(Str::random(6)),
                'shift_id' => $shiftAId,
                'cashier_id' => $ownerAId,
                'lifecycle' => 'confirmed',
                'payment_status' => 'paid',
                'fulfillment' => 'fisik',
                'reversal_status' => 'none',
                'subtotal' => '10000.00',
                'total' => '10000.00',
                'business_date' => now()->toDateString(),
            ],
            [
                'id' => $saleBId,
                'tenant_id' => $tenantB,
                'branch_id' => $branchB,
                'doc_no' => 'INV-B-'.Str::upper(Str::random(6)),
                'shift_id' => $shiftBId,
                'cashier_id' => $ownerBId,
                'lifecycle' => 'confirmed',
                'payment_status' => 'paid',
                'fulfillment' => 'fisik',
                'reversal_status' => 'none',
                'subtotal' => '25000.00',
                'total' => '25000.00',
                'business_date' => now()->toDateString(),
            ],
        ]);

        /** @var User $ownerA */
        $ownerA = User::query()->findOrFail($ownerAId);

        $response = $this->actingAs($ownerA, 'web')->getJson('/api/v1/sales');

        $response->assertOk();
        $salesData = $response->json('data');
        $this->assertIsArray($salesData);
        $ids = array_column($salesData, 'id');
        $this->assertContains($saleAId, $ids);
        $this->assertNotContains($saleBId, $ids);
    }

    private function makeUserWithRole(string $tenantId, string $branchId, string $roleCode): User
    {
        $migrator = DB::connection('pgsql_migrator');
        $userId = (string) Str::uuid7();
        $email = $roleCode.'-'.Str::lower(Str::random(10)).'@konter.local';

        $migrator->table('users')->insert([
            'id' => $userId,
            'tenant_id' => $tenantId,
            'name' => ucfirst($roleCode).' Test',
            'email' => $email,
            'password_hash' => Hash::make('rahasia-konter-1234'),
            'status' => 'active',
        ]);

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
            'branch_id' => $branchId,
        ]);

        /** @var User $user */
        $user = User::query()->findOrFail($userId);

        return $user;
    }
}
