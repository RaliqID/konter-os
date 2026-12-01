<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * G3-4 · Piutang pelanggan: aging, detail, pelunasan bertahap, dan write-off (spec.md §6.6).
 *
 * Test menulis ke DB nyata (Postgres 18) dan memverifikasi baris transaksi,
 * jurnal double-entry, serta audit log append-only.
 */
final class ReceivableFlowTest extends TestCase
{
    private string $tenantId;

    private string $branchId;

    private string $cashAccountId;

    private string $cashierId;

    private string $ownerId;

    private string $shiftId;

    private string $productId;

    private string $customerId;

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

        $this->cashAccountId = (string) $migrator->table('cash_accounts')
            ->where('tenant_id', $this->tenantId)
            ->where('kind', 'till')
            ->value('id');

        if ($this->cashAccountId === '') {
            $this->cashAccountId = (string) Str::uuid7();
            $accountId = (string) $migrator->table('accounts')
                ->where('tenant_id', $this->tenantId)
                ->where('code', '1101')
                ->value('id');

            $migrator->table('cash_accounts')->insert([
                'id' => $this->cashAccountId,
                'tenant_id' => $this->tenantId,
                'branch_id' => $this->branchId,
                'account_id' => $accountId,
                'name' => 'Kas Laci Uji',
                'kind' => 'till',
                'is_active' => true,
            ]);
        }

        $this->cashierId = $this->makeUser('Kasir Uji Piutang', 'kasir-ar-'.$this->runTag.'@konter.local', ['kasir']);
        $this->ownerId = $this->makeUser('Owner Uji Piutang', 'owner-ar-'.$this->runTag.'@konter.local', ['owner']);

        $this->shiftId = (string) Str::uuid7();
        $migrator->table('cash_shifts')->insert([
            'id' => $this->shiftId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'cash_account_id' => $this->cashAccountId,
            'opened_by' => $this->cashierId,
            'opened_at' => now(),
            'opening_float' => '200000.00',
            'business_date' => now()->format('Y-m-d'),
            'status' => 'open',
        ]);

        $this->productId = $this->makeProduct('AR', '15000.00', '9000.0000', '10.000');

