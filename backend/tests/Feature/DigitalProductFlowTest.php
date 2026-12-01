<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Services\DocumentNumberService;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * G3-6 · Produk digital & transaksi pulsa/paket data (spec.md §6.7).
 *
 * Test menulis ke DB nyata (Postgres 18) dan memverifikasi alur pending -> settled/failed,
 * idempotency, masking cost_price_snapshot, jurnal double-entry, piutang partial,
 * manual settle, audit log, dan isolasi lintas-tenant.
 */
final class DigitalProductFlowTest extends TestCase
{
    private string $tenantId;

    private string $branchId;

    private string $cashAccountId;

    private string $cashierId;

    private string $ownerId;

    private string $shiftId;

    private string $providerId;

    private string $digitalProductId;

    private string $customerId;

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
            ->where('branch_id', $this->branchId)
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
                'name' => 'Kas Laci Uji Digital',
                'kind' => 'till',
                'is_active' => true,
            ]);
        }

        $this->cashierId = $this->makeUser('Kasir Uji Digital', 'kasir-dig-'.$this->runTag.'@konter.local', ['kasir']);
        $this->ownerId = $this->makeUser('Owner Uji Digital', 'owner-dig-'.$this->runTag.'@konter.local', ['owner']);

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

        $this->providerId = (string) Str::uuid7();
        $migrator->table('providers')->insert([
            'id' => $this->providerId,
            'tenant_id' => $this->tenantId,
            'code' => 'TSEL-'.$this->runTag,
            'name' => 'Telkomsel Uji '.$this->runTag,
            'is_active' => true,
        ]);

        $this->digitalProductId = (string) Str::uuid7();
        $migrator->table('digital_products')->insert([
            'id' => $this->digitalProductId,
            'tenant_id' => $this->tenantId,
            'provider_id' => $this->providerId,
            'product_id' => null,
            'denomination' => '10000.00',
            'label' => 'Pulsa 10K '.$this->runTag,
            'provider_cost' => '10250.0000',
            'sell_price' => '12000.00',
            'is_active' => true,
        ]);

        $this->customerId = (string) Str::uuid7();
        $migrator->table('customers')->insert([
            'id' => $this->customerId,
            'tenant_id' => $this->tenantId,
            'name' => 'Pelanggan Digital '.$this->runTag,
        ]);
    }

    public function test_list_products_masks_provider_cost_for_cashier_and_exposes_for_owner(): void
    {
        $cashierRes = $this->actingAs($this->cashier(), 'sanctum')
            ->getJson('/api/v1/digital/products?provider_id='.$this->providerId);

        $cashierRes->assertStatus(200);
        $this->assertSame(1, (int) $cashierRes->json('meta.count'));

        /** @var list<array<string, mixed>> $cashierRows */
        $cashierRows = $cashierRes->json('data') ?? [];
        $this->assertCount(1, $cashierRows);
        $this->assertSame($this->digitalProductId, $cashierRows[0]['id']);
        $this->assertSame('12000.00', $cashierRows[0]['sell_price']);
        $this->assertArrayNotHasKey('provider_cost', $cashierRows[0]);

        $ownerRes = $this->actingAs($this->owner(), 'sanctum')
            ->getJson('/api/v1/digital/products?provider_id='.$this->providerId);

        $ownerRes->assertStatus(200);

        /** @var list<array<string, mixed>> $ownerRows */
        $ownerRows = $ownerRes->json('data') ?? [];
        $this->assertCount(1, $ownerRows);
        $this->assertSame('10250.0000', $ownerRows[0]['provider_cost']);
    }

    public function test_purchase_requires_open_shift(): void
    {
        $noShiftUserId = $this->makeUser('Kasir Tanpa Shift', 'noshift-dig-'.$this->runTag.'@konter.local', ['kasir']);
        $noShiftUser = $this->userModel($noShiftUserId, 'Kasir Tanpa Shift', 'noshift-dig-'.$this->runTag.'@konter.local');

        $response = $this->actingAs($noShiftUser, 'sanctum')
            ->postJson('/api/v1/digital/purchase', [
                'digital_product_id' => $this->digitalProductId,
                'destination' => '081234567890',
                'payment_method' => 'cash',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('shift_id');
    }

    public function test_purchase_creates_pending_digital_transaction_without_revenue_journal(): void
    {
        $migrator = DB::connection('pgsql_migrator');

        $response = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/purchase', [
                'digital_product_id' => $this->digitalProductId,
                'destination' => '081234567890',
                'payment_method' => 'cash',
            ], ['Idempotency-Key' => 'dig-purchase-'.$this->runTag]);

        $response->assertStatus(201);
        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertSame('pending', $data['status']);
        $this->assertSame('paid', $data['payment_status']);
        $this->assertSame('12000.00', $data['sell_price_snapshot']);
        $this->assertArrayNotHasKey('cost_price_snapshot', $data);

        $digitalTxId = (string) $data['id'];
        $transactionId = (string) $data['transaction_id'];

        $tx = $migrator->table('transactions')->where('id', $transactionId)->first();
        $this->assertNotNull($tx);
        $this->assertSame('draft', $tx->lifecycle);
        $this->assertSame('digital', $tx->fulfillment);

        $journalCount = $migrator->table('journal_entries')
            ->where('tenant_id', $this->tenantId)
            ->where('source_type', 'digital_transaction')
            ->where('source_id', $digitalTxId)
            ->count();
        $this->assertSame(0, $journalCount);

        $auditExists = $migrator->table('audit_logs')
            ->where('tenant_id', $this->tenantId)
            ->where('resource_type', 'digital_transaction')
            ->where('resource_id', $digitalTxId)
            ->where('action', 'digital.purchase')
            ->exists();
        $this->assertTrue($auditExists);
    }

    public function test_purchase_idempotency_key_replays_without_duplicate_rows(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $key = 'dig-idem-'.$this->runTag;
        $payload = [
            'digital_product_id' => $this->digitalProductId,
            'destination' => '081298765432',
            'payment_method' => 'cash',
        ];

        $first = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/purchase', $payload, ['Idempotency-Key' => $key]);

        $first->assertStatus(201);
        $digitalTxId = (string) $first->json('data.id');
        $transactionId = (string) $first->json('data.transaction_id');

        $second = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/purchase', $payload, ['Idempotency-Key' => $key]);

        $second->assertStatus(201);
        $this->assertSame($digitalTxId, $second->json('data.id'));
        $this->assertTrue((bool) $second->json('data.idempotent_replay'));

        $this->assertSame(1, $migrator->table('digital_transactions')->where('id', $digitalTxId)->count());
        $this->assertSame(1, $migrator->table('transactions')->where('id', $transactionId)->count());
        $this->assertSame(1, $migrator->table('payments')->where('transaction_id', $transactionId)->count());
    }

    public function test_callback_success_completes_transaction_posts_balanced_journal_and_rejects_replay(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $purchased = $this->purchaseDigital('cb-ok');
        $digitalTxId = $purchased['id'];
        $transactionId = $purchased['transaction_id'];

        $callback = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/transactions/'.$digitalTxId.'/callback', [
                'status' => 'success',
                'provider_ref' => 'PROV-OK-'.$this->runTag,
            ]);

        $callback->assertStatus(200);
        $this->assertSame('success', $callback->json('data.status'));
        $this->assertNotEmpty($callback->json('data.settled_at'));

        $journalEntryId = (string) $callback->json('data.journal_entry_id');
        $this->assertNotEmpty($journalEntryId);

        $digitalRow = $migrator->table('digital_transactions')->where('id', $digitalTxId)->first();
        $this->assertNotNull($digitalRow);
        $this->assertSame('success', $digitalRow->status);
        $this->assertNotNull($digitalRow->settled_at);

        $this->assertSame(
            'completed',
            (string) $migrator->table('transactions')->where('id', $transactionId)->value('lifecycle'),
        );

        $this->assertJournalBalancedWithLines($journalEntryId, [
            ['code' => '1101', 'debit' => '12000.00', 'credit' => '0.00'],
            ['code' => '4200', 'debit' => '0.00', 'credit' => '12000.00'],
            ['code' => '5100', 'debit' => '10250.00', 'credit' => '0.00'],
            ['code' => '2100', 'debit' => '0.00', 'credit' => '10250.00'],
        ], '22250.00');

        $repeat = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/transactions/'.$digitalTxId.'/callback', [
                'status' => 'success',
                'provider_ref' => 'PROV-DUP-'.$this->runTag,
            ]);

        $repeat->assertStatus(422);
    }

    public function test_callback_failed_voids_transaction_without_journal(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $purchased = $this->purchaseDigital('cb-fail');
        $digitalTxId = $purchased['id'];
        $transactionId = $purchased['transaction_id'];

        $callback = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/transactions/'.$digitalTxId.'/callback', [
                'status' => 'failed',
                'failure_reason' => 'Nomor tujuan tidak aktif',
            ]);

        $callback->assertStatus(200);
        $this->assertSame('failed', $callback->json('data.status'));
        $this->assertSame('Nomor tujuan tidak aktif', $callback->json('data.failure_reason'));
        $this->assertNull($callback->json('data.settled_at'));

        $digitalRow = $migrator->table('digital_transactions')->where('id', $digitalTxId)->first();
        $this->assertNotNull($digitalRow);
        $this->assertSame('failed', $digitalRow->status);
        $this->assertSame('Nomor tujuan tidak aktif', $digitalRow->failure_reason);

        $this->assertSame(
            'voided',
            (string) $migrator->table('transactions')->where('id', $transactionId)->value('lifecycle'),
        );

        $journalCount = $migrator->table('journal_entries')
            ->where('tenant_id', $this->tenantId)
            ->where('source_type', 'digital_transaction')
            ->where('source_id', $digitalTxId)
            ->count();
        $this->assertSame(0, $journalCount);
    }

    public function test_manual_settle_requires_owner_or_manager_and_records_audit_log(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $purchased = $this->purchaseDigital('manual');
        $digitalTxId = $purchased['id'];

        $cashierSettle = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/transactions/'.$digitalTxId.'/settle', [
                'status' => 'success',
                'reason' => 'Kasir mencoba settle manual',
            ]);

        $cashierSettle->assertStatus(403);

        $ownerSettle = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/digital/transactions/'.$digitalTxId.'/settle', [
                'status' => 'success',
                'reason' => 'Konfirmasi manual provider sukses',
                'provider_ref' => 'MANUAL-OK-'.$this->runTag,
            ]);

        $ownerSettle->assertStatus(200);
        $this->assertSame('success', $ownerSettle->json('data.status'));

        $auditExists = $migrator->table('audit_logs')
            ->where('tenant_id', $this->tenantId)
            ->where('resource_type', 'digital_transaction')
            ->where('resource_id', $digitalTxId)
            ->where('action', 'digital.manual_settle')
            ->exists();
        $this->assertTrue($auditExists);
    }

    public function test_partial_payment_creates_receivable_and_callback_success_posts_split_debit(): void
    {
        $migrator = DB::connection('pgsql_migrator');

        $purchase = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/purchase', [
                'digital_product_id' => $this->digitalProductId,
                'destination' => '081355556666',
                'payment_method' => 'cash',
                'amount_paid' => '5000.00',
                'customer_id' => $this->customerId,
            ], ['Idempotency-Key' => 'dig-partial-'.$this->runTag]);

        $purchase->assertStatus(201);
        $this->assertSame('partial', $purchase->json('data.payment_status'));
        $this->assertSame('7000.00', $purchase->json('data.outstanding'));

        $digitalTxId = (string) $purchase->json('data.id');
        $transactionId = (string) $purchase->json('data.transaction_id');

        $receivable = $migrator->table('receivables')
            ->where('tenant_id', $this->tenantId)
            ->where('transaction_id', $transactionId)
            ->first();
        $this->assertNotNull($receivable);
        $this->assertSame('partial', $receivable->status);
        $this->assertSame('12000.00', (string) $receivable->amount);
        $this->assertSame('5000.00', (string) $receivable->paid_amount);

        $callback = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/transactions/'.$digitalTxId.'/callback', [
                'status' => 'success',
                'provider_ref' => 'PROV-PARTIAL-'.$this->runTag,
            ]);

        $callback->assertStatus(200);
        $journalEntryId = (string) $callback->json('data.journal_entry_id');
        $this->assertNotEmpty($journalEntryId);

        $this->assertJournalBalancedWithLines($journalEntryId, [
            ['code' => '1101', 'debit' => '5000.00', 'credit' => '0.00'],
            ['code' => '1200', 'debit' => '7000.00', 'credit' => '0.00'],
            ['code' => '4200', 'debit' => '0.00', 'credit' => '12000.00'],
            ['code' => '5100', 'debit' => '10250.00', 'credit' => '0.00'],
            ['code' => '2100', 'debit' => '0.00', 'credit' => '10250.00'],
        ], '22250.00');
    }

    public function test_cross_tenant_callback_and_manual_settle_return_404(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $purchased = $this->purchaseDigital('xtenant');
        $digitalTxId = $purchased['id'];

        $otherTenantId = (string) Str::uuid7();
        $intruderId = (string) Str::uuid7();
        $otherRoleId = (string) Str::uuid7();
        $assignmentId = (string) Str::uuid7();

        $migrator->table('tenants')->insert([
            'id' => $otherTenantId,
            'name' => 'Tenant Lain Digital '.$this->runTag,
            'timezone' => 'Asia/Jakarta',
        ]);

        $migrator->table('users')->insert([
            'id' => $intruderId,
            'tenant_id' => $otherTenantId,
            'name' => 'Penyusup Digital',
            'email' => 'intruder-dig-'.$this->runTag.'@konter.local',
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
        ]);

        $migrator->table('roles')->insert([
            'id' => $otherRoleId,
            'tenant_id' => $otherTenantId,
            'code' => 'owner',
            'name' => 'Owner',
        ]);

        $migrator->table('user_role_assignments')->insert([
            'id' => $assignmentId,
            'tenant_id' => $otherTenantId,
            'user_id' => $intruderId,
            'role_id' => $otherRoleId,
            'branch_id' => null,
        ]);

        try {
            $intruder = new User;
            $intruder->forceFill([
                'id' => $intruderId,
                'tenant_id' => $otherTenantId,
                'name' => 'Penyusup Digital',
                'email' => 'intruder-dig-'.$this->runTag.'@konter.local',
                'status' => 'active',
            ]);

            $this->actingAs($intruder, 'sanctum')
                ->postJson('/api/v1/digital/transactions/'.$digitalTxId.'/callback', [
                    'status' => 'success',
                ])
                ->assertStatus(404);

            $this->actingAs($intruder, 'sanctum')
                ->postJson('/api/v1/digital/transactions/'.$digitalTxId.'/settle', [
                    'status' => 'success',
                    'reason' => 'Percobaan cross-tenant settle',
                ])
                ->assertStatus(404);
        } finally {
            $migrator->statement('DELETE FROM user_role_assignments WHERE id = ?', [$assignmentId]);
            $migrator->statement('DELETE FROM roles WHERE id = ?', [$otherRoleId]);
            $migrator->statement('DELETE FROM users WHERE id = ?', [$intruderId]);
            $migrator->statement('DELETE FROM tenants WHERE id = ?', [$otherTenantId]);
        }
    }

    /**
     * @return array{id: string, transaction_id: string}
     */
    private function purchaseDigital(string $suffix): array
    {
        $response = $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/digital/purchase', [
                'digital_product_id' => $this->digitalProductId,
                'destination' => '081234567890',
                'payment_method' => 'cash',
            ], ['Idempotency-Key' => 'dig-'.$suffix.'-'.$this->runTag]);

        $response->assertStatus(201);

        return [
            'id' => (string) $response->json('data.id'),
            'transaction_id' => (string) $response->json('data.transaction_id'),
        ];
    }

    /**
     * @param  list<array{code: string, debit: string, credit: string}>  $expectedLines
     */
    private function assertJournalBalancedWithLines(
        string $entryId,
        array $expectedLines,
        string $expectedTotal,
    ): void {
        $migrator = DB::connection('pgsql_migrator');

        $totals = (array) $migrator->selectOne(
            'SELECT COALESCE(SUM(debit),0) AS d, COALESCE(SUM(credit),0) AS c FROM journal_lines WHERE entry_id = ?',
            [$entryId],
        );

        $this->assertSame((string) $totals['d'], (string) $totals['c'], 'Jurnal wajib balance.');
        $this->assertSame($expectedTotal, (string) $totals['d']);

        foreach ($expectedLines as $expected) {
            $line = $migrator->table('journal_lines as l')
                ->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->where('l.entry_id', $entryId)
                ->where('a.code', $expected['code'])
                ->first(['l.debit', 'l.credit']);

            $this->assertNotNull($line, 'Baris jurnal akun '.$expected['code'].' harus ada.');
            $this->assertSame($expected['debit'], (string) $line->debit);
            $this->assertSame($expected['credit'], (string) $line->credit);
        }
    }

    private function currentBusinessDate(): string
    {
        return app(DocumentNumberService::class)->businessDate($this->tenantId);
    }

    private function cashier(): User
    {
        return $this->userModel($this->cashierId, 'Kasir Uji Digital', 'kasir-dig-'.$this->runTag.'@konter.local');
    }

    private function owner(): User
    {
        return $this->userModel($this->ownerId, 'Owner Uji Digital', 'owner-dig-'.$this->runTag.'@konter.local');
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
}
