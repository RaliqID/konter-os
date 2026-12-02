<?php

namespace App\Modules\Sales\Services;

use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Governance\Services\AuditLogger;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Modules\Sales\Exceptions\ShiftRejectedException;
use App\Support\Money;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shift kasir: buka laci, tutup laci, rekonsiliasi selisih (D-010 · spec.md §6.8).
 *
 * Kenapa ini inti produk: tanpa atribusi kas per shift, "uang siapa yang kurang"
 * tidak bisa dijawab, dan klaim nilai utama KONTER OS (kas bisa
 * dipertanggungjawabkan) jadi kosong.
 *
 * Aturan yang ditegakkan:
 *  - Satu shift terbuka per (tenant, cabang, kasir) — dijaga partial unique index.
 *  - Tutup shift wajib menyertakan uang fisik yang dihitung.
 *  - Selisih ≠ 0 wajib alasan; melewati ambang butuh approver ber-role manager/owner
 *    yang BUKAN kasir penutup (separation of duties, permissions.md §E7).
 *  - Selisih di-posting ke akun COA sendiri (5400 kurang / 4900 lebih) supaya
 *    laporan laba tidak diam-diam menyerap kebocoran kas.
 */
final class ShiftService
{
    private const ACCOUNT_TILL = '1101';

    private const ACCOUNT_SHORTAGE = '5400';

    private const ACCOUNT_SURPLUS = '4900';

    /** Ambang approval (D-019 · spec.md §6.16). */
    private const MANAGER_THRESHOLD = '10000.00';

    private const OWNER_THRESHOLD = '100000.00';

    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
        private readonly JournalPoster $journalPoster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function openShift(
        string $tenantId,
        string $userId,
        string $openingFloat,
        ?string $branchId = null,
        ?string $cashAccountId = null,
    ): array {
        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $tenantId,
            $userId,
            $openingFloat,
            $branchId,
            $cashAccountId,
            $connection,
        ): array {
            DB::connection($connection)->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);
            $db = DB::connection($connection);

            $existing = $db->table('cash_shifts')
                ->where('tenant_id', $tenantId)
                ->where('opened_by', $userId)
                ->where('status', 'open')
                ->first();

            if ($existing !== null) {
                throw new ShiftRejectedException(
                    'Masih ada shift terbuka untuk pengguna ini. Tutup shift dulu sebelum membuka yang baru.',
                );
            }

            $branchId = $branchId ?? (string) $db->table('users')->where('id', $userId)->value('default_branch_id');

            if ($branchId === '') {
                throw new ShiftRejectedException('Cabang kasir belum ditentukan.', 'branch_id');
            }

            $cashAccountId = $cashAccountId ?? $this->resolveDefaultTill($db, $tenantId, $branchId);

            if ($cashAccountId === '') {
                throw new ShiftRejectedException(
                    'Kas laci (till) untuk cabang ini belum dibuat. Buat kas laci dulu di pengaturan keuangan.',
                    'cash_account_id',
                );
            }

            // Satu laci fisik hanya boleh punya satu shift terbuka (siapa pun
            // pembukanya). Dicek di sini supaya pengguna dapat pesan yang jelas,
            // bukan error constraint SQL. Constraint tetap jadi lapis kedua.
            $openOnTill = $db->table('cash_shifts')
                ->where('tenant_id', $tenantId)
                ->where('cash_account_id', $cashAccountId)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($openOnTill !== null) {
                throw $this->tillOccupied($db, $tenantId, $cashAccountId);
            }

            $float = Money::toScale($openingFloat, Money::SCALE_MONEY);

            if (Money::isNegative($float)) {
                throw new ShiftRejectedException('Uang awal laci tidak boleh negatif.', 'opening_float');
            }

            $businessDate = $this->documentNumbers->businessDate($tenantId);
            $shiftId = (string) Str::uuid7();

            try {
                $db->table('cash_shifts')->insert([
                    'id' => $shiftId,
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'cash_account_id' => $cashAccountId,
                    'opened_by' => $userId,
                    'opened_at' => now(),
                    'opening_float' => $float,
                    'business_date' => $businessDate,
                    'status' => 'open',
                ]);
            } catch (QueryException $exception) {
                // Balapan antara cek dan insert: laci terisi shift lain lebih dulu.
                if ($this->isOpenShiftUniqueViolation($exception)) {
                    throw $this->tillOccupied($db, $tenantId, $cashAccountId);
                }

                throw $exception;
            }

