<?php

namespace App\Modules\Sales\Services;

use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Governance\Services\AuditLogger;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Modules\Sales\Exceptions\SaleRejectedException;
use App\Support\Money;
use App\Support\PaymentRouting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Penjualan atomik (G3-2 · spec.md §6.11/§6.12 · DECISION_LOG D-005..D-011).
 *
 * Satu panggilan `createSale()` = SATU transaksi DB yang menulis:
 *   transactions + transaction_items + payments (+ receivables) + stock_movements
 *   + product_stock + journal_entries + journal_lines + account_balances + audit_logs
 *   + idempotency_keys
 *
 * Kalau satu langkah gagal, seluruhnya rollback: tidak boleh ada transaksi
 * setengah jadi (spec.md §6 butir 5).
 */
final class SalesService
{
    private const SCOPE = 'sale';

    /** Akun COA yang dipakai penjualan (database-design.md §C). */
    private const ACCOUNT_RECEIVABLE = '1200';

    private const ACCOUNT_INVENTORY = '1300';

    private const ACCOUNT_SALES_GOODS = '4100';

    private const ACCOUNT_SALES_SERVICE = '4300';

    private const ACCOUNT_COGS_GOODS = '5000';

    private const ACCOUNT_COGS_SERVICE = '5200';

    private const ACCOUNT_ROUNDING = '5300';

