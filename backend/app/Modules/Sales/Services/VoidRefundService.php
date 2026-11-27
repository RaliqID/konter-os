<?php

namespace App\Modules\Sales\Services;

use App\Modules\Governance\Services\AuditLogger;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Modules\Sales\Exceptions\SaleForbiddenException;
use App\Modules\Sales\Exceptions\SaleNotFoundException;
use App\Modules\Sales\Exceptions\SaleRejectedException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reversal penjualan atomik (G3-5 · spec.md §6.3/§6.16 · D-008, D-019 · permissions.md §C/§D).
 *
 * Aturan inti:
 *  - Transaksi `confirmed`/`completed` TIDAK PERNAH berubah menjadi `voided` dan TIDAK
 *    PERNAH dihapus/diedit nilai uangnya. Pembatalan = dokumen transaksi reversal baru
 *    dengan `reverses_transaction_id` menunjuk ke transaksi asli.
 *  - Pengembalian stok hanya melalui baris `stock_movements` baru (`reason = 'return_in'`)
 *    dan pembaruan `product_stock` dengan penguncian deterministik `product_id ASC`.
 *  - Jurnal pembalik (`journal_entries` dengan `reverses_entry_id`) membalik seluruh
 *    baris debit/kredit jurnal asli dalam transaksi DB yang sama.
 *  - Ambang D-019 & permissions.md §C/§D:
 *      * <= Rp50.000 DAN <= 15 menit DAN shift masih terbuka => tanpa approval
 *      * > Rp50.000 s.d. Rp500.000 (<= 15 menit & shift terbuka) => approval manager/owner
 *      * > Rp500.000 ATAU > 15 menit ATAU shift sudah ditutup => approval owner
 *      * > 7 hari bisnis => batas keras, ditolak sistem (403)
 *  - Separation of duties mutlak: `creator != approver` (pembuat transaksi dan pengaju
 *    void tidak boleh menjadi approver).
 */
final class VoidRefundService
{
    private const IDEMPOTENCY_SCOPE = 'sale_void';

    private const AUTO_LIMIT = '50000.00';

    private const MANAGER_LIMIT = '500000.00';

    private const WINDOW_SECONDS = 900; // 15 menit

    private const HARD_LIMIT_DAYS = 7;

    private const MIN_REASON_LENGTH = 5;

    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{reason: string, approver_user_id?: string|null, note?: string|null, device_id?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function reverseSale(
        string $saleId,
        array $payload,
        string $tenantId,
        string $actorUserId,
        ?string $idempotencyKey = null,
    ): array {
        if (! Str::isUuid($saleId)) {
            throw new SaleNotFoundException('Transaksi tidak ditemukan.');
        }

        $reason = trim((string) $payload['reason']);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw new SaleRejectedException(
                'Alasan pembatalan/reversal minimal 5 karakter.',
                'reason',
            );
        }

        $approverUserId = isset($payload['approver_user_id']) && $payload['approver_user_id'] !== ''
            ? (string) $payload['approver_user_id']
            : null;
        $note = isset($payload['note']) && trim((string) $payload['note']) !== ''
            ? trim((string) $payload['note'])
            : null;
        $deviceId = isset($payload['device_id']) && trim((string) $payload['device_id']) !== ''
            ? trim((string) $payload['device_id'])
            : null;

        $requestHash = hash('sha256', implode('|', [
            $saleId,
            $reason,
            $approverUserId ?? '',
            $note ?? '',
            $deviceId ?? '',
        ]));

        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $saleId,
            $reason,
            $approverUserId,
            $note,
            $deviceId,
            $requestHash,
            $tenantId,
            $actorUserId,
            $idempotencyKey,
            $connection,
        ): array {
            $db = DB::connection($connection);
            $db->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $existing = $this->claimIdempotencyKey($db, $tenantId, $idempotencyKey, $requestHash);

                if ($existing !== null) {
                    return $existing;
                }
            }

