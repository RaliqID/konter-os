<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * G3-5 · Void/refund berbasis reversal + window & threshold D-019 (spec.md §6.3/§6.16 · permissions.md §C/§D).
 *
 * Test menulis ke DB nyata (Postgres 18) dan memverifikasi:
 *  - Transaksi confirmed TIDAK pernah berubah menjadi voided; dibuat baris baru dengan reverses_transaction_id.
 *  - Pengembalian stok lewat stock_movements baru (`return_in`), bukan update baris lama.
 *  - Jurnal pembalik double-entry (`reverses_entry_id`) balance & konsisten dengan account_balances.
 *  - Window 15 menit, threshold Rp50.000 / Rp500.000, shift ditutup, dan batas keras 7 hari bisnis.
 *  - Separation of duties mutlak: creator != approver (pembuat transaksi maupun pengaju void).
 */
final class VoidRefundFlowTest extends TestCase
{
    private string $tenantId;

    private string $branchId;

    private string $cashAccountId;

    private string $cashierId;

    private string $otherCashierId;

    private string $managerId;

    private string $ownerId;

    private string $secondOwnerId;

    private string $staffId;

    private string $shiftId;

    private string $productSmallId;

    private string $productMediumId;

    private string $productLargeId;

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

        // Laci sendiri per test: DB kini menegakkan "satu laci satu shift terbuka"
        // (uq_cash_shifts_one_open_per_cash_account), jadi memakai laci bersama
        // antar test menghasilkan kegagalan palsu, bukan menguji perilaku aplikasi.
        $this->cashAccountId = (string) Str::uuid7();
        $tillAccountId = (string) $migrator->table('accounts')
            ->where('tenant_id', $this->tenantId)
            ->where('code', '1101')
            ->value('id');

        $migrator->table('cash_accounts')->insert([
            'id' => $this->cashAccountId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'account_id' => $tillAccountId,
            'name' => 'Kas Laci Uji '.Str::lower(Str::random(8)),
            'kind' => 'till',
            'is_active' => true,
        ]);
        $this->cashierId = $this->makeUser('Kasir 1 Void', 'kasir1-void-'.$this->runTag.'@konter.local', ['kasir']);
        $this->otherCashierId = $this->makeUser('Kasir 2 Void', 'kasir2-void-'.$this->runTag.'@konter.local', ['kasir']);
        $this->managerId = $this->makeUser('Manager Void', 'manager-void-'.$this->runTag.'@konter.local', ['manager']);
        $this->ownerId = $this->makeUser('Owner 1 Void', 'owner1-void-'.$this->runTag.'@konter.local', ['owner']);
        $this->secondOwnerId = $this->makeUser('Owner 2 Void', 'owner2-void-'.$this->runTag.'@konter.local', ['owner']);
        $this->staffId = $this->makeUser('Staff Void', 'staff-void-'.$this->runTag.'@konter.local', ['staff']);

        $this->shiftId = (string) Str::uuid7();
        $migrator->table('cash_shifts')->insert([
            'id' => $this->shiftId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'cash_account_id' => $this->cashAccountId,
            'opened_by' => $this->cashierId,
            'opened_at' => now(),
            'opening_float' => '200000.00',
            'business_date' => $this->currentBusinessDate(),
            'status' => 'open',
        ]);

