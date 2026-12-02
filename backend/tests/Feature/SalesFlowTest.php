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
 * G3-2 · Penjualan atomik + idempotency + jurnal (spec.md §6, D-005..D-011).
 *
 * Test ini menulis ke DB nyata (Postgres 18) dan memverifikasi baris yang
 * benar-benar tersimpan, bukan mock. Data uji dibersihkan di tearDown dengan
 * tetap menghormati tabel append-only (baris uji memakai penanda unik).
 */
final class SalesFlowTest extends TestCase
{
    private string $tenantId;

    private string $branchId;

    private string $cashAccountId;

    private string $cashierId;

    private string $shiftId;

    private string $productId;

    private string $secondProductId;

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

        // Laci sendiri per run: aturan DB "satu laci satu shift terbuka" membuat
        // pemakaian laci bersama antar test menjadi sumber kegagalan palsu.
        $this->cashAccountId = (string) Str::uuid7();
        $accountId = (string) $migrator->table('accounts')
            ->where('tenant_id', $this->tenantId)->where('code', '1101')->value('id');

        $migrator->table('cash_accounts')->insert([
            'id' => $this->cashAccountId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'account_id' => $accountId,
            'name' => 'Kas Laci Sales '.$this->runTag,
            'kind' => 'till',
            'is_active' => true,
        ]);

        $this->cashierId = (string) Str::uuid7();
        $migrator->table('users')->insert([
            'id' => $this->cashierId,
            'tenant_id' => $this->tenantId,
            'name' => 'Kasir Uji Sales',
            'email' => 'sales-'.$this->runTag.'@konter.local',
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
            'default_branch_id' => $this->branchId,
        ]);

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

