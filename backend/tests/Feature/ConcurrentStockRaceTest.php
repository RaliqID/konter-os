<?php

namespace Tests\Feature;

use App\Modules\Sales\Exceptions\SaleRejectedException;
use App\Modules\Sales\Services\SalesService;
use App\Support\TenantContext;
use Database\Seeders\TenantSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * G3-12 · Uji balapan stok konkuren sejati (2 proses PHP paralel terhadap PostgreSQL 18).
 *
 * Membuktikan bahwa ketika 2 kasir menjual item stok terakhir (qty_on_hand = 1.000)
 * pada saat yang sama melalui dua koneksi database terpisah, `SELECT ... FOR UPDATE`
 * di SalesService::performSale() memastikan tepat 1 transaksi sukses dan 1 ditolak
 * (SaleRejectedException / 422), dengan stok akhir = 0.000 (tidak pernah negatif).
 */
final class ConcurrentStockRaceTest extends TestCase
{
    private string $tenantId;

    private string $branchId;

    private string $cashAccountId;

    private string $cashierAId;

    private string $cashierBId;

    private string $shiftAId;

    private string $shiftBId;

    private string $productId;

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
        $this->cashierAId = $this->createCashier('Kasir Race A', 'race-a-'.$this->runTag.'@konter.local');
        $this->cashierBId = $this->createCashier('Kasir Race B', 'race-b-'.$this->runTag.'@konter.local');

        $this->shiftAId = $this->openShift($this->cashierAId);
        $this->shiftBId = $this->openShift($this->cashierBId);

