<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\ExpenseRejectedException;
use App\Modules\Finance\Services\ExpenseService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FinanceController extends Controller
{
    public function __construct(
        private readonly ExpenseService $expenses,
    ) {}

    public function accounts(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        if (! $this->hasRoleOrPermission($tenantId, $userId, ['owner', 'manager'], 'cash.view')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $db = DB::connection(DB::getDefaultConnection());

        $coaRows = $db->select(
            <<<'SQL'
                SELECT
                    a.id,
                    a.code,
                    a.name,
                    a.type,
                    a.is_cash,
                    COALESCE(ab.balance, 0)::text AS balance
                FROM accounts a
                LEFT JOIN account_balances ab
                    ON ab.account_id = a.id
                   AND ab.tenant_id = a.tenant_id
                WHERE a.tenant_id = ?
                  AND a.is_active = true
                ORDER BY a.code ASC
            SQL,
            [$tenantId],
        );

        $coa = array_map(static fn (object $row): array => [
            'id' => (string) $row->id,
            'code' => (string) $row->code,
            'name' => (string) $row->name,
            'type' => (string) $row->type,
            'is_cash' => (bool) $row->is_cash,
            // `balance` = saldo berjalan apa adanya (debit - kredit).
            'balance' => Money::toScale((string) $row->balance, Money::SCALE_MONEY),
            // `normal_balance` = saldo dibaca sesuai sisi normal akun, supaya
            // akun pendapatan tidak tampil negatif hanya karena bersaldo kredit.
            'normal_balance' => self::normalBalance((string) $row->balance, (string) $row->type),
            'normal_side' => self::normalSide((string) $row->type),
        ], $coaRows);

        $cashRows = $db->select(
            <<<'SQL'
                SELECT
                    ca.id,
                    ca.name,
                    ca.kind,
                    a.code AS account_code,
                    ca.is_active,
                    COALESCE(ab.balance, 0)::text AS balance
                FROM cash_accounts ca
                INNER JOIN accounts a
                    ON a.id = ca.account_id
                   AND a.tenant_id = ca.tenant_id
                LEFT JOIN account_balances ab
                    ON ab.account_id = a.id
                   AND ab.tenant_id = a.tenant_id
                WHERE ca.tenant_id = ?
                ORDER BY ca.name ASC
            SQL,
            [$tenantId],
        );

        $cashAccounts = array_map(
            static fn (object $row): array => [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'kind' => (string) $row->kind,
                'account_code' => (string) $row->account_code,
                'is_active' => (bool) $row->is_active,
                'balance' => self::normalBalance((string) $row->balance, null),
            ],
            $cashRows,
        );

        return response()->json([
            'data' => [
                'coa' => $coa,
                'cash_accounts' => $cashAccounts,
            ],
        ]);
    }

    public function journals(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        if (! $this->hasRoleOrPermission($tenantId, $userId, ['owner', 'manager'], 'report.view')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $db = DB::connection(DB::getDefaultConnection());

        $entries = $db->select(
            <<<'SQL'
                SELECT
                    id,
                    entry_no,
                    entry_date::text AS entry_date,
                    source_type,
                    description,
                    posted_at::text AS posted_at
                FROM journal_entries
                WHERE tenant_id = ?
                ORDER BY entry_no DESC
                LIMIT 50
            SQL,
            [$tenantId],
        );

        if ($entries === []) {
            return response()->json(['data' => []]);
        }

        $entryIds = array_map(static fn (object $e): string => (string) $e->id, $entries);
        $placeholders = implode(',', array_fill(0, count($entryIds), '?'));

        $lineRows = $db->select(
            <<<SQL
                SELECT
                    jl.entry_id,
                    a.code AS account_code,
                    a.name AS account_name,
                    jl.debit::text AS debit,
                    jl.credit::text AS credit,
                    jl.memo
                FROM journal_lines jl
                INNER JOIN accounts a
                    ON a.id = jl.account_id
                   AND a.tenant_id = jl.tenant_id
                WHERE jl.tenant_id = ?
                  AND jl.entry_id IN ({$placeholders})
                ORDER BY jl.line_no ASC
            SQL,
            [$tenantId, ...$entryIds],
        );

        /** @var array<string, list<array{account_code: string, account_name: string, debit: string, credit: string, memo: string|null}>> $linesByEntry */
        $linesByEntry = [];
        foreach ($lineRows as $line) {
            $eid = (string) $line->entry_id;
            $linesByEntry[$eid][] = [
                'account_code' => (string) $line->account_code,
                'account_name' => (string) $line->account_name,
                'debit' => Money::toScale((string) $line->debit, Money::SCALE_MONEY),
                'credit' => Money::toScale((string) $line->credit, Money::SCALE_MONEY),
                'memo' => $line->memo !== null ? (string) $line->memo : null,
            ];
        }

        $data = array_map(static function (object $entry) use ($linesByEntry): array {
            $eid = (string) $entry->id;
            $lines = $linesByEntry[$eid] ?? [];
            $totalDebit = '0.00';
            $totalCredit = '0.00';
            foreach ($lines as $line) {
                $totalDebit = Money::add($totalDebit, $line['debit']);
                $totalCredit = Money::add($totalCredit, $line['credit']);
            }

            return [
                'id' => $eid,
                'entry_no' => (int) $entry->entry_no,
                'entry_date' => (string) $entry->entry_date,
                'source_type' => (string) $entry->source_type,
                'description' => (string) $entry->description,
                'posted_at' => (string) $entry->posted_at,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'lines' => $lines,
            ];
        }, $entries);

        return response()->json(['data' => $data]);
    }

    public function createExpense(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        if (! $this->hasRoleOrPermission($tenantId, $userId, ['owner', 'manager'], 'finance.expense.create')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:120'],
            'expense_account_code' => ['nullable', 'string', Rule::in(ExpenseService::ALLOWED_EXPENSE_ACCOUNTS)],
            'cash_account_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $expense = $this->expenses->record(
                tenantId: $tenantId,
                userId: $userId,
                cashAccountId: (string) $validated['cash_account_id'],
                category: (string) $validated['category'],
                amount: (string) $validated['amount'],
                expenseAccountCode: (string) ($validated['expense_account_code'] ?? '6100'),
                note: isset($validated['note']) ? (string) $validated['note'] : null,
            );
        } catch (ExpenseRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json([
            'data' => [
                'id' => $expense['id'],
                'journal_entry_no' => $expense['journal_entry_no'],
                'amount' => $expense['amount'],
                'cash_shift_id' => $expense['cash_shift_id'],
                'affects_shift_reconciliation' => $expense['cash_shift_id'] !== null,
            ],
        ], 201);
    }

    /**
     * Sisi normal akun menurut tipe (database-design.md §C).
     *
     * Aset & beban bersaldo normal DEBIT; liabilitas, ekuitas, dan pendapatan
     * bersaldo normal KREDIT.
     */
    private static function normalSide(?string $type): string
    {
        return match ($type) {
            'liability', 'equity', 'revenue' => 'credit',
            default => 'debit',
        };
    }

    /**
     * Baca saldo pada sisi normal akun.
     *
     * `account_balances.balance` menyimpan debit - kredit. Untuk akun bersaldo
     * normal kredit, angka itu perlu dibalik agar pengguna melihat saldo positif
     * (mis. Penjualan Rp200.000, bukan -Rp200.000).
     */
    private static function normalBalance(string $rawBalance, ?string $type): string
    {
        $scaled = Money::toScale($rawBalance, Money::SCALE_MONEY);

        if ($type !== null && self::normalSide($type) === 'credit') {
            return Money::mul($scaled, '-1', Money::SCALE_MONEY);
        }

        return $scaled;
    }

    /**
     * @param  list<string>  $roles
     */
    private function hasRoleOrPermission(string $tenantId, string $userId, array $roles, string $permission): bool
    {
        if ($userId === '') {
            return false;
        }

        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $row = DB::connection(DB::getDefaultConnection())->selectOne(
            <<<SQL
                SELECT 1 AS ok
                FROM user_role_assignments ura
                INNER JOIN roles r
                    ON r.id = ura.role_id
                LEFT JOIN role_permissions rp
                    ON rp.role_id = r.id
                LEFT JOIN permissions p
                    ON p.id = rp.permission_id
                WHERE ura.tenant_id = ?
                  AND ura.user_id = ?
                  AND (r.code IN ({$placeholders}) OR p.code = ?)
                LIMIT 1
            SQL,
            [$tenantId, $userId, ...$roles, $permission],
        );

        return $row !== null;
    }
}
