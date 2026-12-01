<?php

namespace App\Modules\Digital\Services;

use App\Modules\Digital\Exceptions\DigitalForbiddenException;
use App\Modules\Digital\Exceptions\DigitalNotFoundException;
use App\Modules\Digital\Exceptions\DigitalRejectedException;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Governance\Services\AuditLogger;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Support\Money;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Modul produk digital & transaksi pulsa/paket data (G3-6 · spec.md §6.7 · D-005..D-009).
 *
 * Aturan inti:
 *  - Pembelian menghasilkan transaksi induk (`fulfillment = 'digital'`) dan
 *    `digital_transactions` berstatus `pending` dengan snapshot harga modal & harga jual.
 *  - Status `pending` TIDAK memposting pendapatan (4200) atau HPP (5100) final.
 *  - Hanya callback terverifikasi (`success`/`failed`) atau penyelesaian manual oleh
 *    `owner`/`manager` yang boleh mengubah status dari `pending`.
 *  - Saat `success`, jurnal double-entry diposting atomik:
 *      Debit  Kas/Bank/E-Wallet/Piutang (1101/1110/1111/1200)  vs Kredit 4200 (Penjualan Digital)
 *      Debit  5100 (HPP Digital)                                vs Kredit 2100 (Utang Supplier)
 */
final class DigitalService
{
    private const IDEMPOTENCY_SCOPE = 'digital_purchase';

    private const ACCOUNT_CASH = '1101';

    private const ACCOUNT_BANK = '1110';

    private const ACCOUNT_EWALLET = '1111';

    private const ACCOUNT_RECEIVABLE = '1200';

    private const ACCOUNT_SUPPLIER_PAYABLE = '2100';

    private const ACCOUNT_DIGITAL_SALES = '4200';

    private const ACCOUNT_DIGITAL_COGS = '5100';

    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
        private readonly JournalPoster $journalPoster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Daftar produk digital aktif beserta informasi provider.
     * Harga modal (`provider_cost`) hanya disertakan bila `$includeCost` bernilai true (D-009).
     *
     * @return list<array<string, mixed>>
     */
    public function listProducts(string $tenantId, ?string $providerId = null, bool $includeCost = false): array
    {
        if ($providerId !== null && $providerId !== '' && ! Str::isUuid($providerId)) {
            return [];
        }

        $db = DB::connection(DB::getDefaultConnection());

        $query = $db->table('digital_products as dp')
            ->join('providers as p', static function ($join): void {
                $join->on('p.id', '=', 'dp.provider_id')
                    ->on('p.tenant_id', '=', 'dp.tenant_id');
            })
            ->where('dp.tenant_id', $tenantId)
            ->where('dp.is_active', true)
            ->where('p.is_active', true);

        if ($providerId !== null && $providerId !== '') {
            $query->where('dp.provider_id', $providerId);
        }

        $rows = $query
            ->orderBy('p.code')
            ->orderBy('dp.denomination')
            ->get([
                'dp.id',
                'dp.provider_id',
                'dp.product_id',
                'dp.denomination',
                'dp.label',
                'dp.provider_cost',
                'dp.sell_price',
                'dp.is_active',
                'p.code as provider_code',
                'p.name as provider_name',
            ]);

        return $rows->map(static function (object $row) use ($includeCost): array {
            $item = [
                'id' => (string) $row->id,
                'provider_id' => (string) $row->provider_id,
                'provider_code' => (string) $row->provider_code,
                'provider_name' => (string) $row->provider_name,
                'product_id' => $row->product_id === null ? null : (string) $row->product_id,
                'denomination' => Money::toScale((string) $row->denomination, Money::SCALE_MONEY),
                'label' => (string) $row->label,
                'sell_price' => Money::toScale((string) $row->sell_price, Money::SCALE_MONEY),
                'is_active' => (bool) $row->is_active,
            ];

            if ($includeCost) {
                $item['provider_cost'] = Money::toScale((string) $row->provider_cost, Money::SCALE_COST);
            }

            return $item;
        })->all();
    }