        $this->productId = $this->createSingleStockProduct();
    }

    protected function tearDown(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $migrator->statement('DELETE FROM product_stock WHERE product_id = ?', [$this->productId]);

        parent::tearDown();
    }

    public function test_two_concurrent_processes_selling_last_stock_allow_exactly_one_sale(): void
    {
        $barrierAt = microtime(true) + 0.8;

        $processA = $this->spawnSaleWorker(
            cashierId: $this->cashierAId,
            idempotencyKey: 'race-a-'.$this->runTag,
            barrierAt: $barrierAt,
        );

        $processB = $this->spawnSaleWorker(
            cashierId: $this->cashierBId,
            idempotencyKey: 'race-b-'.$this->runTag,
            barrierAt: $barrierAt,
        );

        $processA->start();
        $processB->start();

        $processA->wait();
        $processB->wait();

        $this->assertSame(
            0,
            $processA->getExitCode(),
            'Worker A gagal dieksekusi: '.$processA->getErrorOutput().' | '.$processA->getOutput(),
        );
        $this->assertSame(
            0,
            $processB->getExitCode(),
            'Worker B gagal dieksekusi: '.$processB->getErrorOutput().' | '.$processB->getOutput(),
        );

        $resultA = $this->decodeWorkerOutput($processA->getOutput(), 'A');
        $resultB = $this->decodeWorkerOutput($processB->getOutput(), 'B');

        $results = [$resultA, $resultB];
        $okResults = array_values(array_filter($results, static fn (array $r): bool => $r['status'] === 'ok'));
        $rejectedResults = array_values(array_filter($results, static fn (array $r): bool => $r['status'] === 'rejected'));

        $this->assertCount(
            1,
            $okResults,
            'Harus tepat 1 proses yang sukses. Output: '.json_encode($results),
        );
        $this->assertCount(
            1,
            $rejectedResults,
            'Harus tepat 1 proses yang ditolak. Output: '.json_encode($results),
        );

        $this->assertSame(422, $rejectedResults[0]['code'] ?? null);
        $this->assertStringContainsStringIgnoringCase('stok', (string) ($rejectedResults[0]['message'] ?? ''));

        $migrator = DB::connection('pgsql_migrator');

        $qtyOnHand = (string) $migrator->table('product_stock')
            ->where('tenant_id', $this->tenantId)
            ->where('branch_id', $this->branchId)
            ->where('product_id', $this->productId)
            ->value('qty_on_hand');

        $this->assertSame('0.000', $qtyOnHand, 'Stok akhir harus tepat 0.000 dan tidak boleh negatif.');

        $txCount = $migrator->table('transactions')
            ->where('tenant_id', $this->tenantId)
            ->whereIn('shift_id', [$this->shiftAId, $this->shiftBId])
            ->count();

        $this->assertSame(1, $txCount, 'Harus tercatat tepat 1 transaksi penjualan di tabel transactions.');

        $itemTxIds = $migrator->table('transaction_items')
            ->where('tenant_id', $this->tenantId)
            ->where('product_id', $this->productId)
            ->pluck('transaction_id')
            ->all();

        $this->assertCount(1, $itemTxIds);
        $this->assertSame((string) ($okResults[0]['sale_id'] ?? ''), (string) $itemTxIds[0]);

        $saleMovementCount = $migrator->table('stock_movements')
            ->where('tenant_id', $this->tenantId)
            ->where('product_id', $this->productId)
            ->where('reason', 'sale')
            ->count();

        $this->assertSame(1, $saleMovementCount);
    }

    private function createCashier(string $name, string $email): string
    {
        $cashierId = (string) Str::uuid7();

        DB::connection('pgsql_migrator')->table('users')->insert([
            'id' => $cashierId,
            'tenant_id' => $this->tenantId,
            'name' => $name,
            'email' => $email,
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
            'default_branch_id' => $this->branchId,
        ]);

        return $cashierId;
    }

    private function openShift(string $cashierId): string
    {
        $shiftId = (string) Str::uuid7();
        $migrator = DB::connection('pgsql_migrator');

        // Satu kasir = satu laci (aturan DB: satu laci hanya boleh punya satu shift
        // terbuka). Memberi dua kasir laci yang sama akan mencampur rekonsiliasi kas.
        $tillId = (string) Str::uuid7();
        $migrator->table('cash_accounts')->insert([
            'id' => $tillId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'account_id' => (string) $migrator->table('accounts')
                ->where('tenant_id', $this->tenantId)->where('code', '1101')->value('id'),
            'name' => 'Kas Laci Race '.Str::lower(Str::random(8)),
            'kind' => 'till',
            'is_active' => true,
        ]);

        $migrator->table('cash_shifts')->insert([
            'id' => $shiftId,
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'cash_account_id' => $tillId,
            'opened_by' => $cashierId,
            'opened_at' => now(),
            'opening_float' => '200000.00',
            'business_date' => now()->format('Y-m-d'),
            'status' => 'open',
        ]);

        return $shiftId;
    }

    private function createSingleStockProduct(): string
    {
        $migrator = DB::connection('pgsql_migrator');
        $productId = (string) Str::uuid7();

        $migrator->table('products')->insert([
            'id' => $productId,
            'tenant_id' => $this->tenantId,
            'sku' => 'SKU-RACE-'.$this->runTag,
            'name' => 'Produk Race '.$this->runTag,
            'kind' => 'goods',
            'track_serial' => false,
            'sell_price' => '25000.00',
            'cost_price' => '15000.0000',
            'is_active' => true,
        ]);

        $migrator->table('product_stock')->insert([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'product_id' => $productId,
            'qty_on_hand' => '1.000',
            'avg_cost' => '15000.0000',
            'updated_at' => now(),
        ]);

        $migrator->table('stock_movements')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'product_id' => $productId,
            'lot_id' => null,
            'qty_change' => '1.000',
            'unit_cost' => '15000.0000',
            'reason' => 'adjustment',
            'ref_type' => 'opening_balance',
            'ref_id' => null,
            'business_date' => now()->format('Y-m-d'),
            'occurred_at' => now(),
            'created_by' => $this->cashierAId,
        ]);

        return $productId;
    }

    private function spawnSaleWorker(string $cashierId, string $idempotencyKey, float $barrierAt): Process
    {
        $workerScript = sprintf(
            <<<'PHP'
            $basePath = $argv[1];
            $tenantId = $argv[2];
            $cashierId = $argv[3];
            $productId = $argv[4];
            $idempotencyKey = $argv[5];
            $barrierAt = (float) $argv[6];

            require $basePath.'/vendor/autoload.php';
            $app = require $basePath.'/bootstrap/app.php';
            $app->make(%s::class)->bootstrap();

            %s::setDefaultConnection('pgsql_app');
            $app->make(%s::class)->set($tenantId);

            while (microtime(true) < $barrierAt) {
                usleep(1000);
            }

            try {
                $result = $app->make(%s::class)->createSale(
                    payload: [
                        'items' => [
                            ['product_id' => $productId, 'qty' => '1'],
                        ],
                        'payment' => [
                            'method' => 'cash',
                            'cash_received' => '30000.00',
                        ],
                    ],
                    tenantId: $tenantId,
                    cashierId: $cashierId,
                    idempotencyKey: $idempotencyKey,
                );

                echo json_encode([
                    'status' => 'ok',
                    'sale_id' => (string) ($result['id'] ?? ''),
                    'cashier_id' => $cashierId,
                ], JSON_THROW_ON_ERROR);
            } catch (%s $exception) {
                echo json_encode([
                    'status' => 'rejected',
                    'code' => 422,
                    'field' => $exception->field,
                    'message' => $exception->getMessage(),
                    'cashier_id' => $cashierId,
                ], JSON_THROW_ON_ERROR);
            } catch (\Throwable $exception) {
                echo json_encode([
                    'status' => 'error',
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                    'cashier_id' => $cashierId,
                ], JSON_THROW_ON_ERROR);
            }
            PHP,
            Kernel::class,
            DB::class,
            TenantContext::class,
            SalesService::class,
            SaleRejectedException::class,
        );

        return new Process(
            command: [
                PHP_BINARY,
                '-r',
                $workerScript,
                base_path(),
                $this->tenantId,
                $cashierId,
                $this->productId,
                $idempotencyKey,
                sprintf('%.6F', $barrierAt),
            ],
            cwd: base_path(),
            timeout: 30.0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeWorkerOutput(string $rawOutput, string $label): array
    {
        $decoded = json_decode(trim($rawOutput), true);

        $this->assertIsArray(
            $decoded,
            "Output JSON worker {$label} tidak valid: {$rawOutput}",
        );

        return $decoded;
    }
}