            $this->auditLogger->record(
                tenantId: $tenantId,
                action: 'shift.open',
                resourceType: 'cash_shift',
                resourceId: $shiftId,
                after: ['opening_float' => $float, 'business_date' => $businessDate],
                branchId: $branchId,
                actorUserId: $userId,
            );

            return [
                'id' => $shiftId,
                'branch_id' => $branchId,
                'cash_account_id' => $cashAccountId,
                'opening_float' => $float,
                'business_date' => $businessDate,
                'status' => 'open',
                'expected_cash' => $float,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function closeShift(
        string $tenantId,
        string $userId,
        string $shiftId,
        string $cashCounted,
        ?string $varianceReason = null,
        ?string $approverUserId = null,
    ): array {
        $connection = DB::getDefaultConnection();

        return DB::connection($connection)->transaction(function () use (
            $tenantId,
            $userId,
            $shiftId,
            $cashCounted,
            $varianceReason,
            $approverUserId,
            $connection,
        ): array {
            DB::connection($connection)->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);
            $db = DB::connection($connection);

            $shift = $db->table('cash_shifts')
                ->where('tenant_id', $tenantId)
                ->where('id', $shiftId)
                ->lockForUpdate()
                ->first();

            if ($shift === null) {
                throw new ShiftRejectedException('Shift tidak ditemukan.', 'shift_id');
            }

            if ((string) $shift->status !== 'open') {
                throw new ShiftRejectedException('Shift ini sudah ditutup.', 'shift_id');
            }

            if ((string) $shift->opened_by !== $userId) {
                // Kasir hanya boleh menutup shiftnya sendiri (permissions.md §E3).
                throw new ShiftRejectedException('Hanya kasir yang membuka shift ini yang boleh menutupnya.', 'shift_id');
            }

            $expected = $this->expectedCash($tenantId, $shiftId, (string) $shift->opening_float);
            $counted = Money::toScale($cashCounted, Money::SCALE_MONEY);

            if (Money::isNegative($counted)) {
                throw new ShiftRejectedException('Uang fisik yang dihitung tidak boleh negatif.', 'cash_counted');
            }

            $variance = Money::sub($counted, $expected, Money::SCALE_MONEY);
            $hasVariance = ! Money::isZero($variance);

            if ($hasVariance && ($varianceReason === null || trim($varianceReason) === '')) {
                throw new ShiftRejectedException(
                    'Selisih kas '.Money::formatRupiah($variance).' wajib disertai penjelasan.',
                    'variance_reason',
                );
            }

            $approvedBy = null;

            if ($hasVariance) {
                $approvedBy = $this->resolveApprover(
                    tenantId: $tenantId,
                    closingUserId: $userId,
                    variance: $variance,
                    approverUserId: $approverUserId,
                    db: $db,
                );
            }

            $closingId = (string) Str::uuid7();

            $db->table('shift_closings')->insert([
                'id' => $closingId,
                'tenant_id' => $tenantId,
                'shift_id' => $shiftId,
                'closed_by' => $userId,
                'cash_expected' => $expected,
                'cash_counted' => $counted,
                'variance_reason' => $hasVariance ? $varianceReason : null,
                'approved_by' => $approvedBy,
                'closed_at' => now(),
            ]);

            $db->table('cash_shifts')->where('id', $shiftId)->update([
                'status' => 'closed',
                'updated_at' => now(),
            ]);

            $journal = null;

            if ($hasVariance) {
                $journal = $this->postVarianceJournal(
                    tenantId: $tenantId,
                    branchId: (string) $shift->branch_id,
                    businessDate: (string) $shift->business_date,
                    shiftId: $shiftId,
                    userId: $userId,
                    variance: $variance,
                );
            }

            $this->auditLogger->record(
                tenantId: $tenantId,
                action: 'shift.close',
                resourceType: 'cash_shift',
                resourceId: $shiftId,
                before: ['status' => 'open', 'expected' => $expected],
                after: [
                    'status' => 'closed',
                    'cash_counted' => $counted,
                    'variance' => $variance,
                    'variance_reason' => $hasVariance ? $varianceReason : null,
                    'approved_by' => $approvedBy,
                    'self_approved' => $approvedBy !== null && $approvedBy === $userId,
                ],
                reason: $hasVariance ? $varianceReason : null,
                branchId: (string) $shift->branch_id,
                actorUserId: $userId,
            );

            return [
                'id' => $shiftId,
                'closing_id' => $closingId,
                'status' => 'closed',
                'cash_expected' => $expected,
                'cash_counted' => $counted,
                'variance' => $variance,
                'variance_reason' => $hasVariance ? $varianceReason : null,
                'approved_by' => $approvedBy,
                'journal_entry_no' => $journal['entry_no'] ?? null,
                'business_date' => (string) $shift->business_date,
            ];
        });
    }