        $this->productSmallId = $this->makeProduct('VR-S', '15000.00', '9000.0000', '10.000');
        $this->productMediumId = $this->makeProduct('VR-M', '120000.00', '80000.0000', '10.000');
        $this->productLargeId = $this->makeProduct('VR-L', '600000.00', '450000.0000', '10.000');
    }

    protected function tearDown(): void
    {
        $migrator = DB::connection('pgsql_migrator');

        $migrator->statement(
            'DELETE FROM product_stock WHERE product_id IN (?, ?, ?)',
            [$this->productSmallId, $this->productMediumId, $this->productLargeId],
        );

        parent::tearDown();
    }

    public function test_small_reversal_within_15m_succeeds_without_approval_and_reverses_stock_journal_and_audit(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productSmallId,
            qty: '2',
            cashReceived: '30000.00',
            keySuffix: 'small-happy',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        $migrator = DB::connection('pgsql_migrator');
        $this->assertSame(
            '8.000',
            (string) $migrator->table('product_stock')->where('product_id', $this->productSmallId)->value('qty_on_hand'),
        );

        // Expected cash sebelum reversal = 200.000 + 30.000 = 230.000.
        $currentBefore = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->getJson('/api/v1/shifts/current');
        $currentBefore->assertStatus(200);
        $this->assertSame('230000.00', $currentBefore->json('data.expected_cash'));

        $reason = 'Salah input jumlah barang oleh kasir';
        $voidResponse = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => $reason,
            ], ['Idempotency-Key' => 'void-small-'.$this->runTag]);

        $voidResponse->assertStatus(200);
        $reversalId = (string) $voidResponse->json('data.reversal_transaction_id');
        $this->assertNotEmpty($reversalId);
        $this->assertNotSame($saleId, $reversalId);
        $this->assertSame('confirmed', $voidResponse->json('data.original_lifecycle'));
        $this->assertSame('reversed', $voidResponse->json('data.original_reversal_status'));
        $this->assertSame($saleId, $voidResponse->json('data.reverses_transaction_id'));
        $this->assertSame('30000.00', $voidResponse->json('data.total_reversed'));
        $this->assertFalse((bool) $voidResponse->json('data.approval_required'));
        $this->assertFalse((bool) $voidResponse->json('data.idempotent_replay'));

        // Transaksi asli TIDAK BOLEH berubah jadi voided; tetap confirmed.
        $originalRow = $migrator->table('transactions')->where('id', $saleId)->first();
        $this->assertNotNull($originalRow);
        $this->assertSame('confirmed', (string) $originalRow->lifecycle);
        $this->assertSame('reversed', (string) $originalRow->reversal_status);

        // Baris transaksi reversal baru terbentuk dengan reverses_transaction_id menunjuk transaksi asli.
        $reversalRow = $migrator->table('transactions')->where('id', $reversalId)->first();
        $this->assertNotNull($reversalRow);
        $this->assertSame('confirmed', (string) $reversalRow->lifecycle);
        $this->assertSame($saleId, (string) $reversalRow->reverses_transaction_id);
        $this->assertSame('-30000.00', (string) $reversalRow->total);
        $this->assertSame($reason, (string) $reversalRow->void_reason);

        // Baris stock_movements lama ('sale') tetap ada dan tidak diubah; baris baru 'return_in' ditambahkan.
        $saleMovement = $migrator->table('stock_movements')
            ->where('ref_id', $saleId)
            ->where('reason', 'sale')
            ->first();
        $this->assertNotNull($saleMovement);
        $this->assertSame('-2.000', (string) $saleMovement->qty_change);

        $returnMovement = $migrator->table('stock_movements')
            ->where('ref_id', $reversalId)
            ->where('reason', 'return_in')
            ->first();
        $this->assertNotNull($returnMovement);
        $this->assertSame('2.000', (string) $returnMovement->qty_change);
        $this->assertSame('9000.0000', (string) $returnMovement->unit_cost);

        // Stok produk kembali ke 10.000 dan cocok dengan SUM(stock_movements) (INV-4).
        $this->assertSame(
            '10.000',
            (string) $migrator->table('product_stock')->where('product_id', $this->productSmallId)->value('qty_on_hand'),
        );
        $sumMovements = (string) $migrator->table('stock_movements')
            ->where('product_id', $this->productSmallId)
            ->sum('qty_change');
        $this->assertSame('10.000', number_format((float) $sumMovements, 3, '.', ''));

        // Jurnal pembalik balance dan menunjuk reverses_entry_id ke jurnal asli.
        $originalJournalId = (string) $migrator->table('journal_entries')
            ->where('source_type', 'sale')
            ->where('source_id', $saleId)
            ->value('id');
        $reversalJournalId = (string) $voidResponse->json('data.journal_entry_id');
        $reversalJournal = $migrator->table('journal_entries')->where('id', $reversalJournalId)->first();

        $this->assertNotNull($reversalJournal);
        $this->assertSame('sale_reversal', (string) $reversalJournal->source_type);
        $this->assertSame($reversalId, (string) $reversalJournal->source_id);
        $this->assertSame($originalJournalId, (string) $reversalJournal->reverses_entry_id);

        $totals = (array) $migrator->selectOne(
            'SELECT COALESCE(SUM(debit),0) AS d, COALESCE(SUM(credit),0) AS c FROM journal_lines WHERE entry_id = ?',
            [$reversalJournalId],
        );
        $this->assertSame((string) $totals['d'], (string) $totals['c']);
        $this->assertSame('48000.00', (string) $totals['d']); // 30.000 penjualan + 18.000 HPP

        // Expected cash shift kembali tepat ke opening_float 200.000.
        $currentAfter = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->getJson('/api/v1/shifts/current');
        $currentAfter->assertStatus(200);
        $this->assertSame('200000.00', $currentAfter->json('data.expected_cash'));

        // Audit log tercatat dengan alasan.
        $audit = $migrator->table('audit_logs')
            ->where('resource_type', 'transaction')
            ->where('resource_id', $saleId)
            ->where('action', 'sale.refund')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($reason, (string) $audit->reason);

        // Idempotency replay untuk key yang sama mengembalikan respons yang sama tanpa transaksi kedua.
        $replay = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => $reason,
            ], ['Idempotency-Key' => 'void-small-'.$this->runTag]);

        $replay->assertStatus(200);
        $this->assertSame($reversalId, $replay->json('data.reversal_transaction_id'));
        $this->assertTrue((bool) $replay->json('data.idempotent_replay'));
        $this->assertSame(1, $migrator->table('transactions')->where('reverses_transaction_id', $saleId)->count());
    }

    public function test_medium_amount_over_50k_requires_manager_approval_and_rejects_kasir_approver(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productMediumId,
            qty: '1',
            cashReceived: '120000.00',
            keySuffix: 'medium',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        // Tanpa approver -> 422.
        $noApprover = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Pelanggan ganti tipe casing',
            ]);
        $noApprover->assertStatus(422);
        $noApprover->assertJsonValidationErrors(['approver_user_id']);

        // Approver kasir lain -> 422 (harus manager/owner).
        $kasirApprover = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Pelanggan ganti tipe casing',
                'approver_user_id' => $this->otherCashierId,
            ]);
        $kasirApprover->assertStatus(422);

        // Approver manager -> 200 + baris approval_requests tercatat.
        $approved = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Pelanggan ganti tipe casing',
                'approver_user_id' => $this->managerId,
                'note' => 'Tukar barang di kasir',
            ]);
        $approved->assertStatus(200);
        $this->assertTrue((bool) $approved->json('data.approval_required'));
        $this->assertSame('manager', $approved->json('data.required_approval_role'));
        $this->assertSame($this->managerId, $approved->json('data.approved_by'));

        $approvalId = (string) $approved->json('data.approval_request_id');
        $this->assertNotEmpty($approvalId);

        $approvalRow = DB::connection('pgsql_migrator')->table('approval_requests')->where('id', $approvalId)->first();
        $this->assertNotNull($approvalRow);
        $this->assertSame('approved', (string) $approvalRow->status);
        $this->assertSame($this->cashierId, (string) $approvalRow->requested_by);
        $this->assertSame($this->managerId, (string) $approvalRow->decided_by);
    }

    public function test_large_amount_over_500k_requires_owner_approval_and_rejects_manager(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productLargeId,
            qty: '1',
            cashReceived: '600000.00',
            keySuffix: 'large',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        // > Rp500.000 dengan approver manager -> 422 (wajib owner).
        $managerAttempt = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Unit cacat pabrik saat dites',
                'approver_user_id' => $this->managerId,
            ]);
        $managerAttempt->assertStatus(422);
        $managerAttempt->assertJsonValidationErrors(['approver_user_id']);

        // > Rp500.000 dengan approver owner -> 200.
        $ownerApproved = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Unit cacat pabrik saat dites',
                'approver_user_id' => $this->ownerId,
                'device_id' => 'POS-01',
            ]);
        $ownerApproved->assertStatus(200);
        $this->assertSame('owner', $ownerApproved->json('data.required_approval_role'));
        $this->assertSame($this->ownerId, $ownerApproved->json('data.approved_by'));
    }

    public function test_reversal_outside_15_minute_window_requires_owner_even_for_small_amount(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productSmallId,
            qty: '1',
            cashReceived: '15000.00',
            keySuffix: 'window15',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        // Mundurkan confirmed_at 16 menit ke belakang (di luar window 15 menit).
        DB::connection('pgsql_migrator')->table('transactions')
            ->where('id', $saleId)
            ->update(['confirmed_at' => now()->subMinutes(16)]);

        // Tanpa approval -> 422.
        $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Pembeli kembali setelah 16 menit',
            ])
            ->assertStatus(422);

        // Manager -> 422 (di luar window 15 menit wajib owner per D-019).
        $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Pembeli kembali setelah 16 menit',
                'approver_user_id' => $this->managerId,
            ])
            ->assertStatus(422);

        // Owner -> 200.
        $ok = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Pembeli kembali setelah 16 menit',
                'approver_user_id' => $this->ownerId,
            ]);
        $ok->assertStatus(200);
        $this->assertSame('owner', $ok->json('data.required_approval_role'));
    }

    public function test_reversal_after_7_business_days_is_hard_blocked_even_for_owner(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productSmallId,
            qty: '1',
            cashReceived: '15000.00',
            keySuffix: 'hard7d',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        $eightDaysAgo = (new \DateTimeImmutable($this->currentBusinessDate()))
            ->modify('-8 days')
            ->format('Y-m-d');

        DB::connection('pgsql_migrator')->table('transactions')
            ->where('id', $saleId)
            ->update([
                'business_date' => $eightDaysAgo,
                'confirmed_at' => now()->subDays(8),
            ]);

        $blocked = $this->actingAs($this->userModel($this->ownerId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Koreksi transaksi lama 8 hari',
                'approver_user_id' => $this->secondOwnerId,
            ]);

        $blocked->assertStatus(403);
        $this->assertStringContainsStringIgnoringCase('7 hari', (string) $blocked->json('message'));

        // Pastikan transaksi tetap utuh dan tidak ada dokumen reversal.
        $this->assertSame(
            'none',
            (string) DB::connection('pgsql_migrator')->table('transactions')->where('id', $saleId)->value('reversal_status'),
        );
    }

    public function test_sod_enforces_creator_cannot_approve_own_transaction_or_own_void_request(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productMediumId,
            qty: '1',
            cashReceived: '120000.00',
            keySuffix: 'sod-1',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        // 1. Pengaju void (manager) mencoba meng-approve permintaannya sendiri -> 422.
        $selfRequester = $this->actingAs($this->userModel($this->managerId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Manager self-approve test',
                'approver_user_id' => $this->managerId,
            ]);
        $selfRequester->assertStatus(422);
        $this->assertStringContainsStringIgnoringCase('creator != approver', (string) $selfRequester->json('message'));

        // 2. Jika transaksi dibuat oleh manager (lewat shift manager), kasir lain tidak bisa pakai manager tersebut sebagai approver.
        $managerShiftId = (string) Str::uuid7();
        $migrator = DB::connection('pgsql_migrator');

        // Manager memakai laci terpisah: satu laci fisik tidak boleh punya dua shift
        // terbuka (ditegakkan uq_cash_shifts_one_open_per_cash_account).
        $managerTillId = (string) Str::uuid7();
        $migrator->table('cash_accounts')->insert([
            'id' => $managerTillId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'account_id' => (string) $migrator->table('accounts')
                ->where('tenant_id', $this->tenantId)->where('code', '1101')->value('id'),
            'name' => 'Kas Laci Manager '.Str::lower(Str::random(8)),
            'kind' => 'till',
            'is_active' => true,
        ]);

        $migrator->table('cash_shifts')->insert([
            'id' => $managerShiftId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'cash_account_id' => $managerTillId,
            'opened_by' => $this->managerId,
            'opened_at' => now(),
            'opening_float' => '100000.00',
            'business_date' => $this->currentBusinessDate(),
            'status' => 'open',
        ]);

        $managerSale = $this->createSale(
            actorId: $this->managerId,
            productId: $this->productMediumId,
            qty: '1',
            cashReceived: '120000.00',
            keySuffix: 'sod-mgr-sale',
        );
        $managerSale->assertStatus(201);
        $managerSaleId = (string) $managerSale->json('data.id');

        $creatorAsApprover = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$managerSaleId.'/void', [
                'reason' => 'Kasir ajukan void tapi approver adalah pembuat nota',
                'approver_user_id' => $this->managerId,
            ]);
        $creatorAsApprover->assertStatus(422);
        $this->assertStringContainsStringIgnoringCase('creator != approver', (string) $creatorAsApprover->json('message'));

        // Owner lain (bukan pembuat transaksi dan bukan pengaju) berhasil -> 200.
        $validApprover = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$managerSaleId.'/void', [
                'reason' => 'Disetujui owner yang berbeda',
                'approver_user_id' => $this->ownerId,
            ]);
        $validApprover->assertStatus(200);
    }

    public function test_double_reversal_is_rejected_and_staff_is_forbidden_and_reason_is_required(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productSmallId,
            qty: '1',
            cashReceived: '15000.00',
            keySuffix: 'guards',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        // Alasan < 5 karakter ditolak 422.
        $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', ['reason' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        // Staff dilarang void/reversal -> 403.
        $this->actingAs($this->userModel($this->staffId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', ['reason' => 'Staff mencoba void'])
            ->assertStatus(403);

        // Reversal pertama sukses -> 200.
        $first = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Pembatalan sah pertama',
            ], ['Idempotency-Key' => 'void-first-'.$this->runTag]);
        $first->assertStatus(200);
        $reversalId = (string) $first->json('data.reversal_transaction_id');

        // Reversal kedua dengan key berbeda ditolak -> 422.
        $second = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Percobaan reversal kedua',
            ], ['Idempotency-Key' => 'void-second-'.$this->runTag]);
        $second->assertStatus(422);

        // Dokumen reversal tidak boleh di-reversal ulang -> 422.
        $reverseTheReversal = $this->actingAs($this->userModel($this->ownerId), 'sanctum')
            ->postJson('/api/v1/sales/'.$reversalId.'/void', [
                'reason' => 'Mencoba reversal dokumen reversal',
                'approver_user_id' => $this->secondOwnerId,
            ]);
        $reverseTheReversal->assertStatus(422);
    }

    public function test_cross_tenant_void_returns_404(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productSmallId,
            qty: '1',
            cashReceived: '15000.00',
            keySuffix: 'cross',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        $migrator = DB::connection('pgsql_migrator');
        $otherTenantId = (string) Str::uuid7();
        $intruderId = (string) Str::uuid7();

        $migrator->table('tenants')->insert([
            'id' => $otherTenantId,
            'name' => 'Tenant Lain Void',
            'timezone' => 'Asia/Jakarta',
        ]);
        $migrator->table('users')->insert([
            'id' => $intruderId,
            'tenant_id' => $otherTenantId,
            'name' => 'Penyusup Void',
            'email' => 'intruder-void-'.$this->runTag.'@konter.local',
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
        ]);

        try {
            $intruder = new User;
            $intruder->forceFill([
                'id' => $intruderId,
                'tenant_id' => $otherTenantId,
                'name' => 'Penyusup Void',
                'email' => 'intruder-void@konter.local',
                'status' => 'active',
            ]);

            $this->actingAs($intruder, 'sanctum')
                ->postJson('/api/v1/sales/'.$saleId.'/void', [
                    'reason' => 'Mencoba void transaksi tenant lain',
                ])
                ->assertStatus(404);
        } finally {
            $migrator->statement('DELETE FROM users WHERE id = ?', [$intruderId]);
            $migrator->statement('DELETE FROM tenants WHERE id = ?', [$otherTenantId]);
        }
    }

    public function test_closed_shift_reversal_requires_owner_approval(): void
    {
        $sale = $this->createSale(
            actorId: $this->cashierId,
            productId: $this->productSmallId,
            qty: '1',
            cashReceived: '15000.00',
            keySuffix: 'closed-shift',
        );
        $sale->assertStatus(201);
        $saleId = (string) $sale->json('data.id');

        // Tutup shift transaksi asli (200.000 float + 15.000 penjualan = 215.000).
        $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/shifts/'.$this->shiftId.'/close', ['cash_counted' => '215000.00'])
            ->assertStatus(200);

        // Manager tidak cukup karena shift sudah ditutup -> 422 (D-019: wajib owner).
        $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Reversal setelah shift ditutup',
                'approver_user_id' => $this->managerId,
            ])
            ->assertStatus(422);

        // Owner -> 200.
        $ok = $this->actingAs($this->userModel($this->cashierId), 'sanctum')
            ->postJson('/api/v1/sales/'.$saleId.'/void', [
                'reason' => 'Reversal setelah shift ditutup',
                'approver_user_id' => $this->ownerId,
            ]);
        $ok->assertStatus(200);
        $this->assertSame('owner', $ok->json('data.required_approval_role'));
    }

    // ------------------------------------------------------------- helpers

    private function createSale(
        string $actorId,
        string $productId,
        string $qty,
        string $cashReceived,
        string $keySuffix,
    ): TestResponse {
        return $this->actingAs($this->userModel($actorId), 'sanctum')->postJson('/api/v1/sales', [
            'items' => [['product_id' => $productId, 'qty' => $qty]],
            'payment' => ['method' => 'cash', 'cash_received' => $cashReceived],
        ], ['Idempotency-Key' => 'vr-sale-'.$keySuffix.'-'.$this->runTag]);
    }

    private function userModel(string $userId): User
    {
        $user = new User;
        $user->forceFill([
            'id' => $userId,
            'tenant_id' => $this->tenantId,
            'name' => 'Pengguna Uji Void',
            'email' => 'uji-void@konter.local',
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
            'business_date' => $this->currentBusinessDate(),
            'occurred_at' => now(),
            'created_by' => $this->cashierId,
        ]);

        return $productId;
    }

    private function currentBusinessDate(): string
    {
        $cutoff = (string) DB::connection('pgsql_migrator')
            ->table('tenants')
            ->where('id', $this->tenantId)
            ->value('business_cutoff_time');

        $clock = new \DateTimeImmutable;

        if ($cutoff === '') {
            return $clock->format('Y-m-d');
        }

        $cutoffAt = new \DateTimeImmutable($clock->format('Y-m-d').' '.substr($cutoff, 0, 8));

        return $clock > $cutoffAt
            ? $clock->modify('+1 day')->format('Y-m-d')
            : $clock->format('Y-m-d');
    }
}
