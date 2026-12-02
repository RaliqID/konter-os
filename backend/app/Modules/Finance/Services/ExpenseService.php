<?php

namespace App\Modules\Finance\Services;

use App\Modules\Governance\Services\AuditLogger;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Support\Money;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pengeluaran kas (beban) — satu jalur tulis untuk controller maupun seeder.
 *
 * Kenapa dipisah dari controller: kalau seeder demo menulis `expenses` + jurnalnya
 * sendiri, cepat atau lambat dua implementasi itu berbeda (mis. seeder lupa
 * mengaitkan `cash_shift_id`) dan rekonsiliasi kas jadi bohong. Satu service =
 * satu perilaku.
 */
final class ExpenseService
{
    /** Akun beban yang boleh dipakai dari UI (database-design.md §C). */
    public const ALLOWED_EXPENSE_ACCOUNTS = ['6100', '6200', '6300'];

    public function __construct(
        private readonly JournalPoster $journalPoster,
        private readonly AuditLogger $auditLogger,
        private readonly DocumentNumberService $documentNumbers,
    ) {}

    /**
     * @return array{id: string, journal_entry_no: int, amount: string, cash_shift_id: string|null}
     */
    public function record(
        string $tenantId,
        string $userId,
        string $cashAccountId,
        string $category,
        string $amount,
        string $expenseAccountCode = '6100',
        ?string $note = null,
        ?string $branchId = null,
    ): array {
        if (! in_array($expenseAccountCode, self::ALLOWED_EXPENSE_ACCOUNTS, true)) {
            throw new ExpenseRejectedException('Akun beban tidak dikenal.', 'expense_account_code');
        }

        $db = DB::connection(DB::getDefaultConnection());

        $cashAccount = $db->table('cash_accounts as ca')
            ->join('accounts as a', function ($join): void {
                $join->on('a.id', '=', 'ca.account_id')
                    ->on('a.tenant_id', '=', 'ca.tenant_id');
            })
            ->where('ca.tenant_id', $tenantId)
            ->where('ca.id', $cashAccountId)
            ->where('ca.is_active', true)
            ->first(['ca.id', 'ca.branch_id', 'a.code as account_code']);

        if ($cashAccount === null) {
            throw new ExpenseRejectedException('Akun kas tidak ditemukan untuk tenant ini.', 'cash_account_id');
        }

        $normalizedAmount = Money::toScale($amount, Money::SCALE_MONEY);

        if (Money::compare($normalizedAmount, '0') <= 0) {
            throw new ExpenseRejectedException('Nominal pengeluaran harus lebih dari nol.', 'amount');
        }

        $resolvedBranchId = $branchId ?? (string) $cashAccount->branch_id;
        $businessDate = $this->documentNumbers->businessDate($tenantId);
        $expenseId = (string) Str::uuid7();
        $trimmedCategory = trim($category);
        $trimmedNote = $note !== null && trim($note) !== '' ? trim($note) : null;
        $cashShiftId = $this->resolveShiftForExpense($db, $tenantId, $userId, $cashAccountId);
        $cashAccountCode = (string) $cashAccount->account_code;

        $journal = $db->transaction(function () use (
            $db,
            $tenantId,
            $resolvedBranchId,
            $expenseId,
            $cashAccountId,
            $cashShiftId,
            $trimmedCategory,
            $normalizedAmount,
            $userId,
            $businessDate,
            $expenseAccountCode,
            $cashAccountCode,
            $trimmedNote,
        ): array {
            $db->table('expenses')->insert([
                'id' => $expenseId,
                'tenant_id' => $tenantId,
                'branch_id' => $resolvedBranchId,
                'cash_account_id' => $cashAccountId,
                'cash_shift_id' => $cashShiftId,
                'category' => $trimmedCategory,
                'amount' => $normalizedAmount,
                'paid_at' => now(),
                'approved_by' => $userId,
                'business_date' => $businessDate,
            ]);

            $description = $trimmedNote !== null
                ? "Biaya {$trimmedCategory}: {$trimmedNote}"
                : "Biaya {$trimmedCategory}";

            $posted = $this->journalPoster->post(
                tenantId: $tenantId,
                branchId: $resolvedBranchId,
                entryDate: $businessDate,
                sourceType: 'expense',
                sourceId: $expenseId,
                description: $description,
                postedBy: $userId,
                lines: [
                    ['code' => $expenseAccountCode, 'debit' => $normalizedAmount, 'memo' => $trimmedCategory],
                    ['code' => $cashAccountCode, 'credit' => $normalizedAmount, 'memo' => $trimmedCategory],
                ],
            );

            $this->auditLogger->record(
                tenantId: $tenantId,
                action: 'expense.created',
                resourceType: 'expense',
                resourceId: $expenseId,
                after: [
                    'category' => $trimmedCategory,
                    'expense_account_code' => $expenseAccountCode,
                    'cash_account_id' => $cashAccountId,
                    'cash_shift_id' => $cashShiftId,
                    'amount' => $normalizedAmount,
                    'journal_entry_no' => $posted['entry_no'],
                ],
                reason: $trimmedNote,
                branchId: $resolvedBranchId,
                actorUserId: $userId,
            );

            return $posted;
        });

        return [
            'id' => $expenseId,
            'journal_entry_no' => $journal['entry_no'],
            'amount' => $normalizedAmount,
            'cash_shift_id' => $cashShiftId,
        ];
    }

    /**
     * Cari shift yang berhak menanggung pengeluaran ini.
     *
     * Urutan: (1) shift terbuka milik pelaku pada kas yang sama, (2) kalau tidak ada,
     * satu-satunya shift terbuka pada kas tersebut. Kalau ada lebih dari satu shift
     * terbuka pada kas yang sama, pengeluaran TIDAK ditempelkan ke salah satunya —
     * menebak akan membuat rekonsiliasi dua kasir saling menyesatkan.
     */
    private function resolveShiftForExpense(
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

        $openShifts = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('cash_account_id', $cashAccountId)
            ->where('status', 'open')
            ->limit(2)
            ->get();

        return $openShifts->count() === 1 ? (string) $openShifts->first()->id : null;
    }
}