    /**
     * Uang yang seharusnya ada di laci:
     *   uang awal + pembayaran tunai shift + cicilan piutang tunai shift
     *   − refund tunai shift − pengeluaran kas shift.
     *
     * Pengeluaran hanya dikurangi kalau terikat shift (`expenses.cash_shift_id`),
     * karena pengeluaran dari bank tidak menyentuh laci. Kalau suatu pengeluaran
     * tunai tidak terikat shift, ia tidak boleh "ditebak" masuk ke shift mana pun.
     */
    public function expectedCash(string $tenantId, string $shiftId, string $openingFloat): string
    {
        $db = DB::connection(DB::getDefaultConnection());

        $paymentsIn = (string) $db->table('payments as p')
            ->join('transactions as t', 't.id', '=', 'p.transaction_id')
            ->where('p.tenant_id', $tenantId)
            ->where('t.shift_id', $shiftId)
            ->where('p.method', 'cash')
            ->whereNull('t.reverses_transaction_id')
            ->sum('p.amount');

        $refundsOut = (string) $db->table('transactions as rev')
            ->join('transactions as orig', 'orig.id', '=', 'rev.reverses_transaction_id')
            ->join('payments as p', 'p.transaction_id', '=', 'orig.id')
            ->where('rev.tenant_id', $tenantId)
            ->where('rev.shift_id', $shiftId)
            ->where('p.tenant_id', $tenantId)
            ->where('p.method', 'cash')
            ->whereNotNull('rev.reverses_transaction_id')
            ->sum('p.amount');

        // Pelunasan piutang tunai yang terikat shift ini juga menambah isi laci.
        $receivableCashIn = (string) $db->table('receivable_payments')
            ->where('tenant_id', $tenantId)
            ->where('cash_shift_id', $shiftId)
            ->sum('amount');

        $expensesOut = (string) $db->table('expenses')
            ->where('tenant_id', $tenantId)
            ->where('cash_shift_id', $shiftId)
            ->sum('amount');

        return Money::add(
            Money::sub(
                Money::sub(
                    Money::toScale($openingFloat, Money::SCALE_MONEY),
                    Money::toScale($refundsOut, Money::SCALE_MONEY),
                ),
                Money::toScale($expensesOut, Money::SCALE_MONEY),
            ),
            Money::add(
                Money::toScale($paymentsIn, Money::SCALE_MONEY),
                Money::toScale($receivableCashIn, Money::SCALE_MONEY),
            ),
        );
    }

    /**
     * Pesan konkret ketika laci sudah dipakai shift terbuka (siapa pun pembukanya).
     */
    private function tillOccupied(
        ConnectionInterface $db,
        string $tenantId,
        string $cashAccountId,
    ): ShiftRejectedException {
        $open = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('cash_account_id', $cashAccountId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        $tillName = (string) ($db->table('cash_accounts')->where('id', $cashAccountId)->value('name') ?? 'laci ini');
        $openerName = $open !== null
            ? (string) ($db->table('users')->where('id', $open->opened_by)->value('name') ?? 'pengguna lain')
            : 'pengguna lain';
        $since = $open !== null ? Carbon::parse((string) $open->opened_at)->format('H:i') : '-';

        return new ShiftRejectedException(
            "{$tillName} sedang dipakai shift oleh {$openerName} sejak {$since}. Tutup dulu shift itu.",
            'cash_account_id',
        );
    }

    /**
     * QueryException berasal dari uq_cash_shifts_one_open_per_cash_account (SQLSTATE 23505)?
     */
    private function isOpenShiftUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        return $sqlState === '23505'
            && str_contains($exception->getMessage(), 'uq_cash_shifts_one_open_per_cash_account');
    }