    private const ROUNDING_STEP = '100';

    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
        private readonly JournalPoster $journalPoster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{items: list<array{product_id: string, qty: string, line_discount?: string}>, payment: array{method: string, cash_received?: string|null, reference?: string|null}, customer_id?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function createSale(
        array $payload,
        string $tenantId,
        string $cashierId,
        string $idempotencyKey,
    ): array {
        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $payload,
            $tenantId,
            $cashierId,
            $idempotencyKey,
            $connection,
        ): array {
            // Konteks tenant harus ada sebelum RLS mengevaluasi policy.
            DB::connection($connection)->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            $existing = $this->claimIdempotencyKey($tenantId, $idempotencyKey);

            if ($existing !== null) {
                return $existing;
            }

            $response = $this->performSale($payload, $tenantId, $cashierId, $idempotencyKey);
            $this->storeIdempotentResponse($tenantId, $idempotencyKey, $response);

            return $response;
        });
    }

    /**
     * @return array<string, mixed>|null respons lama bila key sudah pernah dipakai
     */
    private function claimIdempotencyKey(string $tenantId, string $key): ?array
    {
        $connection = DB::getDefaultConnection();

        try {
            $claimed = DB::connection($connection)->selectOne(
                <<<'SQL'
                    INSERT INTO idempotency_keys (id, tenant_id, scope, key, request_hash, created_at, expires_at)
                    VALUES (?, ?, ?, ?, '', now(), now() + interval '24 hours')
                    ON CONFLICT (tenant_id, scope, key) DO NOTHING
                    RETURNING id
                SQL,
                [(string) Str::uuid7(), $tenantId, self::SCOPE, $key],
            );
        } catch (UniqueConstraintViolationException $exception) {
            $claimed = null;
        }

        if ($claimed !== null) {
            return null;
        }

        // Key sudah ada: kembalikan respons asli (bukan error, bukan transaksi kedua).
        $row = DB::connection($connection)->table('idempotency_keys')
            ->where('tenant_id', $tenantId)
            ->where('scope', self::SCOPE)
            ->where('key', $key)
            ->first();

        if ($row === null) {
            throw new RuntimeException('Kunci idempotency hilang setelah konflik; ini tidak seharusnya terjadi.');
        }

        $stored = $row->response_body;

        if (! is_string($stored) || $stored === '') {
            throw new SaleRejectedException(
                'Permintaan dengan kunci idempotency ini sedang diproses. Tunggu sebentar lalu cek riwayat transaksi.',
                'payment',
            );
        }

        $decoded = json_decode($stored, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Respons idempotency tersimpan rusak.');
        }

        $decoded['idempotent_replay'] = true;

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function storeIdempotentResponse(string $tenantId, string $key, array $response): void
    {
        DB::connection(DB::getDefaultConnection())->table('idempotency_keys')
            ->where('tenant_id', $tenantId)
            ->where('scope', self::SCOPE)
            ->where('key', $key)
            ->update([
                'status_code' => 201,
                'response_body' => json_encode($response, JSON_THROW_ON_ERROR),
            ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function performSale(array $payload, string $tenantId, string $cashierId, string $idempotencyKey): array
    {
        $connection = DB::getDefaultConnection();
        $db = DB::connection($connection);

        $shift = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('opened_by', $cashierId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        if ($shift === null) {
            throw new SaleRejectedException(
                'Kasir belum membuka shift. Buka shift (isi uang awal laci) sebelum menjual.',
                'shift_id',
            );
        }

        $branchId = (string) $shift->branch_id;
        $cashAccountId = (string) $shift->cash_account_id;
        $businessDate = $this->documentNumbers->businessDate($tenantId);

        /** @var array<string, array{product: object, qty: string, line_discount: string, kind: string}> $prepared */
        $prepared = [];
        $productIds = [];

        foreach ($payload['items'] as $index => $item) {
            $productId = (string) $item['product_id'];
            $productIds[] = $productId;

            $product = $db->table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', $productId)
                ->where('is_active', true)
                ->first();

            if ($product === null) {
                throw new SaleRejectedException('Produk pada baris #'.($index + 1).' tidak ditemukan atau tidak aktif.', 'items');
            }

            $qty = Money::toScale((string) $item['qty'], Money::SCALE_QTY);

            if (Money::compare($qty, '0') <= 0) {
                throw new SaleRejectedException('Jumlah pada baris #'.($index + 1).' harus lebih dari nol.', 'items');
            }

            $kind = (string) $product->kind;

            if ($kind !== 'goods' && $kind !== 'service' && $kind !== 'digital') {
                throw new SaleRejectedException('Jenis produk pada baris #'.($index + 1).' tidak dikenal.', 'items');
            }

            $prepared[$productId.'#'.$index] = [
                'product' => $product,
                'qty' => $qty,
                'line_discount' => Money::toScale((string) ($item['line_discount'] ?? '0'), Money::SCALE_MONEY),
                'kind' => $kind,
            ];
        }

        // Kunci stok deterministik (urut product_id ASC) untuk mencegah deadlock
        // saat dua kasir menyentuh produk yang sama (03-security-critique §7a).
        $goodsIds = [];

        foreach ($prepared as $entry) {
            if ($entry['kind'] === 'goods') {
                $goodsIds[] = (string) $entry['product']->id;
            }
        }

        $goodsIds = array_values(array_unique($goodsIds));
        sort($goodsIds, SORT_STRING);

        $stockRows = [];

        if ($goodsIds !== []) {
            $placeholders = implode(',', array_fill(0, count($goodsIds), '?'));
            $locked = $db->select(
                "SELECT product_id, qty_on_hand, avg_cost FROM product_stock
                  WHERE tenant_id = ? AND branch_id = ? AND product_id IN ({$placeholders})
                  ORDER BY product_id ASC
                  FOR UPDATE",
                array_merge([$tenantId, $branchId], $goodsIds),
            );

            foreach ($locked as $row) {
                $stockRows[(string) $row->product_id] = $row;
            }
        }

        $lineDiscountTotal = '0';
        $subtotal = '0';
        $cogsTotal = '0';
        $revenueGoods = '0';
        $revenueService = '0';
        $cogsGoods = '0';
        $cogsService = '0';
        $lines = [];

        foreach ($prepared as $index => $entry) {
            /** @var object $product */
            $product = $entry['product'];
            $productId = (string) $product->id;
            $qty = $entry['qty'];
            $lineDiscount = $entry['line_discount'];

            $unitPrice = Money::toScale((string) $product->sell_price, Money::SCALE_MONEY);
            $gross = Money::mul($unitPrice, $qty, Money::SCALE_MONEY);
            $lineTotal = Money::sub($gross, $lineDiscount, Money::SCALE_MONEY);

            if (Money::isNegative($lineTotal)) {
                throw new SaleRejectedException(
                    "Diskon baris melebihi nilai baris untuk produk \"{$product->name}\".",
                    'items',
                );
            }

            $unitCost = '0.0000';

            if ($entry['kind'] === 'goods') {
                $stockRow = $stockRows[$productId] ?? null;

                if ($stockRow === null) {
                    throw new SaleRejectedException(
                        "Stok produk \"{$product->name}\" belum terdaftar di cabang ini. Lakukan pembelian/penyesuaian stok dulu.",
                        'items',
                    );
                }

                if (Money::compare((string) $stockRow->qty_on_hand, $qty) < 0) {
                    throw new SaleRejectedException(
                        "Stok \"{$product->name}\" tidak cukup: tersedia ".Money::toScale((string) $stockRow->qty_on_hand, Money::SCALE_QTY).', diminta '.$qty.'.',
                        'items',
                    );
                }

                $unitCost = Money::toScale((string) $stockRow->avg_cost, Money::SCALE_COST);
            } elseif ($entry['kind'] === 'digital') {
                $unitCost = Money::toScale((string) $product->cost_price, Money::SCALE_COST);
            }

            $lineCost = Money::mul($unitCost, $qty, Money::SCALE_MONEY);

            $subtotal = Money::add($subtotal, $lineTotal);
            $lineDiscountTotal = Money::add($lineDiscountTotal, $lineDiscount);
            $cogsTotal = Money::add($cogsTotal, $lineCost);

            if ($entry['kind'] === 'service') {
                $revenueService = Money::add($revenueService, $lineTotal);
                $cogsService = Money::add($cogsService, $lineCost);
            } else {
                $revenueGoods = Money::add($revenueGoods, $lineTotal);
                $cogsGoods = Money::add($cogsGoods, $lineCost);
            }

            $lines[] = [
                'product' => $product,
                'kind' => $entry['kind'],
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'unit_cost' => $unitCost,
                'line_discount' => $lineDiscount,
                'line_total' => $lineTotal,
            ];
        }

        $total = Money::toScale($subtotal, Money::SCALE_MONEY);

        if (Money::compare($total, '0') <= 0) {
            throw new SaleRejectedException('Total transaksi harus lebih dari nol.', 'items');
        }

        $method = (string) $payload['payment']['method'];
        $cashReceived = $payload['payment']['cash_received'] ?? null;
        $roundingAdjustment = '0.00';
        $amountPaid = $total;
        $change = null;

        if ($method === 'cash') {
            $rounded = Money::roundHalfUp($total, self::ROUNDING_STEP);

            if (is_string($cashReceived) && $cashReceived !== '') {
                $tendered = Money::toScale($cashReceived, Money::SCALE_MONEY);

                if (Money::compare($tendered, $rounded) >= 0) {
                    // Bayar penuh (atau lebih): selisihnya jadi kembalian, dan pembulatan
                    // masuk akun 5300 supaya variance shift tidak tercemar.
                    $roundingAdjustment = Money::sub($rounded, $total);
                    $amountPaid = $rounded;
                    $change = Money::sub($tendered, $rounded);
                } else {
                    // Bayar sebagian: uang yang diterima = yang dibayarkan sekarang,
                    // sisanya jadi piutang. Pembulatan tidak berlaku di sini.
                    $roundingAdjustment = '0.00';
                    $amountPaid = $tendered;
                }
            } else {
                $amountPaid = $total;
            }
        }

        if (Money::compare($amountPaid, $total) > 0) {
            // Pembulatan boleh melebihi total (selisih masuk akun pembulatan), tapi
            // pembayaran NON-tunai tidak boleh melebihi total sama sekali.
            if ($method !== 'cash') {
                throw new SaleRejectedException('Pembayaran melebihi total tidak diizinkan untuk metode non-tunai.', 'payment');
            }
        }

        $outstanding = Money::sub($total, $amountPaid);
        $customerId = $payload['customer_id'] ?? null;

        if (Money::compare($outstanding, '0') > 0 && $customerId === null) {
            throw new SaleRejectedException(
                'Pembayaran sebagian wajib menyertakan pelanggan agar piutang bisa ditagih.',
                'customer_id',
            );
        }

        $cashAccountCoaCode = $db->table('cash_accounts as ca')
            ->join('accounts as a', function ($join): void {
                $join->on('a.id', '=', 'ca.account_id')->on('a.tenant_id', '=', 'ca.tenant_id');
            })
            ->where('ca.tenant_id', $tenantId)
            ->where('ca.id', $cashAccountId)
            ->value('a.code');

        $transactionId = (string) Str::uuid7();
        $docNo = $this->documentNumbers->next($tenantId, $branchId, 'INV', $businessDate);

        $paymentStatus = Money::isZero($outstanding)
            ? 'paid'
            : 'partial';

        $db->table('transactions')->insert([
            'id' => $transactionId,
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'doc_no' => $docNo,
            'shift_id' => (string) $shift->id,
            'customer_id' => $customerId,
            'cashier_id' => $cashierId,
            'lifecycle' => 'confirmed',
            'payment_status' => $paymentStatus,
            'fulfillment' => 'fisik',
            'reversal_status' => 'none',
            'subtotal' => $subtotal,
            'discount_total' => $lineDiscountTotal,
            'tax_scheme' => 'none',
            'tax_rate' => '0',
            'tax_base' => '0',
            'tax_amount' => '0',
            'dpp_ratio' => '1',
            'total' => $total,
            'rounding_adjustment' => $roundingAdjustment,
            'business_date' => $businessDate,
            'confirmed_at' => now(),
            'reverses_transaction_id' => null,
            'void_reason' => null,
        ]);

        foreach ($lines as $index => $line) {
            $db->table('transaction_items')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'transaction_id' => $transactionId,
                'product_id' => (string) $line['product']->id,
                'kind' => $line['kind'],
                'qty' => $line['qty'],
                'unit_price' => $line['unit_price'],
                'unit_cost' => $line['unit_cost'],
                'line_discount' => $line['line_discount'],
                'line_total' => $line['line_total'],
                'digital_transaction_id' => null,
            ]);

            if ($line['kind'] !== 'goods') {
                continue;
            }

            $db->table('product_stock')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('product_id', (string) $line['product']->id)
                ->update([
                    'qty_on_hand' => DB::raw('qty_on_hand - '.$line['qty']),
                    'updated_at' => now(),
                ]);

            $db->table('stock_movements')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'product_id' => (string) $line['product']->id,
                'lot_id' => null,
                'qty_change' => Money::mul($line['qty'], '-1', Money::SCALE_QTY),
                'unit_cost' => $line['unit_cost'],
                'reason' => 'sale',
                'ref_type' => 'transaction',
                'ref_id' => $transactionId,
                'business_date' => $businessDate,
                'occurred_at' => now(),
                'created_by' => $cashierId,
            ]);
        }

        // Register kas mengikuti metode: QRIS/e-wallet tidak masuk laci fisik.
        $receiptCashAccountId = PaymentRouting::resolveCashAccountId(
            $db, $tenantId, $branchId, $method, $cashAccountId,
        );

        if (Money::compare($amountPaid, '0') > 0) {
            $db->table('payments')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'transaction_id' => $transactionId,
                'method' => $method,
                'cash_account_id' => $receiptCashAccountId,
                'amount' => $amountPaid,
                'paid_at' => now(),
                'reference' => $payload['payment']['reference'] ?? null,
            ]);
        }

        if (Money::compare($outstanding, '0') > 0) {
            $db->table('receivables')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'customer_id' => $customerId,
                'transaction_id' => $transactionId,
                'amount' => $total,
                'paid_amount' => $amountPaid,
                'due_date' => (new \DateTimeImmutable($businessDate))->modify('+14 days')->format('Y-m-d'),
                'status' => 'partial',
            ]);
        }

        $journalLines = [
            [
                'code' => $method === 'cash'
                    ? ($cashAccountCoaCode ?? PaymentRouting::ACCOUNT_CASH)
                    : PaymentRouting::coaCodeForMethod($method),
                'debit' => $amountPaid,
                'memo' => $method === 'cash' ? 'kas diterima' : 'penerimaan '.$method,
            ],
        ];

        if (Money::compare($outstanding, '0') > 0) {
            $journalLines[] = ['code' => self::ACCOUNT_RECEIVABLE, 'debit' => $outstanding, 'memo' => 'piutang pelanggan'];
        }

        if (Money::compare($revenueGoods, '0') > 0) {
            $journalLines[] = ['code' => self::ACCOUNT_SALES_GOODS, 'credit' => $revenueGoods, 'memo' => 'penjualan barang'];
        }

        if (Money::compare($revenueService, '0') > 0) {
            $journalLines[] = ['code' => self::ACCOUNT_SALES_SERVICE, 'credit' => $revenueService, 'memo' => 'penjualan jasa'];
        }

        if (! Money::isZero($roundingAdjustment)) {
            // Selisih pembulatan punya akunnya sendiri (D-011) supaya variance shift
            // hanya merepresentasikan selisih kas yang nyata.
            $journalLines[] = Money::isNegative($roundingAdjustment)
                ? ['code' => self::ACCOUNT_ROUNDING, 'debit' => Money::mul($roundingAdjustment, '-1'), 'memo' => 'selisih pembulatan kembalian']
                : ['code' => self::ACCOUNT_ROUNDING, 'credit' => $roundingAdjustment, 'memo' => 'selisih pembulatan kembalian'];
        }

        if (Money::compare($cogsGoods, '0') > 0) {
            $journalLines[] = ['code' => self::ACCOUNT_COGS_GOODS, 'debit' => $cogsGoods, 'memo' => 'HPP barang'];
            $journalLines[] = ['code' => self::ACCOUNT_INVENTORY, 'credit' => $cogsGoods, 'memo' => 'persediaan keluar'];
        }

        if (Money::compare($cogsService, '0') > 0) {
            $journalLines[] = ['code' => self::ACCOUNT_COGS_SERVICE, 'debit' => $cogsService, 'memo' => 'HPP jasa'];
        }

        $journal = $this->journalPoster->post(
            tenantId: $tenantId,
            branchId: $branchId,
            entryDate: $businessDate,
            sourceType: 'sale',
            sourceId: $transactionId,
            description: "Penjualan {$docNo}",
            postedBy: $cashierId,
            lines: $journalLines,
        );

        $this->auditLogger->record(
            tenantId: $tenantId,
            action: 'sale.create',
            resourceType: 'transaction',
            resourceId: $transactionId,
            after: ['doc_no' => $docNo, 'total' => $total, 'payment_status' => $paymentStatus],
            branchId: $branchId,
            actorUserId: $cashierId,
        );

        return [
            'id' => $transactionId,
            'doc_no' => $docNo,
            'business_date' => $businessDate,
            'lifecycle' => 'confirmed',
            'payment_status' => $paymentStatus,
            'subtotal' => $subtotal,
            'discount_total' => $lineDiscountTotal,
            'rounding_adjustment' => $roundingAdjustment,
            'total' => $total,
            'amount_paid' => $amountPaid,
            'outstanding' => $outstanding,
            'change' => $change,
            'cogs_total' => $cogsTotal,
            'journal_entry_no' => $journal['entry_no'],
            'idempotency_key' => $idempotencyKey,
        ];
    }
}