        $this->productId = $this->makeProduct('UJI-A', '15000.00', '9000.0000', '10.000');
        $this->secondProductId = $this->makeProduct('UJI-B', '7500.00', '4000.0000', '5.000');
    }

    protected function tearDown(): void
    {
        $migrator = DB::connection('pgsql_migrator');

        // Catatan penting: `journal_lines`, `stock_movements`, `transactions`, dan `products`
        // saling mengikat lewat FK RESTRICT + trigger append-only. Baris uji TIDAK dihapus
        // (memang seperti itu desainnya: catatan finansial tidak boleh hilang), jadi setiap
        // run memakai id/kunci unik (runTag) yang tidak bertabrakan dengan run berikutnya.
        // Akibatnya DB pengembangan menumpuk data uji — CI harus memakai DB sekali pakai.
        $migrator->statement('DELETE FROM product_stock WHERE product_id IN (?, ?)', [$this->productId, $this->secondProductId]);

        parent::tearDown();
    }

    public function test_sale_writes_transaction_items_payment_stock_journal_and_audit(): void
    {
        $response = $this->postSale(authKey: 'key-happy-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '2'],
            ['product_id' => $this->secondProductId, 'qty' => '1'],
        ], cashReceived: '50000.00');

        $response->assertStatus(201);
        $saleId = (string) $response->json('data.id');

        $this->assertNotEmpty($saleId);
        $this->assertSame('paid', $response->json('data.payment_status'));
        $this->assertSame('37500.00', $response->json('data.total'));
        // 37.500 dibulatkan ke ratusan terdekat => 37.500, kembalian 12.500
        $this->assertSame('0.00', $response->json('data.rounding_adjustment'));
        $this->assertSame('12500.00', $response->json('data.change'));

        $migrator = DB::connection('pgsql_migrator');

        $this->assertSame(1, $migrator->table('transactions')->where('id', $saleId)->count());
        $this->assertSame(2, $migrator->table('transaction_items')->where('transaction_id', $saleId)->count());
        $this->assertSame(1, $migrator->table('payments')->where('transaction_id', $saleId)->count());

        // Stok berkurang sesuai qty.
        $stockA = (string) $migrator->table('product_stock')->where('product_id', $this->productId)->value('qty_on_hand');
        $stockB = (string) $migrator->table('product_stock')->where('product_id', $this->secondProductId)->value('qty_on_hand');
        $this->assertSame('8.000', $stockA);
        $this->assertSame('4.000', $stockB);

        // Stock movement append-only tercatat dengan snapshot biaya.
        $movements = $migrator->table('stock_movements')
            ->where('ref_id', $saleId)->where('reason', 'sale')->get();
        $this->assertCount(2, $movements);
        $this->assertSame('-2.000', (string) $movements->firstWhere('product_id', $this->productId)->qty_change);

        // Jurnal balance (debit = kredit) dan HPP ikut tercatat.
        $entryId = (string) $migrator->table('journal_entries')->where('source_id', $saleId)->value('id');
        $this->assertNotEmpty($entryId);

        $totals = (array) $migrator->selectOne(
            'SELECT COALESCE(SUM(debit),0) AS d, COALESCE(SUM(credit),0) AS c FROM journal_lines WHERE entry_id = ?',
            [$entryId],
        );
        $this->assertSame((string) $totals['d'], (string) $totals['c']);
        $this->assertSame('59500.00', (string) $totals['d']); // 37.500 kas + 22.000 HPP

        // Akun HPP 5000 dan persediaan 1300 terpakai.
        $accounts = $migrator->table('journal_lines as l')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.entry_id', $entryId)
            ->pluck('l.debit', 'a.code');
        $this->assertSame('22000.00', (string) $accounts['5000']);

        // Audit satu baris untuk aksi ini.
        $auditCount = $migrator->table('audit_logs')
            ->where('resource_id', $saleId)->where('action', 'sale.create')->count();
        $this->assertSame(1, $auditCount);
    }

    public function test_qris_payment_lands_in_ewallet_account_not_till(): void
    {
        // Regresi: sebelumnya SEMUA metode pembayaran didebitkan ke Kas Laci (1101),
        // sehingga saldo laci di buku lebih besar daripada uang fisik di laci dan
        // rekonsiliasi shift jadi tidak bisa dipercaya.
        $migrator = DB::connection('pgsql_migrator');
        $ewalletAccountId = (string) $migrator->table('accounts')
            ->where('tenant_id', $this->tenantId)->where('code', '1111')->value('id');

        $ewalletCashAccountId = (string) Str::uuid7();
        $migrator->table('cash_accounts')->insert([
            'id' => $ewalletCashAccountId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'account_id' => $ewalletAccountId,
            'name' => 'QRIS Uji '.$this->runTag,
            'kind' => 'ewallet',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->cashier(), 'sanctum')->postJson('/api/v1/sales', [
            'items' => [['product_id' => $this->productId, 'qty' => '1']],
            'payment' => ['method' => 'qris', 'reference' => 'QRIS-UJI-1'],
        ], ['Idempotency-Key' => 'key-qris-'.$this->runTag]);

        $response->assertStatus(201);
        $saleId = (string) $response->json('data.id');

        // Register kas pembayaran harus menunjuk akun QRIS, bukan laci.
        $paymentCashAccount = $migrator->table('payments as p')
            ->join('cash_accounts as ca', 'ca.id', '=', 'p.cash_account_id')
            ->join('accounts as a', 'a.id', '=', 'ca.account_id')
            ->where('p.transaction_id', $saleId)
            ->first(['ca.kind', 'a.code']);

        $this->assertNotNull($paymentCashAccount);
        $this->assertSame('ewallet', (string) $paymentCashAccount->kind);
        $this->assertSame('1111', (string) $paymentCashAccount->code);

        $entryId = (string) $migrator->table('journal_entries')->where('source_id', $saleId)->value('id');
        $this->assertNotEmpty($entryId);

        $debits = $migrator->table('journal_lines as l')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.entry_id', $entryId)
            ->pluck('l.debit', 'a.code');

        $this->assertSame('15000.00', (string) ($debits['1111'] ?? '0.00'), 'Penerimaan QRIS harus masuk E-Wallet (1111).');
        $this->assertSame('0.00', (string) ($debits['1101'] ?? '0.00'), 'Kas Laci (1101) tidak boleh terisi oleh pembayaran QRIS.');
    }

    public function test_sale_rejects_when_stock_is_insufficient_and_writes_nothing(): void
    {
        $before = $this->counts();

        $response = $this->postSale(authKey: 'key-stock-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '999'],
        ], cashReceived: '999999.00');

        $response->assertStatus(422);
        $this->assertStringContainsStringIgnoringCase('stok', (string) $response->json('message'));

        $this->assertSame($before, $this->counts(), 'Tidak boleh ada baris tersisa saat stok tidak cukup.');
    }

    public function test_sale_is_idempotent_for_same_key(): void
    {
        $before = $this->counts();

        $first = $this->postSale(authKey: 'key-idem-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '1'],
        ], cashReceived: '20000.00');

        $first->assertStatus(201);
        $saleId = (string) $first->json('data.id');

        $second = $this->postSale(authKey: 'key-idem-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '1'],
        ], cashReceived: '20000.00');

        $second->assertStatus(201);
        $this->assertSame($saleId, (string) $second->json('data.id'), 'Kunci idempotency sama harus mengembalikan transaksi yang sama.');
        $this->assertTrue((bool) $second->json('data.idempotent_replay'));

        $after = $this->counts();
        // count di-scope ke shift test ini supaya tidak terpengaruh baris uji dari test lain.
        $this->assertSame(1, $after['shift_transactions'], 'Hanya boleh ada satu transaksi baru untuk shift ini.');

        // Stok hanya berkurang sekali.
        $stock = (string) DB::connection('pgsql_migrator')->table('product_stock')
            ->where('product_id', $this->productId)->value('qty_on_hand');
        $this->assertSame('9.000', $stock);
    }

    public function test_client_supplied_price_is_ignored(): void
    {
        $response = $this->actingAs($this->cashier(), 'sanctum')->postJson('/api/v1/sales', [
            'items' => [
                ['product_id' => $this->productId, 'qty' => '1', 'unit_price' => '1.00'],
            ],
            'payment' => ['method' => 'cash', 'cash_received' => '20000.00'],
        ], ['Idempotency-Key' => 'key-pricebody-'.$this->runTag]);

        // unit_price tidak termasuk whitelist -> ditolak validasi (422), bukan diterima diam-diam.
        $response->assertStatus(422);

        $response2 = $this->postSale(authKey: 'key-price-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '1'],
        ], cashReceived: '20000.00');

        $response2->assertStatus(201);
        $saleId = (string) $response2->json('data.id');

        $storedUnitPrice = (string) DB::connection('pgsql_migrator')->table('transaction_items')
            ->where('transaction_id', $saleId)->value('unit_price');

        $this->assertSame('15000.00', $storedUnitPrice, 'Harga harus dari katalog server, bukan klien.');
    }

    public function test_partial_payment_requires_customer_and_creates_receivable(): void
    {
        $noCustomer = $this->postSale(authKey: 'key-partial-a-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '1'],
        ], cashReceived: '5000.00');

        $noCustomer->assertStatus(422);

        $customerId = (string) Str::uuid7();
        DB::connection('pgsql_migrator')->table('customers')->insert([
            'id' => $customerId,
            'tenant_id' => $this->tenantId,
            'name' => 'Pelanggan Uji Sales',
        ]);

        $response = $this->postSale(authKey: 'key-partial-b-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '1'],
        ], cashReceived: '5000.00', customerId: $customerId);

        $response->assertStatus(201);
        $this->assertSame('partial', $response->json('data.payment_status'));
        $this->assertSame('10000.00', $response->json('data.outstanding'));

        $receivable = DB::connection('pgsql_migrator')->table('receivables')
            ->where('transaction_id', (string) $response->json('data.id'))->first();

        $this->assertNotNull($receivable);
        $this->assertSame('15000.00', (string) $receivable->amount);
        $this->assertSame('5000.00', (string) $receivable->paid_amount);

        // Customer & receivable TIDAK dihapus: sudah direferensikan transactions
        // (FK RESTRICT) dan catatan finansial bersifat append-only.
    }

    public function test_sale_is_rejected_without_open_shift(): void
    {
        DB::connection('pgsql_migrator')->table('cash_shifts')->where('id', $this->shiftId)->update(['status' => 'closed']);

        $response = $this->postSale(authKey: 'key-noshift-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '1'],
        ], cashReceived: '20000.00');

        $response->assertStatus(422);
        $this->assertStringContainsStringIgnoringCase('shift', (string) $response->json('message'));

        DB::connection('pgsql_migrator')->table('cash_shifts')->where('id', $this->shiftId)->update(['status' => 'open']);
    }

    public function test_cross_tenant_sale_lookup_returns_404(): void
    {
        $other = $this->postSale(authKey: 'key-cross-'.$this->runTag, items: [
            ['product_id' => $this->productId, 'qty' => '1'],
        ], cashReceived: '20000.00');

        $other->assertStatus(201);
        $saleId = (string) $other->json('data.id');

        $otherTenantId = (string) Str::uuid7();
        DB::connection('pgsql_migrator')->table('tenants')->insert([
            'id' => $otherTenantId, 'name' => 'Tenant Lain', 'timezone' => 'Asia/Jakarta',
        ]);

        $intruderId = (string) Str::uuid7();
        DB::connection('pgsql_migrator')->table('users')->insert([
            'id' => $intruderId,
            'tenant_id' => $otherTenantId,
            'name' => 'Penyusup',
            'email' => 'intruder-'.substr(str_replace('-', '', $intruderId), 0, 10).'@konter.local',
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
        ]);

        $intruder = new User;
        $intruder->forceFill([
            'id' => $intruderId,
            'tenant_id' => $otherTenantId,
            'name' => 'Penyusup',
            'email' => 'intruder@konter.local',
            'status' => 'active',
        ]);

        $this->actingAs($intruder, 'sanctum')
            ->getJson('/api/v1/sales/'.$saleId)
            ->assertStatus(404);

        DB::connection('pgsql_migrator')->statement('DELETE FROM users WHERE id = ?', [$intruderId]);
        DB::connection('pgsql_migrator')->statement('DELETE FROM tenants WHERE id = ?', [$otherTenantId]);
    }

    private function cashier(): User
    {
        $cashier = new User;
        $cashier->forceFill([
            'id' => $this->cashierId,
            'tenant_id' => $this->tenantId,
            'name' => 'Kasir Uji Sales',
            'email' => 'kasir-uji@konter.local',
            'status' => 'active',
        ]);

        return $cashier;
    }

    /**
     * @param  list<array{product_id: string, qty: string, line_discount?: string}>  $items
     */
    private function postSale(string $authKey, array $items, string $cashReceived, ?string $customerId = null): TestResponse
    {
        $payload = [
            'items' => $items,
            'payment' => ['method' => 'cash', 'cash_received' => $cashReceived],
        ];

        if ($customerId !== null) {
            $payload['customer_id'] = $customerId;
        }

        return $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/sales', $payload, ['Idempotency-Key' => $authKey]);
    }

    /**
     * @return array{transactions: int, items: int, movements: int, shift_transactions: int}
     */
    private function counts(): array
    {
        $migrator = DB::connection('pgsql_migrator');

        return [
            'transactions' => $migrator->table('transactions')->count(),
            'items' => $migrator->table('transaction_items')->count(),
            'movements' => $migrator->table('stock_movements')->count(),
            'shift_transactions' => $migrator->table('transactions')->where('shift_id', $this->shiftId)->count(),
        ];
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

        // Saldo awal wajib punya movement-nya sendiri (INV-4: cache stok harus
        // selalu bisa dijelaskan oleh stock_movements). Tanpa ini, detektor drift
        // akan melaporkan selisih palsu.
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