    /**
     * Buat transaksi pembelian produk digital berstatus `pending`.
     * Belum mengakui pendapatan (4200) atau HPP (5100) final sampai settled.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function purchase(string $tenantId, string $userId, array $payload): array
    {
        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $tenantId,
            $userId,
            $payload,
            $connection,
        ): array {
            $db = DB::connection($connection);
            $db->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            $idempotencyKey = isset($payload['idempotency_key']) && is_string($payload['idempotency_key'])
                ? trim($payload['idempotency_key'])
                : '';

            if ($idempotencyKey !== '') {
                $existing = $this->claimIdempotencyKey($db, $tenantId, $idempotencyKey);

                if ($existing !== null) {
                    return $existing;
                }
            }

            $response = $this->performPurchase($db, $tenantId, $userId, $payload);

            if ($idempotencyKey !== '') {
                $this->storeIdempotentResponse($db, $tenantId, $idempotencyKey, $response);
            }

            return $response;
        });
    }

    /**
     * Proses callback provider untuk transaksi digital (`success` atau `failed`).
     *
     * @param  array<string, mixed>  $rawCallback
     * @return array<string, mixed>
     */
    public function processCallback(
        string $tenantId,
        string $digitalTransactionId,
        string $status,
        ?string $providerRef,
        array $rawCallback,
        ?string $actorUserId = null,
    ): array {
        if ($status !== 'success' && $status !== 'failed') {
            throw new DigitalRejectedException('Status callback hanya boleh success atau failed.', 'status');
        }

        if (! Str::isUuid($digitalTransactionId)) {
            throw new DigitalNotFoundException('Transaksi digital tidak ditemukan.');
        }

        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $tenantId,
            $digitalTransactionId,
            $status,
            $providerRef,
            $rawCallback,
            $actorUserId,
            $connection,
        ): array {
            $db = DB::connection($connection);
            $db->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            return $this->settleInsideTransaction(
                db: $db,
                tenantId: $tenantId,
                digitalTransactionId: $digitalTransactionId,
                status: $status,
                providerRef: $providerRef,
                rawCallback: $rawCallback,
                actorUserId: $actorUserId,
                auditAction: 'digital.callback.'.$status,
                reason: null,
            );
        });
    }

    /**
     * Penyelesaian manual transaksi digital oleh owner atau manager.
     *
     * @return array<string, mixed>
     */
    public function manualSettle(
        string $tenantId,
        string $userId,
        string $digitalTransactionId,
        string $status,
        string $reason,
        ?string $providerRef = null,
    ): array {
        if ($status !== 'success' && $status !== 'failed') {
            throw new DigitalRejectedException('Status penyelesaian manual hanya boleh success atau failed.', 'status');
        }

        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw new DigitalRejectedException('Alasan penyelesaian manual wajib diisi.', 'reason');
        }

        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $tenantId,
            $userId,
            $digitalTransactionId,
            $status,
            $trimmedReason,
            $providerRef,
            $connection,
        ): array {
            $db = DB::connection($connection);
            $db->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            $roles = $db->table('user_role_assignments as a')
                ->join('roles as r', 'r.id', '=', 'a.role_id')
                ->where('a.tenant_id', $tenantId)
                ->where('a.user_id', $userId)
                ->pluck('r.code')
                ->all();

            if (! in_array('owner', $roles, true) && ! in_array('manager', $roles, true)) {
                throw new DigitalForbiddenException('Hanya owner atau manager yang boleh melakukan penyelesaian manual transaksi digital.');
            }

            if (! Str::isUuid($digitalTransactionId)) {
                throw new DigitalNotFoundException('Transaksi digital tidak ditemukan.');
            }

            $resolvedRef = $status === 'success'
                ? ($providerRef !== null && trim($providerRef) !== '' ? trim($providerRef) : 'MANUAL-'.$digitalTransactionId)
                : $providerRef;

            return $this->settleInsideTransaction(
                db: $db,
                tenantId: $tenantId,
                digitalTransactionId: $digitalTransactionId,
                status: $status,
                providerRef: $resolvedRef,
                rawCallback: [
                    'source' => 'manual_settle',
                    'actor_user_id' => $userId,
                    'reason' => $trimmedReason,
                    'status' => $status,
                ],
                actorUserId: $userId,
                auditAction: 'digital.manual_settle',
                reason: $trimmedReason,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function performPurchase(
        ConnectionInterface $db,
        string $tenantId,
        string $userId,
        array $payload,
    ): array {
        $digitalProductId = (string) ($payload['digital_product_id'] ?? '');

        if (! Str::isUuid($digitalProductId)) {
            throw new DigitalRejectedException('Produk digital tidak valid.', 'digital_product_id');
        }

        $product = $db->table('digital_products as dp')
            ->join('providers as p', static function ($join): void {
                $join->on('p.id', '=', 'dp.provider_id')
                    ->on('p.tenant_id', '=', 'dp.tenant_id');
            })
            ->where('dp.tenant_id', $tenantId)
            ->where('dp.id', $digitalProductId)
            ->where('dp.is_active', true)
            ->where('p.is_active', true)
            ->first([
                'dp.id',
                'dp.provider_id',
                'dp.product_id',
                'dp.denomination',
                'dp.label',
                'dp.provider_cost',
                'dp.sell_price',
                'p.code as provider_code',
                'p.name as provider_name',
            ]);

        if ($product === null) {
            throw new DigitalRejectedException('Produk digital tidak ditemukan atau tidak aktif.', 'digital_product_id');
        }

        $rawDestination = trim((string) ($payload['destination'] ?? ''));
        $destination = preg_replace('/[\s\-]/', '', $rawDestination) ?? '';

        if ($destination === '' || preg_match('/^\+?[0-9]{8,16}$/', $destination) !== 1) {
            throw new DigitalRejectedException('Nomor tujuan produk digital tidak valid (8-16 digit angka).', 'destination');
        }

        $shift = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('opened_by', $userId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        if ($shift === null) {
            throw new DigitalRejectedException(
                'Kasir belum membuka shift. Buka shift sebelum melakukan transaksi produk digital.',
                'shift_id',
            );
        }

        $costSnapshot = Money::toScale((string) $product->provider_cost, Money::SCALE_COST);
        $sellSnapshot = Money::toScale((string) $product->sell_price, Money::SCALE_MONEY);

        if (Money::compare($sellSnapshot, '0') <= 0) {
            throw new DigitalRejectedException('Harga jual produk digital harus lebih dari nol.', 'digital_product_id');
        }

        $method = (string) ($payload['payment_method'] ?? 'cash');

        if (! in_array($method, ['cash', 'qris', 'transfer', 'ewallet'], true)) {
            throw new DigitalRejectedException('Metode pembayaran hanya boleh: cash, qris, transfer, atau ewallet.', 'payment_method');
        }

        $amountPaidInput = $payload['amount_paid'] ?? null;
        $amountPaid = is_string($amountPaidInput) && trim($amountPaidInput) !== ''
            ? Money::toScale(trim($amountPaidInput), Money::SCALE_MONEY)
            : (is_numeric($amountPaidInput) ? Money::toScale((string) $amountPaidInput, Money::SCALE_MONEY) : $sellSnapshot);

        if (Money::compare($amountPaid, '0') <= 0) {
            throw new DigitalRejectedException('Jumlah pembayaran harus lebih dari nol.', 'amount_paid');
        }

        if (Money::compare($amountPaid, $sellSnapshot) > 0) {
            throw new DigitalRejectedException('Jumlah pembayaran melebihi harga jual produk digital.', 'amount_paid');
        }

        $outstanding = Money::sub($sellSnapshot, $amountPaid, Money::SCALE_MONEY);
        $paymentStatus = Money::isZero($outstanding) ? 'paid' : 'partial';

        $customerId = isset($payload['customer_id']) && is_string($payload['customer_id']) && $payload['customer_id'] !== ''
            ? $payload['customer_id']
            : null;

        if ($paymentStatus === 'partial' && $customerId === null) {
            throw new DigitalRejectedException('Pembayaran sebagian wajib menyertakan pelanggan.', 'customer_id');
        }

        if ($customerId !== null) {
            if (! Str::isUuid($customerId)) {
                throw new DigitalRejectedException('Pelanggan tidak valid.', 'customer_id');
            }

            $customerExists = $db->table('customers')
                ->where('tenant_id', $tenantId)
                ->where('id', $customerId)
                ->exists();

            if (! $customerExists) {
                throw new DigitalRejectedException('Pelanggan tidak ditemukan.', 'customer_id');
            }
        }

        $branchId = (string) $shift->branch_id;
        $cashAccountId = $this->resolvePaymentCashAccountId($db, $tenantId, $branchId, $method, (string) $shift->cash_account_id);
        $businessDate = $this->documentNumbers->businessDate($tenantId);

        $transactionId = (string) Str::uuid7();
        $digitalTxId = (string) Str::uuid7();
        $docNo = $this->documentNumbers->next($tenantId, $branchId, 'DIG', $businessDate);

        // Lifecycle `draft` saat digital masih `pending`: transaksi belum final dan
        // belum memposting pendapatan (4200) maupun HPP (5100).
        $db->table('transactions')->insert([
            'id' => $transactionId,
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'doc_no' => $docNo,
            'shift_id' => (string) $shift->id,
            'customer_id' => $customerId,
            'cashier_id' => $userId,
            'lifecycle' => 'draft',
            'payment_status' => $paymentStatus,
            'fulfillment' => 'digital',
            'reversal_status' => 'none',
            'subtotal' => $sellSnapshot,
            'discount_total' => '0.00',
            'tax_scheme' => 'none',
            'tax_rate' => '0',
            'tax_base' => '0',
            'tax_amount' => '0',
            'dpp_ratio' => '1',
            'total' => $sellSnapshot,
            'rounding_adjustment' => '0.00',
            'business_date' => $businessDate,
            'confirmed_at' => null,
            'reverses_transaction_id' => null,
            'void_reason' => null,
        ]);

        $db->table('digital_transactions')->insert([
            'id' => $digitalTxId,
            'tenant_id' => $tenantId,
            'digital_product_id' => $digitalProductId,
            'transaction_id' => $transactionId,
            'destination' => $destination,
            'cost_price_snapshot' => $costSnapshot,
            'sell_price_snapshot' => $sellSnapshot,
            'status' => 'pending',
            'provider_ref' => null,
            'provider_status_raw' => null,
            'raw_callback' => null,
            'failure_reason' => null,
            'settled_at' => null,
        ]);

        $db->table('transaction_items')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'transaction_id' => $transactionId,
            'product_id' => $product->product_id,
            'kind' => 'digital',
            'qty' => '1.000',
            'unit_price' => $sellSnapshot,
            'unit_cost' => $costSnapshot,
            'line_discount' => '0.00',
            'line_total' => $sellSnapshot,
            'digital_transaction_id' => $digitalTxId,
        ]);

        $db->table('payments')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'transaction_id' => $transactionId,
            'method' => $method,
            'cash_account_id' => $cashAccountId,
            'amount' => $amountPaid,
            'paid_at' => now(),
            'reference' => isset($payload['reference']) && is_string($payload['reference']) ? $payload['reference'] : null,
        ]);

        if (Money::compare($outstanding, '0') > 0) {
            $db->table('receivables')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'customer_id' => $customerId,
                'transaction_id' => $transactionId,
                'amount' => $sellSnapshot,
                'paid_amount' => $amountPaid,
                'due_date' => (new \DateTimeImmutable($businessDate))->modify('+14 days')->format('Y-m-d'),
                'status' => 'partial',
            ]);
        }

        $this->auditLogger->record(
            tenantId: $tenantId,
            action: 'digital.purchase',
            resourceType: 'digital_transaction',
            resourceId: $digitalTxId,
            after: [
                'transaction_id' => $transactionId,
                'doc_no' => $docNo,
                'digital_product_id' => $digitalProductId,
                'destination' => $destination,
                'status' => 'pending',
                'payment_status' => $paymentStatus,
                'payment_method' => $method,
                'amount_paid' => $amountPaid,
                'sell_price_snapshot' => $sellSnapshot,
                'cost_price_snapshot' => $costSnapshot,
            ],
            branchId: $branchId,
            actorUserId: $userId,
        );

        return [
            'id' => $digitalTxId,
            'transaction_id' => $transactionId,
            'doc_no' => $docNo,
            'digital_product_id' => $digitalProductId,
            'provider_id' => (string) $product->provider_id,
            'provider_code' => (string) $product->provider_code,
            'label' => (string) $product->label,
            'destination' => $destination,
            'status' => 'pending',
            'payment_status' => $paymentStatus,
            'payment_method' => $method,
            'amount_paid' => $amountPaid,
            'outstanding' => $outstanding,
            'sell_price_snapshot' => $sellSnapshot,
            'cost_price_snapshot' => $costSnapshot,
            'business_date' => $businessDate,
        ];
    }

    /**
     * @param  array<string, mixed>  $rawCallback
     * @return array<string, mixed>
     */
    private function settleInsideTransaction(
        ConnectionInterface $db,
        string $tenantId,
        string $digitalTransactionId,
        string $status,
        ?string $providerRef,
        array $rawCallback,
        ?string $actorUserId,
        string $auditAction,
        ?string $reason,
    ): array {
        $digitalTx = $db->table('digital_transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $digitalTransactionId)
            ->lockForUpdate()
            ->first();

        if ($digitalTx === null) {
            throw new DigitalNotFoundException('Transaksi digital tidak ditemukan.');
        }

        $currentStatus = (string) $digitalTx->status;

        if ($currentStatus !== 'pending' && $currentStatus !== 'created') {
            throw new DigitalRejectedException(
                "Transaksi digital sudah berstatus {$currentStatus} dan tidak dapat diproses ulang.",
                'status',
            );
        }

        if ($digitalTx->transaction_id === null || $digitalTx->transaction_id === '') {
            throw new DigitalRejectedException('Transaksi induk untuk transaksi digital ini tidak ditemukan.', 'transaction_id');
        }

        $transaction = $db->table('transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $digitalTx->transaction_id)
            ->lockForUpdate()
            ->first();

        if ($transaction === null) {
            throw new DigitalRejectedException('Transaksi induk tidak ditemukan.', 'transaction_id');
        }

        $trimmedRef = $providerRef !== null && trim($providerRef) !== '' ? trim($providerRef) : null;
        $rawJson = json_encode($rawCallback, JSON_THROW_ON_ERROR);
        $branchId = (string) $transaction->branch_id;

        if ($status === 'success') {
            $settledAt = now();

            try {
                $db->table('digital_transactions')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $digitalTransactionId)
                    ->update([
                        'status' => 'success',
                        'provider_ref' => $trimmedRef,
                        'provider_status_raw' => isset($rawCallback['status']) && is_string($rawCallback['status']) ? $rawCallback['status'] : 'success',
                        'raw_callback' => $rawJson,
                        'settled_at' => $settledAt,
                        'updated_at' => $settledAt,
                    ]);
            } catch (UniqueConstraintViolationException) {
                throw new DigitalRejectedException('Referensi provider sudah digunakan oleh transaksi lain.', 'provider_ref');
            }

            $db->table('transactions')
                ->where('tenant_id', $tenantId)
                ->where('id', $transaction->id)
                ->update([
                    'lifecycle' => 'completed',
                    'confirmed_at' => $settledAt,
                    'updated_at' => $settledAt,
                ]);

            $journal = $this->postSuccessJournal(
                db: $db,
                tenantId: $tenantId,
                transaction: $transaction,
                digitalTx: $digitalTx,
                postedBy: $actorUserId ?? (string) $transaction->cashier_id,
            );

            $this->auditLogger->record(
                tenantId: $tenantId,
                action: $auditAction,
                resourceType: 'digital_transaction',
                resourceId: $digitalTransactionId,
                before: ['status' => $currentStatus],
                after: [
                    'status' => 'success',
                    'provider_ref' => $trimmedRef,
                    'journal_entry_id' => $journal['entry_id'],
                    'journal_entry_no' => $journal['entry_no'],
                ],
                reason: $reason,
                branchId: $branchId,
                actorUserId: $actorUserId,
            );

            return [
                'id' => $digitalTransactionId,
                'transaction_id' => (string) $transaction->id,
                'status' => 'success',
                'provider_ref' => $trimmedRef,
                'settled_at' => $settledAt->toIso8601String(),
                'journal_entry_id' => $journal['entry_id'],
                'journal_entry_no' => $journal['entry_no'],
            ];
        }

        $failureReason = $reason
            ?? (isset($rawCallback['failure_reason']) && is_string($rawCallback['failure_reason']) && trim($rawCallback['failure_reason']) !== ''
                ? trim($rawCallback['failure_reason'])
                : null)
            ?? (isset($rawCallback['message']) && is_string($rawCallback['message']) && trim($rawCallback['message']) !== ''
                ? trim($rawCallback['message'])
                : 'Transaksi digital gagal diproses oleh provider.');

        $now = now();

        try {
            $db->table('digital_transactions')
                ->where('tenant_id', $tenantId)
                ->where('id', $digitalTransactionId)
                ->update([
                    'status' => 'failed',
                    'provider_ref' => $trimmedRef ?? $digitalTx->provider_ref,
                    'provider_status_raw' => isset($rawCallback['status']) && is_string($rawCallback['status']) ? $rawCallback['status'] : 'failed',
                    'raw_callback' => $rawJson,
                    'failure_reason' => $failureReason,
                    'updated_at' => $now,
                ]);
        } catch (UniqueConstraintViolationException) {
            throw new DigitalRejectedException('Referensi provider sudah digunakan oleh transaksi lain.', 'provider_ref');
        }

        $db->table('transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $transaction->id)
            ->update([
                'lifecycle' => 'voided',
                'void_reason' => $failureReason,
                'updated_at' => $now,
            ]);

        $this->auditLogger->record(
            tenantId: $tenantId,
            action: $auditAction,
            resourceType: 'digital_transaction',
            resourceId: $digitalTransactionId,
            before: ['status' => $currentStatus],
            after: [
                'status' => 'failed',
                'provider_ref' => $trimmedRef ?? $digitalTx->provider_ref,
                'failure_reason' => $failureReason,
            ],
            reason: $failureReason,
            branchId: $branchId,
            actorUserId: $actorUserId,
        );

        return [
            'id' => $digitalTransactionId,
            'transaction_id' => (string) $transaction->id,
            'status' => 'failed',
            'provider_ref' => $trimmedRef ?? $digitalTx->provider_ref,
            'failure_reason' => $failureReason,
            'settled_at' => null,
        ];
    }

    /**
     * @return array{entry_id: string, entry_no: int, lines: list<array{account_id: string, debit: string, credit: string}>}
     */
    private function postSuccessJournal(
        ConnectionInterface $db,
        string $tenantId,
        object $transaction,
        object $digitalTx,
        string $postedBy,
    ): array {
        $sellPrice = Money::toScale((string) $digitalTx->sell_price_snapshot, Money::SCALE_MONEY);
        $costSnapshot = Money::toScale((string) $digitalTx->cost_price_snapshot, Money::SCALE_COST);
        // Pembulatan half-up ke 2 desimal saat posting jurnal (D-006).
        $costAmount = bcadd($costSnapshot, '0.0050', Money::SCALE_MONEY);

        $payments = $db->table('payments')
            ->where('tenant_id', $tenantId)
            ->where('transaction_id', $transaction->id)
            ->get(['method', 'amount']);

        $byAccount = [];
        $paidTotal = '0.00';

        foreach ($payments as $payment) {
            $amount = Money::toScale((string) $payment->amount, Money::SCALE_MONEY);
            $paidTotal = Money::add($paidTotal, $amount, Money::SCALE_MONEY);
            $coaCode = $this->coaCodeForMethod((string) $payment->method);
            $byAccount[$coaCode] = Money::add($byAccount[$coaCode] ?? '0.00', $amount, Money::SCALE_MONEY);
        }

        $journalLines = [];

        foreach ($byAccount as $code => $amount) {
            if (Money::compare($amount, '0') > 0) {
                $journalLines[] = [
                    'code' => $code,
                    'debit' => $amount,
                    'memo' => 'penerimaan transaksi digital',
                ];
            }
        }

        $outstanding = Money::sub($sellPrice, $paidTotal, Money::SCALE_MONEY);

        if (Money::compare($outstanding, '0') > 0) {
            $journalLines[] = [
                'code' => self::ACCOUNT_RECEIVABLE,
                'debit' => $outstanding,
                'memo' => 'piutang transaksi digital',
            ];
        }

        $journalLines[] = [
            'code' => self::ACCOUNT_DIGITAL_SALES,
            'credit' => $sellPrice,
            'memo' => 'penjualan digital '.(string) $transaction->doc_no,
        ];

        if (Money::compare($costAmount, '0') > 0) {
            $journalLines[] = [
                'code' => self::ACCOUNT_DIGITAL_COGS,
                'debit' => $costAmount,
                'memo' => 'HPP digital '.(string) $transaction->doc_no,
            ];
            $journalLines[] = [
                'code' => self::ACCOUNT_SUPPLIER_PAYABLE,
                'credit' => $costAmount,
                'memo' => 'konsumsi deposit / utang supplier digital',
            ];
        }

        return $this->journalPoster->post(
            tenantId: $tenantId,
            branchId: (string) $transaction->branch_id,
            entryDate: (string) $transaction->business_date,
            sourceType: 'digital_transaction',
            sourceId: (string) $digitalTx->id,
            description: 'Penjualan Digital '.(string) $transaction->doc_no,
            postedBy: $postedBy,
            lines: $journalLines,
        );
    }

    private function coaCodeForMethod(string $method): string
    {
        return match ($method) {
            'qris', 'ewallet' => self::ACCOUNT_EWALLET,
            'transfer' => self::ACCOUNT_BANK,
            default => self::ACCOUNT_CASH,
        };
    }

    private function resolvePaymentCashAccountId(
        ConnectionInterface $db,
        string $tenantId,
        string $branchId,
        string $method,
        string $fallbackCashAccountId,
    ): string {
        if ($method === 'cash') {
            return $fallbackCashAccountId;
        }

        $kind = $method === 'transfer' ? 'bank' : 'ewallet';

        $matched = $db->table('cash_accounts')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('kind', $kind)
            ->where('is_active', true)
            ->value('id');

        return is_string($matched) && $matched !== '' ? $matched : $fallbackCashAccountId;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function claimIdempotencyKey(ConnectionInterface $db, string $tenantId, string $key): ?array
    {
        try {
            $claimed = $db->selectOne(
                <<<'SQL'
                    INSERT INTO idempotency_keys (id, tenant_id, scope, key, request_hash, created_at, expires_at)
                    VALUES (?, ?, ?, ?, '', now(), now() + interval '24 hours')
                    ON CONFLICT (tenant_id, scope, key) DO NOTHING
                    RETURNING id
                SQL,
                [(string) Str::uuid7(), $tenantId, self::IDEMPOTENCY_SCOPE, $key],
            );
        } catch (UniqueConstraintViolationException) {
            $claimed = null;
        }

        if ($claimed !== null) {
            return null;
        }

        $row = $db->table('idempotency_keys')
            ->where('tenant_id', $tenantId)
            ->where('scope', self::IDEMPOTENCY_SCOPE)
            ->where('key', $key)
            ->first();

        if ($row === null) {
            throw new RuntimeException('Kunci idempotency hilang setelah konflik.');
        }

        $stored = $row->response_body;

        if (! is_string($stored) || $stored === '') {
            throw new DigitalRejectedException(
                'Permintaan dengan kunci idempotency ini sedang diproses.',
                'idempotency_key',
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
    private function storeIdempotentResponse(
        ConnectionInterface $db,
        string $tenantId,
        string $key,
        array $response,
    ): void {
        $db->table('idempotency_keys')
            ->where('tenant_id', $tenantId)
            ->where('scope', self::IDEMPOTENCY_SCOPE)
            ->where('key', $key)
            ->update([
                'status_code' => 201,
                'response_body' => json_encode($response, JSON_THROW_ON_ERROR),
            ]);
    }
}