    /**
     * Kas laci default hanya boleh ditebak kalau memang cuma ada satu.
     *
     * Alasan: kalau cabang punya beberapa laci (mis. laci kasir 1 dan 2) dan
     * permintaan tidak menyebut laci mana, memilih yang pertama akan menempelkan
     * shift ke laci yang salah. Lebih baik menolak dan minta pilih.
     */
    private function resolveDefaultTill(
        ConnectionInterface $db,
        string $tenantId,
        string $branchId,
    ): string {
        $tills = $db->table('cash_accounts')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('kind', 'till')
            ->where('is_active', true)
            ->limit(2)
            ->get();

        if ($tills->count() === 1) {
            return (string) $tills->first()->id;
        }

        if ($tills->count() > 1) {
            throw new ShiftRejectedException(
                'Cabang ini punya lebih dari satu kas laci. Pilih laci yang dipakai untuk shift ini.',
                'cash_account_id',
            );
        }

        throw new ShiftRejectedException(
            'Kas laci (till) untuk cabang ini belum dibuat. Buat kas laci dulu di pengaturan keuangan.',
            'cash_account_id',
        );
    }

    private function resolveApprover(
        string $tenantId,
        string $closingUserId,
        string $variance,
        ?string $approverUserId,
        ConnectionInterface $db,
    ): ?string {
        $absolute = Money::isNegative($variance) ? Money::mul($variance, '-1') : $variance;
        $needsApproval = Money::compare($absolute, self::MANAGER_THRESHOLD) > 0;

        if (! $needsApproval) {
            return null;
        }

        if ($approverUserId === null || $approverUserId === '') {
            throw new ShiftRejectedException(
                'Selisih '.Money::formatRupiah($variance).' melewati batas '
                .Money::formatRupiah(self::MANAGER_THRESHOLD).'. Butuh persetujuan manager/owner (isikan approver).',
                'approver_user_id',
            );
        }

        if ($approverUserId === $closingUserId) {
            // Separation of duties: orang yang menutup laci tidak boleh meng-approve selisihnya sendiri.
            throw new ShiftRejectedException(
                'Yang menyetujui selisih tidak boleh orang yang sama dengan yang menutup shift.',
                'approver_user_id',
            );
        }

        $approverRoles = $db->table('user_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $approverUserId)
            ->pluck('r.code')
            ->all();

        if (! in_array('owner', $approverRoles, true) && ! in_array('manager', $approverRoles, true)) {
            throw new ShiftRejectedException('Persetujuan harus dari pemilik atau manager.', 'approver_user_id');
        }

        if (Money::compare($absolute, self::OWNER_THRESHOLD) > 0 && ! in_array('owner', $approverRoles, true)) {
            throw new ShiftRejectedException(
                'Selisih di atas '.Money::formatRupiah(self::OWNER_THRESHOLD).' hanya boleh disetujui pemilik.',
                'approver_user_id',
            );
        }

        return $approverUserId;
    }

    /**
     * @return array{entry_id: string, entry_no: int}
     */
    private function postVarianceJournal(
        string $tenantId,
        string $branchId,
        string $businessDate,
        string $shiftId,
        string $userId,
        string $variance,
    ): array {
        $absolute = Money::isNegative($variance) ? Money::mul($variance, '-1') : $variance;

        $lines = Money::isNegative($variance)
            // Kas kurang: beban selisih kas bertambah, kas laci berkurang.
            ? [
                ['code' => self::ACCOUNT_SHORTAGE, 'debit' => $absolute, 'memo' => 'kas shift kurang'],
                ['code' => self::ACCOUNT_TILL, 'credit' => $absolute, 'memo' => 'kas laci berkurang'],
            ]
            // Kas lebih: kas laci bertambah, pendapatan lain bertambah.
            : [
                ['code' => self::ACCOUNT_TILL, 'debit' => $absolute, 'memo' => 'kas laci bertambah'],
                ['code' => self::ACCOUNT_SURPLUS, 'credit' => $absolute, 'memo' => 'kas shift lebih'],
            ];

        $result = $this->journalPoster->post(
            tenantId: $tenantId,
            branchId: $branchId,
            entryDate: $businessDate,
            sourceType: 'cash_opname',
            sourceId: $shiftId,
            description: 'Selisih kas shift ('.Money::formatRupiah($variance).')',
            postedBy: $userId,
            lines: $lines,
        );

        return ['entry_id' => $result['entry_id'], 'entry_no' => $result['entry_no']];
    }
}