        $this->customerId = (string) Str::uuid7();
        $this->customerName = 'Pelanggan Uji Piutang '.$this->runTag;
        $migrator->table('customers')->insert([
            'id' => $this->customerId,
            'tenant_id' => $this->tenantId,
            'name' => $this->customerName,
        ]);
    }

    protected function tearDown(): void
    {
        $migrator = DB::connection('pgsql_migrator');

        // Tabel finansial & audit bersifat append-only (FK RESTRICT), jadi hanya cache stok
        // yang dibersihkan; runTag menjaga keunikan antar eksekusi test.
        $migrator->statement('DELETE FROM product_stock WHERE product_id = ?', [$this->productId]);

        parent::tearDown();
    }

    public function test_can_list_open_receivables_with_aging_buckets(): void
    {
        $created = $this->createPartialSaleAndReceivable('list');

        $response = $this->actingAs($this->cashier(), 'sanctum')
            ->getJson('/api/v1/receivables');

        $response->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, (int) $response->json('meta.count'));

        /** @var list<array<string, mixed>> $rows */
        $rows = $response->json('data') ?? [];
        $matched = null;

        foreach ($rows as $row) {
            if (($row['id'] ?? null) === $created['receivable_id']) {
                $matched = $row;
                break;
            }
        }

        $this->assertNotNull($matched, 'Piutang hasil penjualan partial harus muncul di daftar piutang terbuka.');
        $this->assertSame($created['receivable_id'], $matched['id']);
        $this->assertSame($this->customerName, $matched['customer_name']);
        $this->assertSame('15000.00', $matched['amount']);
        $this->assertSame('5000.00', $matched['paid_amount']);
        $this->assertSame('10000.00', $matched['outstanding']);
        $this->assertSame('partial', $matched['status']);
        $this->assertSame(0, $matched['overdue_days']);
        $this->assertSame('current', $matched['bucket']);
    }

    public function test_can_show_receivable_detail_and_payment_history(): void
    {
        $created = $this->createPartialSaleAndReceivable('show');
        $receivableId = $created['receivable_id'];

        $initial = $this->actingAs($this->cashier(), 'sanctum')
            ->getJson('/api/v1/receivables/'.$receivableId);

        $initial->assertStatus(200);
        $this->assertSame($receivableId, $initial->json('data.id'));
        $this->assertSame($this->customerName, $initial->json('data.customer_name'));
        $this->assertSame('15000.00', $initial->json('data.amount'));
        $this->assertSame('5000.00', $initial->json('data.paid_amount'));
        $this->assertSame('10000.00', $initial->json('data.outstanding'));
        $this->assertSame('current', $initial->json('data.bucket'));
        $this->assertSame([], $initial->json('data.payments'));

        $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/pay', [
                'amount' => '4000.00',
                'method' => 'cash',
                'reference' => 'CICIL-SHOW',
            ])
            ->assertStatus(200);

        $afterPay = $this->actingAs($this->cashier(), 'sanctum')
            ->getJson('/api/v1/receivables/'.$receivableId);

        $afterPay->assertStatus(200);
        $this->assertSame('6000.00', $afterPay->json('data.outstanding'));
        $payments = $afterPay->json('data.payments');
        $this->assertIsArray($payments);
        $this->assertCount(1, $payments);
        $this->assertSame('4000.00', $payments[0]['amount']);
        $this->assertSame($this->cashAccountId, $payments[0]['cash_account_id']);
        $this->assertNotEmpty($payments[0]['journal_entry_id']);

        $migrator = DB::connection('pgsql_migrator');
        $otherTenantId = (string) Str::uuid7();
        $intruderId = (string) Str::uuid7();

        $migrator->table('tenants')->insert([
            'id' => $otherTenantId,
            'name' => 'Tenant Lain AR',
            'timezone' => 'Asia/Jakarta',
        ]);

        $migrator->table('users')->insert([
            'id' => $intruderId,
            'tenant_id' => $otherTenantId,
            'name' => 'Penyusup AR',
            'email' => 'intruder-ar-'.substr(str_replace('-', '', $intruderId), 0, 10).'@konter.local',
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
        ]);

        try {
            $intruder = new User;
            $intruder->forceFill([
                'id' => $intruderId,
                'tenant_id' => $otherTenantId,
                'name' => 'Penyusup AR',
                'email' => 'intruder-ar@konter.local',
                'status' => 'active',
            ]);

            $this->actingAs($intruder, 'sanctum')
                ->getJson('/api/v1/receivables/'.$receivableId)
                ->assertStatus(404);
        } finally {
            $migrator->statement('DELETE FROM users WHERE id = ?', [$intruderId]);
            $migrator->statement('DELETE FROM tenants WHERE id = ?', [$otherTenantId]);
        }
    }

    public function test_can_pay_receivable_partially_and_then_fully(): void
    {
        $created = $this->createPartialSaleAndReceivable('pay-gradual');
        $receivableId = $created['receivable_id'];
        $saleId = $created['sale_id'];
        $migrator = DB::connection('pgsql_migrator');

        $firstPay = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/pay', [
                'amount' => '5000.00',
                'method' => 'cash',
                'reference' => 'CICIL-1',
            ]);

        $firstPay->assertStatus(200);
        $this->assertSame('partial', $firstPay->json('data.status'));
        $this->assertSame('5000.00', $firstPay->json('data.amount_paid'));
        $this->assertSame('10000.00', $firstPay->json('data.paid_amount_total'));
        $this->assertSame('5000.00', $firstPay->json('data.outstanding'));
        $this->assertNotEmpty($firstPay->json('data.journal_entry_no'));

        $firstJournalId = (string) $firstPay->json('data.journal_entry_id');
        $this->assertNotEmpty($firstJournalId);

        $this->assertSame(
            'partial',
            (string) $migrator->table('transactions')->where('id', $saleId)->value('payment_status'),
        );

        $secondPay = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/pay', [
                'amount' => '5000.00',
                'method' => 'cash',
                'reference' => 'CICIL-2',
            ]);

        $secondPay->assertStatus(200);
        $this->assertSame('paid', $secondPay->json('data.status'));
        $this->assertSame('5000.00', $secondPay->json('data.amount_paid'));
        $this->assertSame('15000.00', $secondPay->json('data.paid_amount_total'));
        $this->assertSame('0.00', $secondPay->json('data.outstanding'));
        $this->assertNotEmpty($secondPay->json('data.journal_entry_no'));

        $secondJournalId = (string) $secondPay->json('data.journal_entry_id');
        $this->assertNotEmpty($secondJournalId);

        $this->assertSame(
            'paid',
            (string) $migrator->table('transactions')->where('id', $saleId)->value('payment_status'),
        );

        $receivableRow = $migrator->table('receivables')->where('id', $receivableId)->first();
        $this->assertNotNull($receivableRow);
        $this->assertSame('paid', (string) $receivableRow->status);
        $this->assertSame('15000.00', (string) $receivableRow->paid_amount);

        $paymentCount = $migrator->table('receivable_payments')
            ->where('receivable_id', $receivableId)
            ->count();
        $this->assertSame(2, $paymentCount);

        $this->assertJournalBalancedWithAccounts($firstJournalId, '1101', '1200', '5000.00');
        $this->assertJournalBalancedWithAccounts($secondJournalId, '1101', '1200', '5000.00');

        $auditCount = $migrator->table('audit_logs')
            ->where('resource_type', 'receivable')
            ->where('resource_id', $receivableId)
            ->where('action', 'receivable.pay')
            ->count();
        $this->assertSame(2, $auditCount);
    }

    public function test_overpayment_is_rejected_with_422(): void
    {
        $created = $this->createPartialSaleAndReceivable('overpay');
        $receivableId = $created['receivable_id'];
        $migrator = DB::connection('pgsql_migrator');

        $response = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/pay', [
                'amount' => '15000.00',
                'method' => 'cash',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['amount']);
        $this->assertStringContainsStringIgnoringCase('melebihi', (string) $response->json('message'));

        $this->assertSame(
            0,
            $migrator->table('receivable_payments')->where('receivable_id', $receivableId)->count(),
        );
        $this->assertSame(
            '5000.00',
            (string) $migrator->table('receivables')->where('id', $receivableId)->value('paid_amount'),
        );
    }

    public function test_zero_or_negative_payment_is_rejected(): void
    {
        $created = $this->createPartialSaleAndReceivable('zero-neg');
        $receivableId = $created['receivable_id'];
        $migrator = DB::connection('pgsql_migrator');

        $zeroResponse = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/pay', [
                'amount' => '0.00',
                'method' => 'cash',
            ]);

        $zeroResponse->assertStatus(422);
        $zeroResponse->assertJsonValidationErrors(['amount']);

        $negativeResponse = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/pay', [
                'amount' => '-1000.00',
                'method' => 'cash',
            ]);

        $negativeResponse->assertStatus(422);
        $negativeResponse->assertJsonValidationErrors(['amount']);

        $this->assertSame(
            0,
            $migrator->table('receivable_payments')->where('receivable_id', $receivableId)->count(),
        );
    }

    public function test_write_off_requires_owner_and_reason_and_posts_expense_journal(): void
    {
        $created = $this->createPartialSaleAndReceivable('writeoff');
        $receivableId = $created['receivable_id'];
        $migrator = DB::connection('pgsql_migrator');

        $cashierAttempt = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/write-off', [
                'reason' => 'Pelanggan tidak bisa dihubungi',
            ]);

        $cashierAttempt->assertStatus(403);
        $this->assertSame(
            'partial',
            (string) $migrator->table('receivables')->where('id', $receivableId)->value('status'),
        );

        $missingReason = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/write-off', [
                'reason' => '',
            ]);

        $missingReason->assertStatus(422);
        $missingReason->assertJsonValidationErrors(['reason']);

        $reason = 'Pelanggan pindah domisili dan piutang dinyatakan tak tertagih';
        $ownerWriteOff = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/write-off', [
                'reason' => $reason,
            ]);

        $ownerWriteOff->assertStatus(200);
        $this->assertSame($receivableId, $ownerWriteOff->json('data.receivable_id'));
        $this->assertSame('written_off', $ownerWriteOff->json('data.status'));
        $this->assertSame('10000.00', $ownerWriteOff->json('data.written_off_amount'));
        $this->assertSame('0.00', $ownerWriteOff->json('data.outstanding'));
        $this->assertSame($reason, $ownerWriteOff->json('data.reason'));
        $this->assertNotEmpty($ownerWriteOff->json('data.journal_entry_no'));

        $journalEntryId = (string) $ownerWriteOff->json('data.journal_entry_id');
        $this->assertNotEmpty($journalEntryId);

        $receivableRow = $migrator->table('receivables')->where('id', $receivableId)->first();
        $this->assertNotNull($receivableRow, 'Write-off tidak boleh menghapus baris receivables.');
        $this->assertSame('written_off', (string) $receivableRow->status);

        $this->assertJournalBalancedWithAccounts($journalEntryId, '6100', '1200', '10000.00');

        $auditLog = $migrator->table('audit_logs')
            ->where('resource_type', 'receivable')
            ->where('resource_id', $receivableId)
            ->where('action', 'receivable.write_off')
            ->first();
        $this->assertNotNull($auditLog);
        $this->assertSame($reason, (string) $auditLog->reason);

        $repeatWriteOff = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$receivableId.'/write-off', [
                'reason' => 'Percobaan write-off kedua yang harus ditolak',
            ]);
        $repeatWriteOff->assertStatus(422);

        $paidCase = $this->createPartialSaleAndReceivable('writeoff-paid');
        $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$paidCase['receivable_id'].'/pay', [
                'amount' => '10000.00',
                'method' => 'cash',
            ])
            ->assertStatus(200);

        $writeOffPaid = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/receivables/'.$paidCase['receivable_id'].'/write-off', [
                'reason' => 'Percobaan write-off piutang yang sudah lunas',
            ]);
        $writeOffPaid->assertStatus(422);
    }

    /**
     * @return array{sale_id: string, receivable_id: string}
     */
    private function createPartialSaleAndReceivable(string $keySuffix, string $cashReceived = '5000.00'): array
    {
        $response = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/sales', [
                'items' => [
                    ['product_id' => $this->productId, 'qty' => '1'],
                ],
                'payment' => ['method' => 'cash', 'cash_received' => $cashReceived],
                'customer_id' => $this->customerId,
            ], ['Idempotency-Key' => 'ar-'.$keySuffix.'-'.$this->runTag]);

        $response->assertStatus(201);
        $this->assertSame('partial', $response->json('data.payment_status'));

        $saleId = (string) $response->json('data.id');
        $receivableId = (string) DB::connection('pgsql_migrator')->table('receivables')
            ->where('transaction_id', $saleId)
            ->value('id');

        $this->assertNotEmpty($receivableId);

        return [
            'sale_id' => $saleId,
            'receivable_id' => $receivableId,
        ];
    }

    private function assertJournalBalancedWithAccounts(
        string $entryId,
        string $debitCode,
        string $creditCode,
        string $expectedAmount,
    ): void {
        $migrator = DB::connection('pgsql_migrator');

        $totals = (array) $migrator->selectOne(
            'SELECT COALESCE(SUM(debit),0) AS d, COALESCE(SUM(credit),0) AS c FROM journal_lines WHERE entry_id = ?',
            [$entryId],
        );

        $this->assertSame((string) $totals['d'], (string) $totals['c'], 'Jurnal wajib balance.');
        $this->assertSame($expectedAmount, (string) $totals['d']);

        $debitAmount = (string) $migrator->table('journal_lines as l')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.entry_id', $entryId)
            ->where('a.code', $debitCode)
            ->value('l.debit');
        $this->assertSame($expectedAmount, $debitAmount);

        $creditAmount = (string) $migrator->table('journal_lines as l')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.entry_id', $entryId)
            ->where('a.code', $creditCode)
            ->value('l.credit');
        $this->assertSame($expectedAmount, $creditAmount);
    }

    private function cashier(): User
    {
        return $this->userModel($this->cashierId, 'Kasir Uji Piutang', 'kasir-ar@konter.local');
    }

    private function owner(): User
    {
        return $this->userModel($this->ownerId, 'Owner Uji Piutang', 'owner-ar@konter.local');
    }

    private function userModel(string $userId, string $name, string $email): User
    {
        $user = new User;
        $user->forceFill([
            'id' => $userId,
            'tenant_id' => $this->tenantId,
            'name' => $name,
            'email' => $email,
            'status' => 'active',
        ]);

        return $user;
    }

    /**
     * @param  list<string>  $roleCodes
     */
    private function makeUser(string $name, string $email, array $roleCodes): string
    {
        $migrator = DB::connection('pgsql_migrator');
        $userId = (string) Str::uuid7();

        $migrator->table('users')->insert([
            'id' => $userId,
            'tenant_id' => $this->tenantId,
            'name' => $name,
            'email' => $email,
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
            'default_branch_id' => $this->branchId,
        ]);

        foreach ($roleCodes as $roleCode) {
            $roleId = (string) $migrator->table('roles')
                ->where('tenant_id', $this->tenantId)
                ->where('code', $roleCode)
                ->value('id');

            if ($roleId === '') {
                $roleId = (string) Str::uuid7();
                $migrator->table('roles')->insert([
                    'id' => $roleId,
                    'tenant_id' => $this->tenantId,
                    'code' => $roleCode,
                    'name' => ucfirst($roleCode),
                ]);
            }

            $migrator->table('user_role_assignments')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantId,
                'user_id' => $userId,
                'role_id' => $roleId,
                'branch_id' => null,
            ]);
        }

        return $userId;
    }

    private function makeProduct(string $tag, string $sellPrice, string $costPrice, string $qtyOnHand): string
    {
        $migrator = DB::connection('pgsql_migrator');
        $productId = (string) Str::uuid7();

        $migrator->table('products')->insert([
            'id' => $productId,
            'tenant_id' => $this->tenantId,
            'sku' => 'SKU-'.$tag.'-'.$this->runTag,
            'name' => 'Produk '.$tag,
            'kind' => 'goods',
            'track_serial' => false,
            'sell_price' => $sellPrice,
            'cost_price' => $costPrice,
            'is_active' => true,
        ]);

        $migrator->table('product_stock')->insert([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'product_id' => $productId,
            'qty_on_hand' => $qtyOnHand,
            'avg_cost' => $costPrice,
            'updated_at' => now(),
        ]);

        // Saldo awal butuh movement pendamping agar INV-4 (cache stok vs stock_movements) tetap konsisten.
        $migrator->table('stock_movements')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'product_id' => $productId,
            'lot_id' => null,
            'qty_change' => $qtyOnHand,
            'unit_cost' => $costPrice,
            'reason' => 'adjustment',
            'ref_type' => 'opening_balance',
            'ref_id' => null,
            'business_date' => now()->format('Y-m-d'),
            'occurred_at' => now(),
            'created_by' => $this->cashierId,
        ]);

        return $productId;
    }
}