            $response = $this->performReversal(
                db: $db,
                saleId: $saleId,
                tenantId: $tenantId,
                actorUserId: $actorUserId,
                reason: $reason,
                approverUserId: $approverUserId,
                note: $note,
                deviceId: $deviceId,
            );

            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $this->storeIdempotentResponse($db, $tenantId, $idempotencyKey, $response);
            }

            return $response;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    private function claimIdempotencyKey(
        ConnectionInterface $db,
        string $tenantId,
        string $key,
        string $requestHash,
    ): ?array {
        try {
            $claimed = $db->selectOne(
                <<<'SQL'
                    INSERT INTO idempotency_keys (id, tenant_id, scope, key, request_hash, created_at, expires_at)
                    VALUES (?, ?, ?, ?, ?, now(), now() + interval '24 hours')
                    ON CONFLICT (tenant_id, scope, key) DO NOTHING
                    RETURNING id
                SQL,
                [(string) Str::uuid7(), $tenantId, self::IDEMPOTENCY_SCOPE, $key, $requestHash],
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
            throw new RuntimeException('Kunci idempotency reversal hilang setelah konflik.');
        }

        if ((string) $row->request_hash !== '' && (string) $row->request_hash !== $requestHash) {
            throw new SaleRejectedException(
                'Kunci idempotency sudah digunakan untuk permintaan reversal lain.',
                'idempotency_key',
            );
        }

        $stored = $row->response_body;

        if (! is_string($stored) || $stored === '') {
            throw new SaleRejectedException(
                'Permintaan reversal dengan kunci idempotency ini sedang diproses.',
                'sale_id',
            );
        }

        $decoded = json_decode($stored, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Respons idempotency reversal tersimpan rusak.');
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
                'status_code' => 200,
                'response_body' => json_encode($response, JSON_THROW_ON_ERROR),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function performReversal(
        ConnectionInterface $db,
        string $saleId,
        string $tenantId,
        string $actorUserId,
        string $reason,
        ?string $approverUserId,
        ?string $note,
        ?string $deviceId,
    ): array {
        $original = $db->table('transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $saleId)
            ->lockForUpdate()
            ->first();

        if ($original === null) {
            throw new SaleNotFoundException('Transaksi tidak ditemukan.');
        }

        $branchId = (string) $original->branch_id;
        $actorRoles = $this->userRolesForBranch($db, $tenantId, $actorUserId, $branchId);

        if (! $this->hasAnyRole($actorRoles, ['owner', 'manager', 'kasir'])) {
            throw new SaleForbiddenException('Peran pengguna tidak diizinkan membatalkan atau me-reversal transaksi.');
        }

        if ($original->reverses_transaction_id !== null) {
            throw new SaleRejectedException('Dokumen reversal tidak dapat di-reversal ulang.', 'sale_id');
        }

        $lifecycle = (string) $original->lifecycle;

        if ($lifecycle === 'voided') {
            throw new SaleRejectedException('Transaksi draft ini sudah dibatalkan sebelumnya.', 'sale_id');
        }

        if ((string) $original->reversal_status === 'reversed') {
            throw new SaleRejectedException('Transaksi ini sudah pernah di-reversal.', 'sale_id');
        }

        $alreadyReversed = $db->table('transactions')
            ->where('tenant_id', $tenantId)
            ->where('reverses_transaction_id', $saleId)
            ->exists();

        if ($alreadyReversed) {
            throw new SaleRejectedException('Transaksi ini sudah memiliki dokumen reversal.', 'sale_id');
        }

        if ($lifecycle !== 'confirmed' && $lifecycle !== 'completed') {
            throw new SaleRejectedException(
                'Hanya transaksi terkonfirmasi yang dapat dibatalkan dengan mekanisme reversal.',
                'sale_id',
            );
        }

        $businessDate = $this->documentNumbers->businessDate($tenantId);
        $businessDaysAge = $this->businessDaysBetween((string) $original->business_date, $businessDate);

        if ($businessDaysAge > self::HARD_LIMIT_DAYS) {
            throw new SaleForbiddenException(
                'Transaksi melewati batas keras 7 hari bisnis. Reversal tidak diizinkan sistem; lakukan koreksi jurnal manual oleh pemilik.',
            );
        }

        $total = Money::toScale((string) $original->total, Money::SCALE_MONEY);
        $confirmedTimestamp = $this->parseTimestamp((string) ($original->confirmed_at ?? $original->created_at));
        $elapsedSeconds = max(0, CarbonImmutable::now()->getTimestamp() - $confirmedTimestamp);
        $isWithinWindow = $elapsedSeconds <= self::WINDOW_SECONDS;

        $originalShift = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('id', (string) $original->shift_id)
            ->first();
        $isShiftOpen = $originalShift !== null && (string) $originalShift->status === 'open';

        $requiredRole = $this->determineRequiredApprovalRole($total, $isWithinWindow, $isShiftOpen);
        $approvalRequestId = null;

        if ($requiredRole !== null || $approverUserId !== null) {
            $approvalRequestId = $this->enforceApprovalAndSoD(
                db: $db,
                tenantId: $tenantId,
                branchId: $branchId,
                original: $original,
                actorUserId: $actorUserId,
                approverUserId: $approverUserId,
                requiredRole: $requiredRole ?? 'manager',
                total: $total,
                isWithinWindow: $isWithinWindow,
                isShiftOpen: $isShiftOpen,
                reason: $reason,
                note: $note,
                deviceId: $deviceId,
            );
        }

        $receivable = $db->table('receivables')
            ->where('tenant_id', $tenantId)
            ->where('transaction_id', $saleId)
            ->lockForUpdate()
            ->first();

        if ($receivable !== null) {
            $hasSubsequentArPayment = $db->table('receivable_payments')
                ->where('tenant_id', $tenantId)
                ->where('receivable_id', (string) $receivable->id)
                ->exists();

            if ($hasSubsequentArPayment || (string) $receivable->status === 'written_off') {
                throw new SaleRejectedException(
                    'Transaksi memiliki piutang yang sudah dibayar sebagian/lunas atau sudah di-write-off sehingga tidak dapat di-reversal langsung.',
                    'sale_id',
                );
            }
        }

        $items = $db->table('transaction_items')
            ->where('tenant_id', $tenantId)
            ->where('transaction_id', $saleId)
            ->get();

        $reversalShiftId = $this->resolveReversalShiftId($db, $tenantId, $branchId, $actorUserId, (string) $original->shift_id);
        $reversalId = (string) Str::uuid7();
        $reversalDocNo = $this->documentNumbers->next($tenantId, $branchId, 'REV', $businessDate);

        // Baris transaksi asli TETAP `confirmed` (D-008: confirmed -> voided dilarang).
        // Satu-satunya penanda pada baris asli adalah sumbu `reversal_status = 'reversed'`.
        $db->table('transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $saleId)
            ->update([
                'reversal_status' => 'reversed',
                'updated_at' => now(),
            ]);

        $db->table('transactions')->insert([
            'id' => $reversalId,
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'doc_no' => $reversalDocNo,
            'shift_id' => $reversalShiftId,
            'customer_id' => $original->customer_id,
            'cashier_id' => $actorUserId,
            'lifecycle' => 'confirmed',
            'payment_status' => 'paid',
            'fulfillment' => (string) $original->fulfillment,
            'reversal_status' => 'none',
            'subtotal' => Money::toScale((string) $original->subtotal, Money::SCALE_MONEY),
            'discount_total' => Money::toScale((string) $original->discount_total, Money::SCALE_MONEY),
            'tax_scheme' => (string) $original->tax_scheme,
            'tax_rate' => (string) $original->tax_rate,
            'tax_base' => Money::toScale((string) $original->tax_base, Money::SCALE_MONEY),
            'tax_amount' => Money::toScale((string) $original->tax_amount, Money::SCALE_MONEY),
            'dpp_ratio' => (string) $original->dpp_ratio,
            'total' => Money::mul($total, '-1', Money::SCALE_MONEY),
            'rounding_adjustment' => Money::mul(
                Money::toScale((string) $original->rounding_adjustment, Money::SCALE_MONEY),
                '-1',
                Money::SCALE_MONEY,
            ),
            'business_date' => $businessDate,
            'confirmed_at' => now(),
            'reverses_transaction_id' => $saleId,
            'void_reason' => $reason,
        ]);

        $restoredItems = $this->restoreStockAndCopyItems(
            db: $db,
            tenantId: $tenantId,
            branchId: $branchId,
            reversalId: $reversalId,
            actorUserId: $actorUserId,
            businessDate: $businessDate,
            items: $items->all(),
        );

        if ($receivable !== null) {
            $db->table('receivables')
                ->where('tenant_id', $tenantId)
                ->where('id', (string) $receivable->id)
                ->update([
                    'status' => 'written_off',
                    'updated_at' => now(),
                ]);
        }

        $journal = $this->postReversalJournal(
            db: $db,
            tenantId: $tenantId,
            branchId: $branchId,
            businessDate: $businessDate,
            originalTransactionId: $saleId,
            originalDocNo: (string) $original->doc_no,
            reversalTransactionId: $reversalId,
            reversalDocNo: $reversalDocNo,
            actorUserId: $actorUserId,
            reason: $reason,
        );

        $this->auditLogger->record(
            tenantId: $tenantId,
            action: 'sale.refund',
            resourceType: 'transaction',
            resourceId: $saleId,
            before: [
                'lifecycle' => $lifecycle,
                'reversal_status' => (string) $original->reversal_status,
                'total' => $total,
            ],
            after: [
                'lifecycle' => $lifecycle,
                'reversal_status' => 'reversed',
                'reversal_transaction_id' => $reversalId,
                'reversal_doc_no' => $reversalDocNo,
                'reverses_transaction_id' => $saleId,
                'total_reversed' => $total,
                'approval_request_id' => $approvalRequestId,
                'required_approval_role' => $requiredRole,
                'approved_by' => $approverUserId,
                'outside_15m_window' => ! $isWithinWindow,
                'shift_closed' => ! $isShiftOpen,
                'device_id' => $deviceId,
                'note' => $note,
                'journal_entry_id' => $journal['entry_id'],
            ],
            reason: $reason,
            branchId: $branchId,
            actorUserId: $actorUserId,
        );

        return [
            'reversal_transaction_id' => $reversalId,
            'reversal_doc_no' => $reversalDocNo,
            'original_transaction_id' => $saleId,
            'original_doc_no' => (string) $original->doc_no,
            'original_lifecycle' => $lifecycle,
            'original_reversal_status' => 'reversed',
            'reverses_transaction_id' => $saleId,
            'business_date' => $businessDate,
            'total_reversed' => $total,
            'reason' => $reason,
            'approval_required' => $requiredRole !== null,
            'required_approval_role' => $requiredRole,
            'approval_request_id' => $approvalRequestId,
            'approved_by' => $approverUserId,
            'journal_entry_id' => $journal['entry_id'],
            'journal_entry_no' => $journal['entry_no'],
            'restored_items' => $restoredItems,
            'idempotent_replay' => false,
        ];
    }

    private function determineRequiredApprovalRole(string $total, bool $isWithinWindow, bool $isShiftOpen): ?string
    {
        if (Money::compare($total, self::MANAGER_LIMIT) > 0 || ! $isWithinWindow || ! $isShiftOpen) {
            return 'owner';
        }

        if (Money::compare($total, self::AUTO_LIMIT) > 0) {
            return 'manager';
        }

        return null;
    }

    private function enforceApprovalAndSoD(
        ConnectionInterface $db,
        string $tenantId,
        string $branchId,
        object $original,
        string $actorUserId,
        ?string $approverUserId,
        string $requiredRole,
        string $total,
        bool $isWithinWindow,
        bool $isShiftOpen,
        string $reason,
        ?string $note,
        ?string $deviceId,
    ): string {
        if ($approverUserId === null || $approverUserId === '') {
            $why = ! $isWithinWindow
                ? 'melewati batas waktu 15 menit'
                : (! $isShiftOpen
                    ? 'shift transaksi sudah ditutup'
                    : 'melewati batas nominal '.Money::formatRupiah($requiredRole === 'owner' ? self::MANAGER_LIMIT : self::AUTO_LIMIT));

            throw new SaleRejectedException(
                "Reversal {$why} dan wajib disetujui oleh {$requiredRole} (isikan approver_user_id).",
                'approver_user_id',
            );
        }

        if ($approverUserId === $actorUserId) {
            throw new SaleRejectedException(
                'Pengaju void/reversal tidak boleh menyetujui permintaannya sendiri (creator != approver).',
                'approver_user_id',
            );
        }

        if ($approverUserId === (string) $original->cashier_id) {
            throw new SaleRejectedException(
                'Pembuat transaksi asli tidak boleh menyetujui void/reversal transaksinya sendiri (creator != approver).',
                'approver_user_id',
            );
        }

        $approver = $db->table('users')
            ->where('tenant_id', $tenantId)
            ->where('id', $approverUserId)
            ->where('status', 'active')
            ->first();

        if ($approver === null) {
            throw new SaleRejectedException('Penyetuju (approver) tidak ditemukan atau tidak aktif.', 'approver_user_id');
        }

        $approverRoles = $this->userRolesForBranch($db, $tenantId, $approverUserId, $branchId);

        if ($requiredRole === 'owner' && ! in_array('owner', $approverRoles, true)) {
            throw new SaleRejectedException(
                'Reversal ini (> Rp500.000, di luar window 15 menit, atau shift sudah ditutup) wajib disetujui oleh owner.',
                'approver_user_id',
            );
        }

        if ($requiredRole === 'manager' && ! $this->hasAnyRole($approverRoles, ['manager', 'owner'])) {
            throw new SaleRejectedException(
                'Reversal ini (> Rp50.000 s.d. Rp500.000) wajib disetujui oleh manager atau owner.',
                'approver_user_id',
            );
        }

        $approvalRequestId = (string) Str::uuid7();

        $db->table('approval_requests')->insert([
            'id' => $approvalRequestId,
            'tenant_id' => $tenantId,
            'requested_by' => $actorUserId,
            'action' => 'sale.refund',
            'target_type' => 'transaction',
            'target_id' => (string) $original->id,
            'payload' => json_encode([
                'total' => $total,
                'required_role' => $requiredRole,
                'within_15m_window' => $isWithinWindow,
                'shift_open' => $isShiftOpen,
                'note' => $note,
                'device_id' => $deviceId,
            ], JSON_THROW_ON_ERROR),
            'status' => 'approved',
            'decided_by' => $approverUserId,
            'decided_at' => now(),
            'reason' => $reason,
        ]);

        return $approvalRequestId;
    }

    /**
     * @param  list<object>  $items
     * @return list<array{product_id: string|null, kind: string, qty_restored: string, unit_cost: string}>
     */
    private function restoreStockAndCopyItems(
        ConnectionInterface $db,
        string $tenantId,
        string $branchId,
        string $reversalId,
        string $actorUserId,
        string $businessDate,
        array $items,
    ): array {
        $goodsIds = [];

        foreach ($items as $item) {
            if ((string) $item->kind === 'goods' && is_string($item->product_id) && $item->product_id !== '') {
                $goodsIds[] = $item->product_id;
            }
        }

        $goodsIds = array_values(array_unique($goodsIds));
        sort($goodsIds, SORT_STRING);

        if ($goodsIds !== []) {
            $placeholders = implode(',', array_fill(0, count($goodsIds), '?'));
            $db->select(
                "SELECT product_id FROM product_stock
                  WHERE tenant_id = ? AND branch_id = ? AND product_id IN ({$placeholders})
                  ORDER BY product_id ASC
                  FOR UPDATE",
                array_merge([$tenantId, $branchId], $goodsIds),
            );
        }

        $restored = [];

        foreach ($items as $item) {
            $qty = Money::toScale((string) $item->qty, Money::SCALE_QTY);
            $unitCost = Money::toScale((string) $item->unit_cost, Money::SCALE_COST);

            $db->table('transaction_items')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'transaction_id' => $reversalId,
                'product_id' => $item->product_id,
                'kind' => (string) $item->kind,
                'qty' => $qty,
                'unit_price' => Money::toScale((string) $item->unit_price, Money::SCALE_MONEY),
                'unit_cost' => $unitCost,
                'line_discount' => Money::toScale((string) $item->line_discount, Money::SCALE_MONEY),
                'line_total' => Money::toScale((string) $item->line_total, Money::SCALE_MONEY),
                'digital_transaction_id' => $item->digital_transaction_id,
            ]);

            if ((string) $item->kind !== 'goods' || ! is_string($item->product_id) || $item->product_id === '') {
                continue;
            }

            $updated = $db->table('product_stock')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('product_id', $item->product_id)
                ->update([
                    'qty_on_hand' => DB::raw('qty_on_hand + '.$qty),
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                $db->table('product_stock')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'product_id' => $item->product_id,
                    'qty_on_hand' => $qty,
                    'avg_cost' => $unitCost,
                    'updated_at' => now(),
                ]);
            }

            // stock_movements bersifat append-only: tambahkan baris return_in baru, jangan update baris lama.
            $db->table('stock_movements')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'product_id' => $item->product_id,
                'lot_id' => null,
                'qty_change' => $qty,
                'unit_cost' => $unitCost,
                'reason' => 'return_in',
                'ref_type' => 'transaction',
                'ref_id' => $reversalId,
                'business_date' => $businessDate,
                'occurred_at' => now(),
                'created_by' => $actorUserId,
            ]);

            $restored[] = [
                'product_id' => $item->product_id,
                'kind' => (string) $item->kind,
                'qty_restored' => $qty,
                'unit_cost' => $unitCost,
            ];
        }

        return $restored;
    }

    /**
     * @return array{entry_id: string, entry_no: int}
     */
    private function postReversalJournal(
        ConnectionInterface $db,
        string $tenantId,
        string $branchId,
        string $businessDate,
        string $originalTransactionId,
        string $originalDocNo,
        string $reversalTransactionId,
        string $reversalDocNo,
        string $actorUserId,
        string $reason,
    ): array {
        $originalEntry = $db->table('journal_entries')
            ->where('tenant_id', $tenantId)
            ->where('source_type', 'sale')
            ->where('source_id', $originalTransactionId)
            ->orderByDesc('entry_no')
            ->first();

        if ($originalEntry === null) {
            throw new RuntimeException("Jurnal asli untuk transaksi {$originalTransactionId} tidak ditemukan.");
        }

        $originalLines = $db->table('journal_lines')
            ->where('tenant_id', $tenantId)
            ->where('entry_id', (string) $originalEntry->id)
            ->orderBy('line_no')
            ->get();

        if ($originalLines->count() < 2) {
            throw new RuntimeException("Baris jurnal asli untuk transaksi {$originalTransactionId} tidak lengkap.");
        }

        $debitTotal = '0.00';
        $creditTotal = '0.00';
        $reversedLines = [];

        foreach ($originalLines as $line) {
            $newDebit = Money::toScale((string) $line->credit, Money::SCALE_MONEY);
            $newCredit = Money::toScale((string) $line->debit, Money::SCALE_MONEY);

            $debitTotal = Money::add($debitTotal, $newDebit);
            $creditTotal = Money::add($creditTotal, $newCredit);

            $reversedLines[] = [
                'account_id' => (string) $line->account_id,
                'debit' => $newDebit,
                'credit' => $newCredit,
                'memo' => 'reversal: '.((string) ($line->memo ?? $originalDocNo)),
            ];
        }

        if (Money::compare($debitTotal, $creditTotal) !== 0) {
            throw new RuntimeException("Jurnal reversal tidak balance: debit={$debitTotal} credit={$creditTotal}.");
        }

        $entryId = (string) Str::uuid7();
        $entryNo = $this->documentNumbers->nextSequence($tenantId, $branchId, 'JE');

        $db->table('journal_entries')->insert([
            'id' => $entryId,
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'entry_no' => $entryNo,
            'entry_date' => $businessDate,
            'source_type' => 'sale_reversal',
            'source_id' => $reversalTransactionId,
            'description' => "Reversal {$originalDocNo} ({$reversalDocNo}): {$reason}",
            'reverses_entry_id' => (string) $originalEntry->id,
            'posted_at' => now(),
            'posted_by' => $actorUserId,
        ]);

        foreach ($reversedLines as $index => $line) {
            $db->table('journal_lines')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'entry_id' => $entryId,
                'line_no' => $index + 1,
                'account_id' => $line['account_id'],
                'debit' => $line['debit'],
                'credit' => $line['credit'],
                'memo' => $line['memo'],
            ]);

            $delta = Money::sub($line['debit'], $line['credit'], Money::SCALE_MONEY);

            $db->statement(
                <<<'SQL'
                    INSERT INTO account_balances (tenant_id, account_id, balance, updated_at)
                    VALUES (?, ?, ?, now())
                    ON CONFLICT (tenant_id, account_id)
                    DO UPDATE SET balance = account_balances.balance + EXCLUDED.balance, updated_at = now()
                SQL,
                [$tenantId, $line['account_id'], $delta],
            );
        }

        return ['entry_id' => $entryId, 'entry_no' => $entryNo];
    }

    private function resolveReversalShiftId(
        ConnectionInterface $db,
        string $tenantId,
        string $branchId,
        string $actorUserId,
        string $originalShiftId,
    ): string {
        $openShiftId = (string) $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('opened_by', $actorUserId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->value('id');

        return $openShiftId !== '' ? $openShiftId : $originalShiftId;
    }

    /**
     * @return list<string>
     */
    private function userRolesForBranch(
        ConnectionInterface $db,
        string $tenantId,
        string $userId,
        string $branchId,
    ): array {
        return $db->table('user_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->where(static function ($query) use ($branchId): void {
                $query->whereNull('a.branch_id')
                    ->orWhere('a.branch_id', $branchId);
            })
            ->pluck('r.code')
            ->map(static fn (mixed $code): string => (string) $code)
            ->all();
    }

    /**
     * @param  list<string>  $userRoles
     * @param  list<string>  $allowedRoles
     */
    private function hasAnyRole(array $userRoles, array $allowedRoles): bool
    {
        foreach ($allowedRoles as $role) {
            if (in_array($role, $userRoles, true)) {
                return true;
            }
        }

        return false;
    }

    private function businessDaysBetween(string $fromDate, string $toDate): int
    {
        $from = new DateTimeImmutable($fromDate);
        $to = new DateTimeImmutable($toDate);

        return (int) $from->diff($to)->format('%r%a');
    }

    private function parseTimestamp(string $value): int
    {
        return CarbonImmutable::parse($value)->getTimestamp();
    }
}
