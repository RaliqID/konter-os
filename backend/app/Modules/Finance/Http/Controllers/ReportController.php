<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReportController extends Controller
{
    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
    ) {}

    public function daily(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        if (! $this->hasRoleOrPermission($tenantId, $userId, ['owner', 'manager'], 'report.view')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $businessDate = isset($validated['date'])
            ? (string) $validated['date']
            : $this->documentNumbers->businessDate($tenantId);

        $db = DB::connection(DB::getDefaultConnection());

        $salesRow = $db->selectOne(
            <<<'SQL'
                SELECT
                    COALESCE(SUM(total), 0)::text AS sales_total,
                    COUNT(*) FILTER (WHERE reverses_transaction_id IS NULL)::bigint AS transaction_count,
                    COUNT(*) FILTER (WHERE reverses_transaction_id IS NOT NULL)::bigint AS void_count
                FROM transactions
                WHERE tenant_id = ?
                  AND business_date = ?
                  AND lifecycle IN ('confirmed', 'completed')
            SQL,
            [$tenantId, $businessDate],
        );

        $paymentRows = $db->select(
            <<<'SQL'
                SELECT
                    p.method,
                    COALESCE(SUM(p.amount), 0)::text AS total
                FROM payments p
                INNER JOIN transactions t
                    ON t.id = p.transaction_id
                   AND t.tenant_id = p.tenant_id
                WHERE t.tenant_id = ?
                  AND t.business_date = ?
                  AND t.lifecycle IN ('confirmed', 'completed')
                GROUP BY p.method
                ORDER BY p.method ASC
            SQL,
            [$tenantId, $businessDate],
        );

        $fulfillmentRows = $db->select(
            <<<'SQL'
                SELECT
                    fulfillment,
                    COALESCE(SUM(total), 0)::text AS total,
                    COUNT(*)::bigint AS cnt
                FROM transactions
                WHERE tenant_id = ?
                  AND business_date = ?
                  AND lifecycle IN ('confirmed', 'completed')
                  AND reverses_transaction_id IS NULL
                GROUP BY fulfillment
                ORDER BY fulfillment ASC
            SQL,
            [$tenantId, $businessDate],
        );

        $expenseRow = $db->selectOne(
            <<<'SQL'
                SELECT COALESCE(SUM(amount), 0)::text AS total
                FROM expenses
                WHERE tenant_id = ?
                  AND business_date = ?
            SQL,
            [$tenantId, $businessDate],
        );

        $profit = null;
        if ($this->hasRoleOrPermission($tenantId, $userId, ['owner', 'manager'], 'report.profit.view')) {
            $profitRow = $db->selectOne(
                <<<'SQL'
                    SELECT (
                        COALESCE(SUM(CASE WHEN a.type = 'revenue' THEN jl.credit - jl.debit ELSE 0 END), 0)
                        - COALESCE(SUM(CASE WHEN a.type = 'expense' THEN jl.debit - jl.credit ELSE 0 END), 0)
                    )::text AS net_profit
                    FROM journal_lines jl
                    INNER JOIN journal_entries je
                        ON je.id = jl.entry_id
                       AND je.tenant_id = jl.tenant_id
                    INNER JOIN accounts a
                        ON a.id = jl.account_id
                       AND a.tenant_id = jl.tenant_id
                    WHERE jl.tenant_id = ?
                      AND je.entry_date = ?
                      AND a.type IN ('revenue', 'expense')
                SQL,
                [$tenantId, $businessDate],
            );
            $profit = Money::toScale((string) ($profitRow->net_profit ?? '0'), Money::SCALE_MONEY);
        }

        $trialRow = $db->selectOne(
            <<<'SQL'
                SELECT
                    COALESCE(SUM(debit), 0)::text AS total_debit,
                    COALESCE(SUM(credit), 0)::text AS total_credit
                FROM journal_lines
                WHERE tenant_id = ?
            SQL,
            [$tenantId],
        );
        $totalDebit = Money::toScale((string) ($trialRow->total_debit ?? '0'), Money::SCALE_MONEY);
        $totalCredit = Money::toScale((string) ($trialRow->total_credit ?? '0'), Money::SCALE_MONEY);

        return response()->json([
            'data' => [
                'business_date' => $businessDate,
                'sales_total' => Money::toScale((string) ($salesRow->sales_total ?? '0'), Money::SCALE_MONEY),
                'transaction_count' => (int) ($salesRow->transaction_count ?? 0),
                'void_count' => (int) ($salesRow->void_count ?? 0),
                'by_payment_method' => array_map(static fn (object $row): array => [
                    'method' => (string) $row->method,
                    'total' => Money::toScale((string) $row->total, Money::SCALE_MONEY),
                ], $paymentRows),
                'by_fulfillment' => array_map(static fn (object $row): array => [
                    'fulfillment' => (string) $row->fulfillment,
                    'total' => Money::toScale((string) $row->total, Money::SCALE_MONEY),
                    'count' => (int) $row->cnt,
                ], $fulfillmentRows),
                'expenses_total' => Money::toScale((string) ($expenseRow->total ?? '0'), Money::SCALE_MONEY),
                'profit' => $profit,
                'trial_balance' => [
                    'total_debit' => $totalDebit,
                    'total_credit' => $totalCredit,
                    'is_balanced' => $totalDebit === $totalCredit,
                ],
            ],
        ]);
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
        $row = DB::connection('pgsql_migrator')->selectOne(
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
