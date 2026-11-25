<?php

namespace Tests\Feature;

use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Harness invariant keuangan & stok (docs/07_REVIEW/02-architecture-critique.md §10).
 *
 * Semua query memakai koneksi `pgsql_migrator` agar RLS tidak menyaring baris uji,
 * KECUALI test yang memang sedang menguji RLS (memakai `pgsql_app`).
 */
final class FinancialInvariantsTest extends TestCase
{
    private string $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection('pgsql_migrator');
        $connection->beginTransaction();

        $this->tenantId = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $connection->statement("SELECT set_config('app.tenant_id', ?, true)", [$this->tenantId]);
    }

    protected function tearDown(): void
    {
        $connection = DB::connection('pgsql_migrator');

        while ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }

        parent::tearDown();
    }

    // ---------------------------------------------------------------- INV-1

    public function test_inv_1_unbalanced_journal_is_rejected_by_deferred_constraint_trigger(): void
    {
        $connection = DB::connection('pgsql_migrator');
        $account = $this->makeAccount('INV1D');
        $counter = $this->makeAccount('INV1K');
        $entryId = $this->makeJournalEntry(910001);

        $connection->table('journal_lines')->insert([
            $this->lineRow($entryId, 1, $account, '1000.00', '0'),
            $this->lineRow($entryId, 2, $counter, '0', '900.00'),
        ]);

        // Trigger bersifat DEFERRABLE INITIALLY DEFERRED: pelanggaran muncul saat COMMIT.
        $this->expectExceptionMessageMatches('/unbalanced/i');
        $connection->commit();
    }

    public function test_inv_1_balanced_journal_commits_and_persists(): void
    {
        $connection = DB::connection('pgsql_migrator');
        $debit = $this->makeAccount($this->uniqueCode('INV1BD'));
        $credit = $this->makeAccount($this->uniqueCode('INV1BK'));
        $entryId = $this->makeJournalEntry($this->uniqueEntryNo(910002));

        $connection->table('journal_lines')->insert([
            $this->lineRow($entryId, 1, $debit, '2500.00', '0'),
            $this->lineRow($entryId, 2, $credit, '0', '2500.00'),
        ]);

        // Deferred constraint trigger dievaluasi saat COMMIT: jurnal balance harus lolos.
        $connection->commit();

        $sum = (array) $connection->selectOne(
            'SELECT COALESCE(SUM(debit),0) AS d, COALESCE(SUM(credit),0) AS c FROM journal_lines WHERE entry_id = ?',
            [$entryId],
        );

        $this->assertSame('2500.00', (string) $sum['d']);
        $this->assertSame('2500.00', (string) $sum['c']);

        // Tidak ada cleanup: journal_lines append-only (trigger menolak DELETE).
        // Kode akun & entry_no dibuat unik per percobaan agar test dapat dijalankan berulang.
    }

    private function uniqueCode(string $prefix): string
    {
        return $prefix.'-'.substr(str_replace('-', '', (string) Str::uuid7()), 0, 10);
    }

    private function uniqueEntryNo(int $base): int
    {
        return $base + random_int(0, 80000);
    }

    // ---------------------------------------------------------------- INV-3

    public function test_inv_3_cash_balance_cache_matches_derived_journal_sum(): void
    {
        $connection = DB::connection('pgsql_migrator');
        $cash = $this->makeAccount('INV3CASH');
        $revenue = $this->makeAccount('INV3REV');
        $entryId = $this->makeJournalEntry(910003);

        $connection->table('journal_lines')->insert([
            $this->lineRow($entryId, 1, $cash, '150000.00', '0'),
            $this->lineRow($entryId, 2, $revenue, '0', '150000.00'),
        ]);

        // Cache wajib konsisten dengan sumber kebenaran (jurnal).
        $connection->statement(
            'INSERT INTO account_balances (tenant_id, account_id, balance, updated_at)
             VALUES (?, ?, ?, now())
             ON CONFLICT (tenant_id, account_id) DO UPDATE SET balance = EXCLUDED.balance, updated_at = now()',
            [$this->tenantId, $cash, '150000.00'],
        );

        $drift = $connection->select(
            'SELECT b.account_id, b.balance, COALESCE(SUM(l.debit - l.credit), 0) AS derived
               FROM account_balances b
               LEFT JOIN journal_lines l ON l.tenant_id = b.tenant_id AND l.account_id = b.account_id
              WHERE b.tenant_id = ?
              GROUP BY b.account_id, b.balance
             HAVING b.balance <> COALESCE(SUM(l.debit - l.credit), 0)',
            [$this->tenantId],
        );

        $this->assertSame([], $drift, 'Cache saldo akun tidak boleh menyimpang dari jurnal.');
    }

    public function test_inv_3_drift_detector_actually_detects_drift(): void
    {
        $connection = DB::connection('pgsql_migrator');
        $cash = $this->makeAccount('INV3D');
        $revenue = $this->makeAccount('INV3R');
        $entryId = $this->makeJournalEntry(910004);

        $connection->table('journal_lines')->insert([
            $this->lineRow($entryId, 1, $cash, '100000.00', '0'),
            $this->lineRow($entryId, 2, $revenue, '0', '100000.00'),
        ]);

        // Sengaja menulis cache yang salah.
        $connection->statement(
            'INSERT INTO account_balances (tenant_id, account_id, balance, updated_at)
             VALUES (?, ?, ?, now())
             ON CONFLICT (tenant_id, account_id) DO UPDATE SET balance = EXCLUDED.balance',
            [$this->tenantId, $cash, '999999.00'],
        );

        $drift = $connection->select(
            'SELECT b.account_id FROM account_balances b
               LEFT JOIN journal_lines l ON l.tenant_id = b.tenant_id AND l.account_id = b.account_id
              WHERE b.tenant_id = ?
              GROUP BY b.account_id, b.balance
             HAVING b.balance <> COALESCE(SUM(l.debit - l.credit), 0)',
            [$this->tenantId],
        );

        $this->assertNotEmpty($drift, 'Detektor drift harus menangkap cache yang salah.');
    }

    // ---------------------------------------------------------------- INV-4

    public function test_inv_4_stock_cache_matches_stock_movement_sum(): void
    {
        $connection = DB::connection('pgsql_migrator');
        [$branchId, $productId] = $this->makeBranchAndProduct('INV4');

        $connection->table('product_stock')->insert([
            'tenant_id' => $this->tenantId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'qty_on_hand' => '7.000',
            'avg_cost' => '1000.0000',
        ]);

        $connection->table('stock_movements')->insert([
            $this->movementRow($branchId, $productId, '10.000', 'purchase'),
            $this->movementRow($branchId, $productId, '-3.000', 'sale'),
        ]);

        $drift = $connection->select(
            'SELECT s.product_id, s.qty_on_hand, COALESCE(SUM(m.qty_change), 0) AS derived
               FROM product_stock s
               LEFT JOIN stock_movements m
                 ON m.tenant_id = s.tenant_id AND m.branch_id = s.branch_id AND m.product_id = s.product_id
              WHERE s.tenant_id = ?
              GROUP BY s.product_id, s.branch_id, s.qty_on_hand
             HAVING s.qty_on_hand <> COALESCE(SUM(m.qty_change), 0)',
            [$this->tenantId],
        );

        $this->assertSame([], $drift, 'Cache stok tidak boleh menyimpang dari stock_movements.');
    }

    // ---------------------------------------------------------------- INV-7

    public function test_inv_7_negative_stock_is_rejected_by_check_constraint(): void
    {
        $connection = DB::connection('pgsql_migrator');
        [$branchId, $productId] = $this->makeBranchAndProduct('INV7');

        $this->expectExceptionMessageMatches('/qty_on_hand|check constraint/i');

        $connection->table('product_stock')->insert([
            'tenant_id' => $this->tenantId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'qty_on_hand' => '-1.000',
            'avg_cost' => '0',
        ]);
    }

    // ---------------------------------------------------------------- INV-8

    public function test_inv_8_closed_period_rejects_new_journal_entry(): void
    {
        $connection = DB::connection('pgsql_migrator');

        $connection->table('period_closes')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantId,
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'closed_by' => $this->makeUser(),
            'closed_at' => now(),
        ]);

        $this->expectExceptionMessageMatches('/period is closed/i');

        $this->makeJournalEntry(910008, '2026-01-15');
    }

    // ---------------------------------------------------------------- INV-9

    public function test_inv_9_audit_log_cannot_be_updated(): void
    {
        $connection = DB::connection('pgsql_migrator');
        $auditId = $this->makeAuditLog();

        $this->expectExceptionMessageMatches('/append-only/i');

        $connection->statement("UPDATE audit_logs SET action = 'tampered' WHERE id = ?", [$auditId]);
    }

    public function test_inv_9_audit_log_cannot_be_deleted(): void
    {
        $connection = DB::connection('pgsql_migrator');
        $auditId = $this->makeAuditLog();

        $this->expectExceptionMessageMatches('/append-only/i');

        $connection->statement('DELETE FROM audit_logs WHERE id = ?', [$auditId]);
    }

    public function test_inv_6_receivable_cannot_be_overpaid(): void
    {
        $connection = DB::connection('pgsql_migrator');

        $this->expectExceptionMessageMatches('/chk_ar_not_overpaid|check constraint/i');

        $connection->table('receivables')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantId,
            'customer_id' => (string) Str::uuid7(),
            'transaction_id' => null,
            'amount' => '100000.00',
            'paid_amount' => '150000.00',
            'due_date' => '2026-12-31',
            'status' => 'partial',
        ]);
    }

    // ------------------------------------------------------------- helpers

    private function makeAccount(string $code): string
    {
        $id = (string) Str::uuid7();

        DB::connection('pgsql_migrator')->table('accounts')->insert([
            'id' => $id,
            'tenant_id' => $this->tenantId,
            'code' => $code,
            'name' => 'Akun Uji '.$code,
            'type' => 'asset',
            'is_cash' => false,
            'is_active' => true,
        ]);

        return $id;
    }

    private function makeUser(): string
    {
        $id = (string) Str::uuid7();

        DB::connection('pgsql_migrator')->table('users')->insert([
            'id' => $id,
            'tenant_id' => $this->tenantId,
            'name' => 'Pengguna Uji Invariant',
            'email' => 'inv-'.$id.'@konter.local',
            'password_hash' => 'x',
            'status' => 'active',
        ]);

        return $id;
    }

    private function makeJournalEntry(int $entryNo, string $entryDate = '2026-11-25'): string
    {
        $id = (string) Str::uuid7();

        DB::connection('pgsql_migrator')->table('journal_entries')->insert([
            'id' => $id,
            'tenant_id' => $this->tenantId,
            'branch_id' => null,
            'entry_no' => $entryNo,
            'entry_date' => $entryDate,
            'source_type' => 'manual',
            'source_id' => null,
            'description' => 'Uji invariant',
            'posted_at' => now(),
            'posted_by' => $this->makeUser(),
        ]);

        return $id;
    }

    private function lineRow(string $entryId, int $lineNo, string $accountId, string $debit, string $credit): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantId,
            'entry_id' => $entryId,
            'line_no' => $lineNo,
            'account_id' => $accountId,
            'debit' => $debit,
            'credit' => $credit,
            'memo' => 'uji',
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function makeBranchAndProduct(string $tag): array
    {
        $connection = DB::connection('pgsql_migrator');

        $branchId = (string) Str::uuid7();
        $connection->table('branches')->insert([
            'id' => $branchId,
            'tenant_id' => $this->tenantId,
            'code' => 'BR-'.$tag,
            'name' => 'Cabang '.$tag,
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $productId = (string) Str::uuid7();
        $connection->table('products')->insert([
            'id' => $productId,
            'tenant_id' => $this->tenantId,
            'sku' => 'SKU-'.$tag,
            'name' => 'Produk '.$tag,
            'kind' => 'goods',
            'track_serial' => false,
            'sell_price' => '7500.00',
            'cost_price' => '1000.0000',
            'is_active' => true,
        ]);

        return [$branchId, $productId];
    }

    private function movementRow(string $branchId, string $productId, string $qtyChange, string $reason): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'lot_id' => null,
            'qty_change' => $qtyChange,
            'unit_cost' => '1000.0000',
            'reason' => $reason,
            'ref_type' => null,
            'ref_id' => null,
            'business_date' => '2026-11-25',
            'occurred_at' => now(),
            'created_by' => $this->makeUser(),
        ];
    }

    private function makeAuditLog(): int
    {
        $connection = DB::connection('pgsql_migrator');
        $seq = (int) $connection->selectOne(
            'SELECT COALESCE(MAX(seq), 0) + 1 AS next FROM audit_logs WHERE tenant_id = ?',
            [$this->tenantId],
        )->next;

        $connection->table('audit_logs')->insert([
            'tenant_id' => $this->tenantId,
            'branch_id' => null,
            'seq' => $seq,
            'actor_user_id' => null,
            'actor_role' => 'system',
            'actor_label' => 'uji invariant',
            'action' => 'invariant.test',
            'resource_type' => 'test',
            'resource_id' => 'x',
            'before' => null,
            'after' => null,
            'reason' => null,
            'ip' => null,
            'user_agent' => null,
            'device_id' => null,
            'request_id' => 'inv-'.$seq,
            'result' => 'ok',
            'created_at' => now(),
            'prev_hash' => null,
            'hash' => str_repeat('a', 64),
        ]);

        return (int) $connection->selectOne(
            'SELECT id FROM audit_logs WHERE tenant_id = ? AND seq = ?',
            [$this->tenantId, $seq],
        )->id;
    }
}
