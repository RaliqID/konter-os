<?php

namespace App\Modules\Customers\Services;

use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Governance\Services\AuditLogger;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Support\Money;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pengelolaan piutang pelanggan: detail, pelunasan bertahap, aging, dan write-off (G3-4 · spec.md §6.6).
 *
 * Aturan yang dijaga:
 *  - `paid_amount` tidak boleh melebihi `amount` (dijaga CHECK DB + validasi service).
 *  - Setiap pelunasan menambah kas dan mengurangi piutang lewat jurnal double-entry.
 *  - Piutang lunas otomatis mengubah `transactions.payment_status` menjadi `paid`.
 *  - Write-off hanya boleh dilakukan oleh role `owner`, wajib alasan, posting jurnal
 *    Debit 6100 (Beban Operasional) / Kredit 1200 (Piutang Usaha), dan TIDAK PERNAH DELETE baris.
 */
final class ReceivableService
{
    private const ACCOUNT_CASH = '1101';

    private const ACCOUNT_RECEIVABLE = '1200';

    private const ACCOUNT_OPERATIONAL_EXPENSE = '6100';

    public function __construct(
        private readonly JournalPoster $journalPoster,
        private readonly AuditLogger $auditLogger,
        private readonly DocumentNumberService $documentNumbers,
    ) {}

