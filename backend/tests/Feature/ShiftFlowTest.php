<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\TenantSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * G3-3 · Shift kasir: buka, tutup, rekonsiliasi selisih (D-010 · spec.md §6.8).
 *
 * Yang dibuktikan: selisih kas tidak bisa "diam-diam dibulatkan". Setiap selisih
 * wajib punya alasan, batas ambang butuh approver yang bukan kasir penutup, dan
 * selisih masuk akun COA sendiri (bukan diserap laporan laba).
 */
final class ShiftFlowTest extends TestCase
{
    private string $tenantId;

    private string $branchId;

    private string $cashAccountId;

    private string $cashierId;

    private string $managerId;

    private string $runTag;

    private string $tillAccountId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runTag = Str::lower(Str::random(10));
        $this->tenantId = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $migrator = DB::connection('pgsql_migrator');

        // Cabang unik per run (kode UJI-<runTag>) dengan TEPAT SATU laci. Data uji
        // di cabang MAIN menumpuk antar-run sehingga "laci mana yang dipakai user"
        // jadi ambigu; cabang terisolasi membuat `current` deterministik.
        $this->branchId = (string) Str::uuid7();
        $migrator->table('branches')->insert([
            'id' => $this->branchId, 'tenant_id' => $this->tenantId, 'code' => 'UJI-'.$this->runTag,
            'name' => 'Toko Uji '.$this->runTag, 'timezone' => 'Asia/Jakarta', 'is_active' => true,
        ]);

        $this->tillAccountId = (string) $migrator->table('accounts')
            ->where('tenant_id', $this->tenantId)->where('code', '1101')->value('id');

        // Setiap run memakai laci sendiri (nama unik) supaya shift test ini tidak
        // bertabrakan dengan shift terbuka milik test lain — aturan "satu laci satu
        // shift terbuka" kini ditegakkan DB (uq_cash_shifts_one_open_per_cash_account).
        $this->cashAccountId = (string) Str::uuid7();
        $migrator->table('cash_accounts')->insert([
            'id' => $this->cashAccountId, 'tenant_id' => $this->tenantId, 'branch_id' => $this->branchId,
            'account_id' => $this->tillAccountId, 'name' => 'Kas Laci Uji '.$this->runTag, 'kind' => 'till', 'is_active' => true,
        ]);

