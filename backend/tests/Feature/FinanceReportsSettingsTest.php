<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FinanceReportsSettingsTest extends TestCase
{
    public function test_finance_expense_creates_balanced_journal_and_updates_cash_account_balance(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $runTag = Str::lower(Str::random(10));
        $password = 'rahasia-konter-1234';

        $reg = $this->postJson('/api/v1/auth/register', [
            'store_name' => 'Konter Finance '.$runTag,
            'branch_name' => 'Cabang Utama',
            'owner_name' => 'Owner Finance',
            'email' => 'owner-fin-'.$runTag.'@konter.local',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(201);

        $tenantId = (string) $reg->json('data.tenant_id');
        $branchId = (string) $migrator->table('branches')->where('tenant_id', $tenantId)->value('id');
        $ownerId = (string) $migrator->table('users')->where('tenant_id', $tenantId)->value('id');

        /** @var User $owner */
        $owner = User::query()->findOrFail($ownerId);
        $staff = $this->makeUserWithRole($tenantId, $branchId, 'staff', $runTag);

        $accountsBeforeRes = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/finance/accounts')
            ->assertOk();

        $coaBefore = $accountsBeforeRes->json('data.coa');
        $cashAccountsBefore = $accountsBeforeRes->json('data.cash_accounts');

        $this->assertIsArray($coaBefore);
        $this->assertIsArray($cashAccountsBefore);
        $this->assertCount(27, $coaBefore);
        $this->assertCount(3, $cashAccountsBefore);

        $cashAccount1101 = collect($cashAccountsBefore)->firstWhere('account_code', '1101');
        $coa1101Before = collect($coaBefore)->firstWhere('code', '1101');
        $this->assertIsArray($cashAccount1101);
        $this->assertIsArray($coa1101Before);
        $cashAccountId = (string) $cashAccount1101['id'];
        $balanceBefore = (string) $coa1101Before['balance'];

        // Staff ditolak 403
        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/v1/finance/expenses', [
                'category' => 'operasional',
                'expense_account_code' => '6100',
                'cash_account_id' => $cashAccountId,
                'amount' => '25000.00',
                'note' => 'Listrik ditolak staff',
            ])
            ->assertStatus(403);

        // Owner berhasil 201
        $expenseRes = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/finance/expenses', [
                'category' => 'operasional',
                'expense_account_code' => '6100',
                'cash_account_id' => $cashAccountId,
                'amount' => '25000.00',
                'note' => 'Token listrik konter '.$runTag,
            ])
            ->assertStatus(201);

        $expenseId = (string) $expenseRes->json('data.id');
        $journalEntryNo = $expenseRes->json('data.journal_entry_no');
        $this->assertNotSame('', $expenseId);
        $this->assertNotNull($journalEntryNo);

        // Baris expenses tersimpan
        $expenseRow = $migrator->selectOne(
            'SELECT id, amount::text AS amount, category FROM expenses WHERE tenant_id = ? AND id = ?',
            [$tenantId, $expenseId],
        );
        $this->assertNotNull($expenseRow);
        $this->assertSame('25000.00', (string) $expenseRow->amount);

        // Jurnal double-entry balanced (Debit 6100 vs Credit 1101) terlist di GET /api/v1/finance/journals
        $journalsRes = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/finance/journals')
            ->assertOk();

        $journals = $journalsRes->json('data');
        $this->assertIsArray($journals);
        $createdJournal = collect($journals)->firstWhere('entry_no', $journalEntryNo);
        $this->assertIsArray($createdJournal);
        $this->assertIsArray($createdJournal['lines'] ?? null);

        $lines = collect($createdJournal['lines']);
        $debitLine = $lines->firstWhere('account_code', '6100');
        $creditLine = $lines->firstWhere('account_code', '1101');

        $this->assertIsArray($debitLine);
        $this->assertIsArray($creditLine);
        $this->assertSame('25000.00', (string) $debitLine['debit']);
        $this->assertSame('0.00', (string) $debitLine['credit']);
        $this->assertSame('0.00', (string) $creditLine['debit']);
        $this->assertSame('25000.00', (string) $creditLine['credit']);

        // Saldo akun kas 1101 berkurang di GET /api/v1/finance/accounts
        $accountsAfterRes = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/finance/accounts')
            ->assertOk();

        $coaAfter = $accountsAfterRes->json('data.coa');
        $this->assertIsArray($coaAfter);
        $coa1101After = collect($coaAfter)->firstWhere('code', '1101');
        $this->assertIsArray($coa1101After);

        $expectedAfter = Money::sub($balanceBefore, '25000.00', 2);
        $this->assertSame($expectedAfter, (string) $coa1101After['balance']);
    }

    public function test_daily_report_returns_financial_summary_for_owner_and_forbids_kasir(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $runTag = Str::lower(Str::random(10));
        $password = 'rahasia-konter-1234';

        $reg = $this->postJson('/api/v1/auth/register', [
            'store_name' => 'Konter Report '.$runTag,
            'branch_name' => 'Cabang Utama',
            'owner_name' => 'Owner Report',
            'email' => 'owner-rep-'.$runTag.'@konter.local',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(201);

        $tenantId = (string) $reg->json('data.tenant_id');
        $branchId = (string) $migrator->table('branches')->where('tenant_id', $tenantId)->value('id');
        $ownerId = (string) $migrator->table('users')->where('tenant_id', $tenantId)->value('id');

        /** @var User $owner */
        $owner = User::query()->findOrFail($ownerId);
        $kasir = $this->makeUserWithRole($tenantId, $branchId, 'kasir', $runTag);

        $today = date('Y-m-d');

        // Kasir ditolak 403
        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/v1/reports/daily?date='.$today)
            ->assertStatus(403);

        // Owner berhasil 200
        $reportRes = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/daily?date='.$today)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'sales_total',
                    'expenses_total',
                    'profit',
                    'trial_balance' => [
                        'is_balanced',
                    ],
                ],
            ]);

        $this->assertNotNull($reportRes->json('data.sales_total'));
        $this->assertNotNull($reportRes->json('data.expenses_total'));
        $this->assertNotNull($reportRes->json('data.profit'));
        $this->assertTrue((bool) $reportRes->json('data.trial_balance.is_balanced'));
    }

    public function test_settings_profile_update_and_user_creation_with_login(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $runTag = Str::lower(Str::random(10));
        $password = 'rahasia-konter-1234';

        $reg = $this->postJson('/api/v1/auth/register', [
            'store_name' => 'Konter Settings '.$runTag,
            'branch_name' => 'Cabang Utama',
            'owner_name' => 'Owner Settings',
            'email' => 'owner-set-'.$runTag.'@konter.local',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(201);

        $tenantId = (string) $reg->json('data.tenant_id');
        $branchId = (string) $migrator->table('branches')->where('tenant_id', $tenantId)->value('id');
        $ownerId = (string) $migrator->table('users')->where('tenant_id', $tenantId)->value('id');

        /** @var User $owner */
        $owner = User::query()->findOrFail($ownerId);
        $kasir = $this->makeUserWithRole($tenantId, $branchId, 'kasir', $runTag);

        // Kasir ditolak 403
        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/v1/settings')
            ->assertStatus(403);

        // Owner berhasil 200
        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/settings')
            ->assertOk();

        // Update profil toko & cutoff time
        $newStoreName = 'Konter Updated '.$runTag;
        $this->actingAs($owner, 'sanctum')
            ->putJson('/api/v1/settings/profile', [
                'name' => $newStoreName,
                'business_cutoff_time' => '22:30',
            ])
            ->assertOk();

        $tenantRow = $migrator->selectOne(
            'SELECT name, business_cutoff_time::text AS business_cutoff_time FROM tenants WHERE id = ?',
            [$tenantId],
        );
        $this->assertNotNull($tenantRow);
        $this->assertSame($newStoreName, (string) $tenantRow->name);
        $this->assertStringStartsWith('22:30', (string) $tenantRow->business_cutoff_time);

        // Buat kasir baru (201) -> kasir baru bisa login
        $newKasirEmail = 'kasir-baru-'.$runTag.'@konter.local';
        $newKasirPassword = 'password-kasir-1234';

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/settings/users', [
                'name' => 'Kasir Baru '.$runTag,
                'email' => $newKasirEmail,
                'password' => $newKasirPassword,
                'role_code' => 'kasir',
            ])
            ->assertStatus(201);

        $this->postJson('/api/v1/auth/login', [
            'email' => $newKasirEmail,
            'password' => $newKasirPassword,
        ])->assertOk();
    }

    private function makeUserWithRole(string $tenantId, string $branchId, string $roleCode, string $runTag): User
    {
        $migrator = DB::connection('pgsql_migrator');
        $userId = (string) Str::uuid();
        $email = $roleCode.'-'.$runTag.'-'.Str::lower(Str::random(6)).'@konter.local';
        $now = now()->toIso8601String();

        $migrator->table('users')->insert([
            'id' => $userId,
            'tenant_id' => $tenantId,
            'name' => 'User '.$roleCode.' '.$runTag,
            'email' => $email,
            'password_hash' => Hash::make('rahasia-konter-1234'),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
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