    /**
     * Detail satu piutang beserta nama pelanggan, sisa outstanding, aging bucket,
     * dan riwayat pembayaran di `receivable_payments`.
     *
     * @return array<string, mixed>
     */
    public function find(string $tenantId, string $receivableId): array
    {
        if (! Str::isUuid($receivableId)) {
            throw new ReceivableNotFoundException('Piutang tidak ditemukan.');
        }

        $db = DB::connection(DB::getDefaultConnection());

        $row = $db->table('receivables as r')
            ->leftJoin('customers as c', static function ($join): void {
                $join->on('c.id', '=', 'r.customer_id')
                    ->on('c.tenant_id', '=', 'r.tenant_id');
            })
            ->where('r.tenant_id', $tenantId)
            ->where('r.id', $receivableId)
            ->first([
                'r.id',
                'r.customer_id',
                'r.transaction_id',
                'r.amount',
                'r.paid_amount',
                'r.due_date',
                'r.status',
                'r.created_at',
                'r.updated_at',
                'c.name as customer_name',
            ]);

        if ($row === null) {
            throw new ReceivableNotFoundException('Piutang tidak ditemukan.');
        }

        $payments = $db->table('receivable_payments')
            ->where('tenant_id', $tenantId)
            ->where('receivable_id', $receivableId)
            ->orderByDesc('paid_at')
            ->get([
                'id',
                'cash_account_id',
                'amount',
                'paid_at',
                'journal_entry_id',
            ])
            ->map(static fn (object $payment): array => [
                'id' => (string) $payment->id,
                'cash_account_id' => (string) $payment->cash_account_id,
                'amount' => Money::toScale((string) $payment->amount, Money::SCALE_MONEY),
                'paid_at' => $payment->paid_at,
                'journal_entry_id' => (string) $payment->journal_entry_id,
            ])
            ->all();

        $today = new \DateTimeImmutable(now()->format('Y-m-d'));
        $aging = $this->computeAging($row->due_date === null ? null : (string) $row->due_date, $today);
        $status = (string) $row->status;
        $outstanding = $status === 'written_off'
            ? '0.00'
            : Money::sub((string) $row->amount, (string) $row->paid_amount, Money::SCALE_MONEY);

        return [
            'id' => (string) $row->id,
            'customer_id' => (string) $row->customer_id,
            'customer_name' => $row->customer_name,
            'transaction_id' => $row->transaction_id,
            'amount' => Money::toScale((string) $row->amount, Money::SCALE_MONEY),
            'paid_amount' => Money::toScale((string) $row->paid_amount, Money::SCALE_MONEY),
            'outstanding' => $outstanding,
            'due_date' => $row->due_date,
            'status' => $status,
            'overdue_days' => $aging['overdue_days'],
            'bucket' => $aging['bucket'],
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
            'payments' => $payments,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pay(
        string $tenantId,
        string $userId,
        string $receivableId,
        string $amount,
        string $method,
        ?string $cashAccountId = null,
        ?string $reference = null,
    ): array {
        if (! Str::isUuid($receivableId)) {
            throw new ReceivableNotFoundException('Piutang tidak ditemukan.');
        }

        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $tenantId,
            $userId,
            $receivableId,
            $amount,
            $method,
            $cashAccountId,
            $reference,
            $connection,
        ): array {
            DB::connection($connection)->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);
            $db = DB::connection($connection);

            $receivable = $db->table('receivables')
                ->where('tenant_id', $tenantId)
                ->where('id', $receivableId)
                ->lockForUpdate()
                ->first();

            if ($receivable === null) {
                throw new ReceivableNotFoundException('Piutang tidak ditemukan.');
            }

            if ((string) $receivable->status === 'written_off') {
                throw new ReceivableRejectedException('Piutang ini sudah dihapusbukukan (write-off).', 'receivable_id');
            }

            if ((string) $receivable->status === 'paid') {
                throw new ReceivableRejectedException('Piutang ini sudah lunas.', 'receivable_id');
            }

            $paid = Money::toScale($amount, Money::SCALE_MONEY);

            if (Money::compare($paid, '0') <= 0) {
                throw new ReceivableRejectedException('Jumlah pembayaran harus lebih dari nol.', 'amount');
            }

            $outstanding = Money::sub((string) $receivable->amount, (string) $receivable->paid_amount, Money::SCALE_MONEY);

            if (Money::compare($paid, $outstanding) > 0) {
                throw new ReceivableRejectedException(
                    'Pembayaran melebihi sisa piutang (sisa '.Money::formatRupiah($outstanding).').',
                    'amount',
                );
            }

            $cashAccount = $this->resolveCashAccount($db, $tenantId, $userId, $cashAccountId);

            if ($cashAccount === null) {
                throw new ReceivableRejectedException(
                    'Kas tujuan belum tersedia atau ambigu. Buka shift kasir dulu, atau pilih kas secara eksplisit.',
                    'cash_account_id',
                );
            }

            $resolvedCashAccountId = (string) $cashAccount->id;
            $branchId = (string) $cashAccount->branch_id;
            $cashCoaCode = (string) ($db->table('accounts')
                ->where('tenant_id', $tenantId)
                ->where('id', $cashAccount->account_id)
                ->value('code') ?? self::ACCOUNT_CASH);

            $newPaid = Money::add((string) $receivable->paid_amount, $paid, Money::SCALE_MONEY);
            $isSettled = Money::compare($newPaid, (string) $receivable->amount) >= 0;
            $newStatus = $isSettled ? 'paid' : 'partial';
            $businessDate = $this->documentNumbers->businessDate($tenantId);

            // Jurnal diposting terlebih dahulu karena receivable_payments.journal_entry_id NOT NULL.
            $journal = $this->journalPoster->post(
                tenantId: $tenantId,
                branchId: $branchId,
                entryDate: $businessDate,
                sourceType: 'receivable_payment',
                sourceId: $receivableId,
                description: 'Pelunasan piutang '.Money::formatRupiah($paid),
                postedBy: $userId,
                lines: [
                    ['code' => $cashCoaCode !== '' ? $cashCoaCode : self::ACCOUNT_CASH, 'debit' => $paid, 'memo' => 'kas masuk dari pelunasan'],
                    ['code' => self::ACCOUNT_RECEIVABLE, 'credit' => $paid, 'memo' => 'piutang berkurang'],
                ],
            );

            $paymentId = (string) Str::uuid7();

            $shiftId = $this->resolveShiftForCashAccount($db, $tenantId, $userId, $resolvedCashAccountId);

            $db->table('receivable_payments')->insert([
                'id' => $paymentId,
                'tenant_id' => $tenantId,
                'receivable_id' => $receivableId,
                'cash_account_id' => $resolvedCashAccountId,
                'cash_shift_id' => $shiftId,
                'amount' => $paid,
                'paid_at' => now(),
                'journal_entry_id' => $journal['entry_id'],
            ]);

            $db->table('receivables')
                ->where('tenant_id', $tenantId)
                ->where('id', $receivableId)
                ->update([
                    'paid_amount' => $newPaid,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            if ($isSettled && is_string($receivable->transaction_id) && $receivable->transaction_id !== '') {
                $db->table('transactions')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $receivable->transaction_id)
                    ->update(['payment_status' => 'paid', 'updated_at' => now()]);
            }

            $this->auditLogger->record(
                tenantId: $tenantId,
                action: 'receivable.pay',
                resourceType: 'receivable',
                resourceId: $receivableId,
                before: ['paid_amount' => (string) $receivable->paid_amount, 'status' => (string) $receivable->status],
                after: [
                    'payment_id' => $paymentId,
                    'paid_amount' => $newPaid,
                    'status' => $newStatus,
                    'method' => $method,
                    'journal_entry_id' => $journal['entry_id'],
                ],
                branchId: $branchId,
                actorUserId: $userId,
            );

            return [
                'payment_id' => $paymentId,
                'receivable_id' => $receivableId,
                'amount_paid' => $paid,
                'paid_amount_total' => $newPaid,
                'outstanding' => Money::sub((string) $receivable->amount, $newPaid, Money::SCALE_MONEY),
                'status' => $newStatus,
                'journal_entry_id' => $journal['entry_id'],
                'journal_entry_no' => $journal['entry_no'],
                'reference' => $reference,
            ];
        });
    }