        $this->cashierId = $this->makeUser('kasir-shift-'.$this->runTag.'@konter.local', ['kasir']);
        $this->managerId = $this->makeUser('manager-shift-'.$this->runTag.'@konter.local', ['manager']);
    }

    public function test_open_shift_sets_business_date_and_expected_cash(): void
    {
        $response = $this->openShift('200000.00');

        $response->assertStatus(201);
        $this->assertSame('open', $response->json('data.status'));
        $this->assertSame('200000.00', $response->json('data.opening_float'));
        $this->assertSame('200000.00', $response->json('data.expected_cash'));
        $this->assertNotEmpty($response->json('data.business_date'));

        $this->closeShift((string) $response->json('data.id'), '200000.00')->assertStatus(200);
    }

    public function test_cannot_open_two_shifts_for_same_cashier(): void
    {
        $first = $this->openShift('100000.00');
        $first->assertStatus(201);

        $second = $this->openShift('50000.00');
        $second->assertStatus(409);
        $this->assertStringContainsStringIgnoringCase('shift terbuka', (string) $second->json('message'));

        $this->closeShift((string) $first->json('data.id'), '100000.00')->assertStatus(200);
    }

    public function test_current_shift_reflects_cash_payments_of_that_shift(): void
    {
        $shift = $this->openShift('200000.00');
        $shiftId = (string) $shift->json('data.id');

        $this->makeProductAndStock();
        $sale = $this->postSale('shift-tx-'.$this->runTag, '30000.00');

        $sale->assertStatus(201);

        $current = $this->actingAs($this->cashier(), 'sanctum')->getJson('/api/v1/shifts/current');
        $current->assertStatus(200);
        $this->assertSame($shiftId, (string) $current->json('data.id'));
        // 200.000 float + 30.000 penjualan tunai
        $this->assertSame('230000.00', $current->json('data.expected_cash'));

        $this->closeShift($shiftId, '230000.00')->assertStatus(200);
    }

    public function test_cannot_open_shift_on_till_already_used_by_another_user(): void
    {
        $first = $this->openShift('100000.00');
        $first->assertStatus(201);

        $migrator = DB::connection('pgsql_migrator');
        $before = (int) $migrator->table('cash_shifts')->where('cash_account_id', $this->cashAccountId)->count();

        // Manager tidak punya shift sendiri, tapi laci sudah dipakai kasir.
        $second = $this->openShiftAs($this->managerId, '50000.00', $this->cashAccountId);

        $second->assertStatus(409);
        $this->assertSame('cash_account_id', $second->json('field'));
        $this->assertStringContainsString(
            'Kas Laci Uji '.$this->runTag.' sedang dipakai shift oleh',
            (string) $second->json('message'),
        );
        $this->assertStringContainsString(
            'Pengguna Uji kasir-shift-'.$this->runTag.'@konter.local',
            (string) $second->json('message'),
            'Pesan 409 wajib menyebut siapa pembuka shift yang sedang memakai laci.',
        );

        $after = (int) $migrator->table('cash_shifts')->where('cash_account_id', $this->cashAccountId)->count();
        $this->assertSame($before, $after, 'Laci yang sudah terpakai tidak boleh menambah baris cash_shifts.');

        $this->closeShift((string) $first->json('data.id'), '100000.00')->assertStatus(200);
    }

    public function test_current_shift_sees_other_users_shift_on_same_till(): void
    {
        $shift = $this->openShift('200000.00');
        $shiftId = (string) $shift->json('data.id');

        // Manager (user lain, cabang default sama) harus melihat shift yang dibuka kasir.
        $current = $this->actingAs($this->userModel($this->managerId), 'sanctum')
            ->getJson('/api/v1/shifts/current');

        $current->assertStatus(200);
        $this->assertSame($shiftId, (string) $current->json('data.id'));
        $this->assertFalse((bool) $current->json('data.is_mine'));
        $this->assertSame($this->cashierId, (string) $current->json('data.opened_by.id'));
        $this->assertNotSame('', (string) $current->json('data.opened_by.name'));
        $this->assertSame('200000.00', $current->json('data.expected_cash'));

        $this->closeShift($shiftId, '200000.00')->assertStatus(200);
    }

    public function test_current_shift_marks_own_shift_as_mine(): void
    {
        $shift = $this->openShift('150000.00');
        $shiftId = (string) $shift->json('data.id');

        $current = $this->actingAs($this->cashier(), 'sanctum')->getJson('/api/v1/shifts/current');

        $current->assertStatus(200);
        $this->assertSame($shiftId, (string) $current->json('data.id'));
        $this->assertTrue((bool) $current->json('data.is_mine'));
        $this->assertSame($this->cashierId, (string) $current->json('data.opened_by.id'));

        $this->closeShift($shiftId, '150000.00')->assertStatus(200);
    }

    public function test_expense_from_till_reduces_expected_cash_and_keeps_variance_zero(): void
    {
        // Regresi G3-11: sebelum `expenses.cash_shift_id` ada, pengeluaran dari laci
        // tidak terlihat oleh rekonsiliasi sehingga tutup shift melaporkan kekurangan
        // palsu sebesar nilai pengeluaran.
        $shift = $this->openShift('200000.00');
        $shiftId = (string) $shift->json('data.id');

        $this->makeProductAndStock();
        $this->postSale('shift-exp-'.$this->runTag, '50000.00')->assertStatus(201);

        $expense = $this->actingAs($this->userModel($this->managerId), 'sanctum')
            ->postJson('/api/v1/finance/expenses', [
                'category' => 'Bensin kurir',
                'expense_account_code' => '6100',
                'cash_account_id' => $this->cashAccountId,
                'amount' => '20000.00',
            ]);

        $expense->assertStatus(201);
        $this->assertSame($shiftId, (string) $expense->json('data.cash_shift_id'), 'Pengeluaran dari laci harus terikat shift yang sedang terbuka.');
        $this->assertTrue((bool) $expense->json('data.affects_shift_reconciliation'));

        $current = $this->actingAs($this->cashier(), 'sanctum')->getJson('/api/v1/shifts/current');
        $current->assertStatus(200);
        // 200.000 float + 30.000 penjualan tunai (harga produk uji) − 20.000 pengeluaran
        $this->assertSame('210000.00', $current->json('data.expected_cash'));

        $closed = $this->closeShift($shiftId, '210000.00');
        $closed->assertStatus(200);
        $this->assertSame('0.00', $closed->json('data.variance'), 'Dengan pengeluaran tercatat, kas fisik 210.000 harus pas.');
    }

    public function test_cash_receivable_payment_counts_toward_shift_expected_cash(): void
    {
        // Regresi: cicilan piutang yang dibayar TUNAI masuk ke laci, jadi harus ikut
        // dihitung pada tutup shift. Sebelum diperbaiki, tutup shift melaporkan
        // kelebihan kas palsu sebesar nilai cicilan.
        $shift = $this->openShift('200000.00');
        $shiftId = (string) $shift->json('data.id');

        $this->makeProductAndStock();
        $migrator = DB::connection('pgsql_migrator');

        $customerId = (string) Str::uuid7();
        $migrator->table('customers')->insert([
            'id' => $customerId,
            'tenant_id' => $this->tenantId,
            'name' => 'Pelanggan Cicilan '.$this->runTag,
        ]);

        // Bayar sebagian tunai Rp20.000 dari total Rp30.000 -> sisa piutang Rp10.000.
        $sale = $this->actingAs($this->cashier(), 'sanctum')->postJson('/api/v1/sales', [
            'items' => [['product_id' => $this->productId, 'qty' => '1']],
            'payment' => ['method' => 'cash', 'cash_received' => '20000.00'],
            'customer_id' => $customerId,
        ], ['Idempotency-Key' => 'shift-recv-sale-'.$this->runTag]);

        $sale->assertStatus(201);
        $this->assertSame('partial', $sale->json('data.payment_status'));

        $receivableId = (string) $migrator->table('receivables')
            ->where('transaction_id', (string) $sale->json('data.id'))->value('id');
        $this->assertNotSame('', $receivableId);

        $pay = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/pay', [
                'amount' => '10000.00',
                'method' => 'cash',
                'reference' => 'CICIL-SHIFT-'.$this->runTag,
            ]);

        $pay->assertStatus(200);

        // Cicilan harus terikat shift yang sedang terbuka.
        $linkedShift = (string) $migrator->table('receivable_payments')
            ->where('receivable_id', $receivableId)->value('cash_shift_id');
        $this->assertSame($shiftId, $linkedShift);

        $current = $this->actingAs($this->cashier(), 'sanctum')->getJson('/api/v1/shifts/current');
        $current->assertStatus(200);
        // 200.000 float + 20.000 penjualan tunai + 10.000 cicilan piutang tunai
        $this->assertSame('230000.00', $current->json('data.expected_cash'));

        $closed = $this->closeShift($shiftId, '230000.00');
        $closed->assertStatus(200);
        $this->assertSame('0.00', $closed->json('data.variance'));
    }

    public function test_closing_with_exact_cash_has_zero_variance_and_no_journal(): void
    {
        $shift = $this->openShift('150000.00');

        $closed = $this->closeShift((string) $shift->json('data.id'), '150000.00');

        $closed->assertStatus(200);
        $this->assertSame('0.00', $closed->json('data.variance'));
        $this->assertNull($closed->json('data.variance_reason'));
        $this->assertNull($closed->json('data.journal_entry_no'));
        $this->assertSame('closed', $this->fetchShiftStatus((string) $shift->json('data.id')));
    }

    public function test_variance_requires_reason(): void
    {
        $shift = $this->openShift('100000.00');

        $closed = $this->closeShift((string) $shift->json('data.id'), '95000.00');

        $closed->assertStatus(409);
        $this->assertStringContainsStringIgnoringCase('penjelasan', (string) $closed->json('message'));
        $this->assertSame('open', $this->fetchShiftStatus((string) $shift->json('data.id')));

        $retry = $this->closeShift((string) $shift->json('data.id'), '95000.00', 'kurang untuk kembalian');
        $retry->assertStatus(200);
    }

    public function test_small_variance_posts_journal_to_shortage_account(): void
    {
        $shift = $this->openShift('100000.00');

        // Selisih Rp5.000 (di bawah ambang Rp10.000) => cukup alasan, tanpa approver.
        $closed = $this->closeShift((string) $shift->json('data.id'), '95000.00', 'salah kembalian');

        $closed->assertStatus(200);
        $this->assertSame('-5000.00', $closed->json('data.variance'));

        $entryNo = $closed->json('data.journal_entry_no');
        $this->assertNotNull($entryNo);

        $migrator = DB::connection('pgsql_migrator');
        $entryId = (string) $migrator->table('journal_entries')->where('entry_no', $entryNo)->value('id');

        $totals = (array) $migrator->selectOne(
            'SELECT COALESCE(SUM(debit),0) AS d, COALESCE(SUM(credit),0) AS c FROM journal_lines WHERE entry_id = ?',
            [$entryId],
        );
        $this->assertSame((string) $totals['d'], (string) $totals['c'], 'Jurnal selisih kas wajib balance.');

        $shortageDebit = (string) $migrator->table('journal_lines as l')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.entry_id', $entryId)->where('a.code', '5400')->value('l.debit');
        $this->assertSame('5000.00', $shortageDebit);
    }

    public function test_variance_over_threshold_requires_different_approver(): void
    {
        $shift = $this->openShift('100000.00');
        $shiftId = (string) $shift->json('data.id');

        // Rp50.000 > ambang Rp10.000, tanpa approver => ditolak.
        $noApprover = $this->closeShift($shiftId, '50000.00', 'kas hilang');
        $noApprover->assertStatus(409);
        $this->assertStringContainsStringIgnoringCase('persetujuan', (string) $noApprover->json('message'));

        // Approver = kasir penutup sendiri => ditolak (separation of duties).
        $selfApprove = $this->closeShift($shiftId, '50000.00', 'kas hilang', $this->cashierId);
        $selfApprove->assertStatus(409);
        $this->assertStringContainsStringIgnoringCase('boleh orang yang sama', (string) $selfApprove->json('message'));

        // Approver manager => diterima.
        $approved = $this->closeShift($shiftId, '50000.00', 'kas hilang', $this->managerId);
        $approved->assertStatus(200);
        $this->assertSame($this->managerId, $approved->json('data.approved_by'));
        $this->assertSame('-50000.00', $approved->json('data.variance'));
    }

    public function test_cannot_close_someone_elses_shift(): void
    {
        $shift = $this->openShift('100000.00');
        $shiftId = (string) $shift->json('data.id');

        $manager = $this->actingAs($this->userModel($this->managerId), 'sanctum')
            ->postJson('/api/v1/shifts/'.$shiftId.'/close', ['cash_counted' => '100000.00']);

        $manager->assertStatus(409);
        $this->assertStringContainsStringIgnoringCase('yang membuka shift', (string) $manager->json('message'));

        $this->closeShift($shiftId, '100000.00')->assertStatus(200);
    }

    public function test_cannot_close_twice(): void
    {
        $shift = $this->openShift('100000.00');
        $shiftId = (string) $shift->json('data.id');

        $this->closeShift($shiftId, '100000.00')->assertStatus(200);
        $again = $this->closeShift($shiftId, '100000.00');

        $again->assertStatus(409);
        $this->assertStringContainsStringIgnoringCase('sudah ditutup', (string) $again->json('message'));
    }

    public function test_database_itself_rejects_variance_without_reason_and_self_approval(): void
    {
        // Pertahanan lapis kedua: even kalau service dilewati (bug/impor langsung),
        // CHECK constraint di DB harus menolak. Ini yang membuat aturan tidak bisa
        // "dilupakan" oleh kode yang ditulis nanti.
        $shift = $this->openShift('100000.00');
        $shiftId = (string) $shift->json('data.id');
        $migrator = DB::connection('pgsql_migrator');

        try {
            $migrator->table('shift_closings')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantId,
                'shift_id' => $shiftId,
                'closed_by' => $this->cashierId,
                'cash_expected' => '100000.00',
                'cash_counted' => '90000.00',
                'variance_reason' => null,
                'approved_by' => null,
                'closed_at' => now(),
            ]);

            $this->fail('DB seharusnya menolak selisih tanpa alasan.');
        } catch (QueryException $exception) {
            $this->assertStringContainsStringIgnoringCase('chk_variance', $exception->getMessage());
        }

        try {
            $migrator->table('shift_closings')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantId,
                'shift_id' => $shiftId,
                'closed_by' => $this->cashierId,
                'cash_expected' => '100000.00',
                'cash_counted' => '40000.00',
                'variance_reason' => 'kas hilang',
                'approved_by' => $this->cashierId,
                'closed_at' => now(),
            ]);

            $this->fail('DB seharusnya menolak approver yang sama dengan penutup shift.');
        } catch (QueryException $exception) {
            $this->assertStringContainsStringIgnoringCase('chk_variance_sod', $exception->getMessage());
        }

        $this->closeShift($shiftId, '100000.00')->assertStatus(200);
    }

    // ------------------------------------------------------------- helpers

    private function openShift(string $openingFloat): TestResponse
    {
        return $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/shifts', [
                'opening_float' => $openingFloat,
                'cash_account_id' => $this->cashAccountId,
            ]);
    }

    private function openShiftAs(string $userId, string $openingFloat, string $cashAccountId): TestResponse
    {
        return $this->actingAs($this->userModel($userId), 'sanctum')
            ->postJson('/api/v1/shifts', [
                'opening_float' => $openingFloat,
                'cash_account_id' => $cashAccountId,
            ]);
    }

    private function closeShift(
        string $shiftId,
        string $cashCounted,
        ?string $reason = null,
        ?string $approverId = null,
    ): TestResponse {
        $payload = ['cash_counted' => $cashCounted];

        if ($reason !== null) {
            $payload['variance_reason'] = $reason;
        }

        if ($approverId !== null) {
            $payload['approver_user_id'] = $approverId;
        }

        return $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/shifts/'.$shiftId.'/close', $payload);
    }

    private function postSale(string $key, string $cashReceived): TestResponse
    {
        return $this->actingAs($this->cashier(), 'sanctum')->postJson('/api/v1/sales', [
            'items' => [['product_id' => $this->productId, 'qty' => '1']],
            'payment' => ['method' => 'cash', 'cash_received' => $cashReceived],
        ], ['Idempotency-Key' => $key]);
    }

    private string $productId = '';

    private function makeProductAndStock(): void
    {
        $migrator = DB::connection('pgsql_migrator');

        $this->productId = (string) Str::uuid7();
        $migrator->table('products')->insert([
            'id' => $this->productId, 'tenant_id' => $this->tenantId, 'sku' => 'SKU-SHIFT-'.$this->runTag,
            'name' => 'Produk Shift', 'kind' => 'goods', 'track_serial' => false,
            'sell_price' => '30000.00', 'cost_price' => '20000.0000', 'is_active' => true,
        ]);
        $migrator->table('product_stock')->insert([
            'tenant_id' => $this->tenantId, 'branch_id' => $this->branchId, 'product_id' => $this->productId,
            'qty_on_hand' => '5.000', 'avg_cost' => '20000.0000', 'updated_at' => now(),
        ]);

        // Saldo awal wajib punya movement sendiri (INV-4: cache stok harus bisa
        // dijelaskan oleh stock_movements).
        $migrator->table('stock_movements')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantId, 'branch_id' => $this->branchId, 'product_id' => $this->productId,
            'lot_id' => null, 'qty_change' => '5.000', 'unit_cost' => '20000.0000',
            'reason' => 'adjustment', 'ref_type' => 'opening_balance', 'ref_id' => null,
            'business_date' => now()->format('Y-m-d'), 'occurred_at' => now(), 'created_by' => $this->cashierId,
        ]);
    }

    private function fetchShiftStatus(string $shiftId): string
    {
        return (string) DB::connection('pgsql_migrator')->table('cash_shifts')->where('id', $shiftId)->value('status');
    }

    private function cashier(): User
    {
        return $this->userModel($this->cashierId);
    }

    private function userModel(string $userId): User
    {
        $user = new User;
        $user->forceFill([
            'id' => $userId,
            'tenant_id' => $this->tenantId,
            'name' => 'Pengguna Uji Shift',
            'email' => 'uji-shift@konter.local',
            'status' => 'active',
        ]);

        return $user;
    }

    /**
     * @param  list<string>  $roleCodes
     */
    private function makeUser(string $email, array $roleCodes): string
    {
        $migrator = DB::connection('pgsql_migrator');
        $userId = (string) Str::uuid7();

        $migrator->table('users')->insert([
            'id' => $userId,
            'tenant_id' => $this->tenantId,
            'name' => 'Pengguna Uji '.$email,
            'email' => $email,
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
            'default_branch_id' => $this->branchId,
        ]);

        foreach ($roleCodes as $roleCode) {
            $roleId = (string) $migrator->table('roles')
                ->where('tenant_id', $this->tenantId)->where('code', $roleCode)->value('id');

            if ($roleId !== '') {
                $migrator->table('user_role_assignments')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $this->tenantId,
                    'user_id' => $userId,
                    'role_id' => $roleId,
                    'branch_id' => null,
                ]);
            }
        }

        return $userId;
    }
}