    /**
     * Penghapusbuku (write-off) piutang tak tertagih. Hanya role `owner` yang diizinkan.
     * Baris piutang TIDAK pernah dihapus; status berubah menjadi `written_off` dan saldo
     * dibebankan lewat jurnal double-entry (Debit 6100, Kredit 1200).
     *
     * @return array<string, mixed>
     */
    public function writeOff(
        string $tenantId,
        string $userId,
        string $receivableId,
        string $reason,
    ): array {
        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw new ReceivableRejectedException('Alasan write-off wajib diisi.', 'reason');
        }

        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $tenantId,
            $userId,
            $receivableId,
            $trimmedReason,
            $connection,
        ): array {
            DB::connection($connection)->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);
            $db = DB::connection($connection);

            $roles = $db->table('user_role_assignments as a')
                ->join('roles as r', 'r.id', '=', 'a.role_id')
                ->where('a.tenant_id', $tenantId)
                ->where('a.user_id', $userId)
                ->pluck('r.code')
                ->all();

            if (! in_array('owner', $roles, true)) {
                throw new ReceivableForbiddenException('Hanya pemilik (owner) yang boleh melakukan write-off piutang.');
            }

            if (! Str::isUuid($receivableId)) {
                throw new ReceivableNotFoundException('Piutang tidak ditemukan.');
            }

            $receivable = $db->table('receivables')
                ->where('tenant_id', $tenantId)
                ->where('id', $receivableId)
                ->lockForUpdate()
                ->first();

            if ($receivable === null) {
                throw new ReceivableNotFoundException('Piutang tidak ditemukan.');
            }

            $currentStatus = (string) $receivable->status;

            if ($currentStatus === 'written_off') {
                throw new ReceivableRejectedException('Piutang ini sudah dihapusbukukan (write-off).', 'receivable_id');
            }

            if ($currentStatus === 'paid') {
                throw new ReceivableRejectedException('Piutang yang sudah lunas tidak dapat di-write-off.', 'receivable_id');
            }

            $outstanding = Money::sub((string) $receivable->amount, (string) $receivable->paid_amount, Money::SCALE_MONEY);

            if (Money::compare($outstanding, '0') <= 0) {
                throw new ReceivableRejectedException('Sisa piutang sudah nol, tidak dapat di-write-off.', 'receivable_id');
            }

            $branchId = $this->resolveBranchId($db, $tenantId, $userId, $receivable);

            if ($branchId === '') {
                throw new ReceivableRejectedException('Cabang tidak ditemukan untuk posting jurnal write-off.', 'receivable_id');
            }

            $businessDate = $this->documentNumbers->businessDate($tenantId);

            $journal = $this->journalPoster->post(
                tenantId: $tenantId,
                branchId: $branchId,
                entryDate: $businessDate,
                sourceType: 'receivable_write_off',
                sourceId: $receivableId,
                description: 'Write-off piutang '.Money::formatRupiah($outstanding).': '.$trimmedReason,
                postedBy: $userId,
                lines: [
                    ['code' => self::ACCOUNT_OPERATIONAL_EXPENSE, 'debit' => $outstanding, 'memo' => 'beban write-off piutang: '.$trimmedReason],
                    ['code' => self::ACCOUNT_RECEIVABLE, 'credit' => $outstanding, 'memo' => 'penghapusan piutang tak tertagih'],
                ],
            );

            $db->table('receivables')
                ->where('tenant_id', $tenantId)
                ->where('id', $receivableId)
                ->update([
                    'status' => 'written_off',
                    'updated_at' => now(),
                ]);

            $this->auditLogger->record(
                tenantId: $tenantId,
                action: 'receivable.write_off',
                resourceType: 'receivable',
                resourceId: $receivableId,
                before: [
                    'status' => $currentStatus,
                    'paid_amount' => (string) $receivable->paid_amount,
                    'outstanding' => $outstanding,
                ],
                after: [
                    'status' => 'written_off',
                    'written_off_amount' => $outstanding,
                    'reason' => $trimmedReason,
                    'journal_entry_id' => $journal['entry_id'],
                ],
                reason: $trimmedReason,
                branchId: $branchId,
                actorUserId: $userId,
            );

            return [
                'receivable_id' => $receivableId,
                'status' => 'written_off',
                'written_off_amount' => $outstanding,
                'outstanding' => '0.00',
                'reason' => $trimmedReason,
                'journal_entry_id' => $journal['entry_id'],
                'journal_entry_no' => $journal['entry_no'],
            ];
        });
    }

    /**
     * Daftar piutang terbuka + umur piutang (aging) untuk laporan penagihan.
     *
     * @return list<array<string, mixed>>
     */
    public function openReceivables(string $tenantId): array
    {
        $rows = DB::connection(DB::getDefaultConnection())->table('receivables as r')
            ->leftJoin('customers as c', static function ($join): void {
                $join->on('c.id', '=', 'r.customer_id')
                    ->on('c.tenant_id', '=', 'r.tenant_id');
            })
            ->where('r.tenant_id', $tenantId)
            ->whereIn('r.status', ['open', 'partial'])
            ->orderBy('r.due_date')
            ->get([
                'r.id', 'r.customer_id', 'r.transaction_id', 'r.amount', 'r.paid_amount',
                'r.due_date', 'r.status', 'c.name as customer_name',
            ]);

        $today = new \DateTimeImmutable(now()->format('Y-m-d'));

        return $rows->map(function (object $row) use ($today): array {
            $aging = $this->computeAging($row->due_date === null ? null : (string) $row->due_date, $today);

            return [
                'id' => (string) $row->id,
                'customer_id' => (string) $row->customer_id,
                'customer_name' => $row->customer_name,
                'transaction_id' => $row->transaction_id,
                'amount' => Money::toScale((string) $row->amount, Money::SCALE_MONEY),
                'paid_amount' => Money::toScale((string) $row->paid_amount, Money::SCALE_MONEY),
                'outstanding' => Money::sub((string) $row->amount, (string) $row->paid_amount, Money::SCALE_MONEY),
                'due_date' => $row->due_date,
                'status' => (string) $row->status,
                'overdue_days' => $aging['overdue_days'],
                'bucket' => $aging['bucket'],
            ];
        })->all();
    }

    /**
     * @return array{overdue_days: int, bucket: string}
     */
    private function computeAging(?string $dueDate, \DateTimeImmutable $today): array
    {
        $due = $dueDate === null || $dueDate === '' ? null : new \DateTimeImmutable($dueDate);
        $overdueDays = $due === null ? 0 : max(0, (int) $due->diff($today)->format('%r%a'));

        $bucket = $overdueDays === 0
            ? 'current'
            : ($overdueDays <= 30 ? '1-30' : ($overdueDays <= 60 ? '31-60' : '60+'));

        return [
            'overdue_days' => $overdueDays,
            'bucket' => $bucket,
        ];
    }

    /**
     * Kas tujuan pembayaran piutang.
     *
     * Urutan yang benar: kas eksplisit → kas laci dari shift terbuka milik pelaku →
     * satu-satunya laci aktif. Laci TIDAK boleh ditebak kalau ada lebih dari satu,
     * karena uang pelanggan akan tercatat di kas yang salah.
     */
    /**
     * Shift yang menanggung uang ini: shift terbuka pelaku pada kas tersebut,
     * atau satu-satunya shift terbuka pada kas itu. Kalau ambigu, tidak ditempelkan
     * ke shift mana pun — lebih baik tidak dihitung daripada salah orang.
     */
    private function resolveShiftForCashAccount(
        ConnectionInterface $db,
        string $tenantId,
        string $userId,
        string $cashAccountId,
    ): ?string {
        $own = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('opened_by', $userId)
            ->where('cash_account_id', $cashAccountId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        if ($own !== null) {
            return (string) $own->id;
        }

        $open = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('cash_account_id', $cashAccountId)
            ->where('status', 'open')
            ->limit(2)
            ->get();

        return $open->count() === 1 ? (string) $open->first()->id : null;
    }

    private function resolveCashAccount(
        ConnectionInterface $db,
        string $tenantId,
        string $userId,
        ?string $cashAccountId,
    ): ?object {
        if ($cashAccountId !== null && $cashAccountId !== '') {
            return $db->table('cash_accounts')
                ->where('tenant_id', $tenantId)
                ->where('id', $cashAccountId)
                ->where('is_active', true)
                ->first();
        }

        $shift = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('opened_by', $userId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        if ($shift !== null) {
            return $db->table('cash_accounts')
                ->where('tenant_id', $tenantId)
                ->where('id', (string) $shift->cash_account_id)
                ->first();
        }

        $tills = $db->table('cash_accounts')
            ->where('tenant_id', $tenantId)
            ->where('kind', 'till')
            ->where('is_active', true)
            ->limit(2)
            ->get();

        return $tills->count() === 1 ? $tills->first() : null;
    }

    private function resolveBranchId(
        ConnectionInterface $db,
        string $tenantId,
        string $userId,
        object $receivable,
    ): string {
        if (is_string($receivable->transaction_id) && $receivable->transaction_id !== '') {
            $txBranch = (string) $db->table('transactions')
                ->where('tenant_id', $tenantId)
                ->where('id', $receivable->transaction_id)
                ->value('branch_id');

            if ($txBranch !== '') {
                return $txBranch;
            }
        }

        $userBranch = (string) $db->table('users')
            ->where('tenant_id', $tenantId)
            ->where('id', $userId)
            ->value('default_branch_id');

        if ($userBranch !== '') {
            return $userBranch;
        }

        return (string) $db->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->value('id');
    }
}
