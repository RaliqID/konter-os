<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();
        $businessDate = $this->documentNumbers->businessDate($tenantId);
        $db = DB::connection(DB::getDefaultConnection());

        $revenueRow = $db->selectOne(
            <<<'SQL'
                SELECT COALESCE(SUM(total), 0)::text AS total
                FROM transactions
                WHERE tenant_id = ?
                  AND business_date = ?
                  AND lifecycle IN ('confirmed', 'completed')
            SQL,
            [$tenantId, $businessDate],
        );
        $revenue = Money::toScale((string) ($revenueRow->total ?? '0'), Money::SCALE_MONEY);

        $countRow = $db->selectOne(
            <<<'SQL'
                SELECT COUNT(*)::bigint AS cnt
                FROM transactions
                WHERE tenant_id = ?
                  AND business_date = ?
                  AND lifecycle IN ('confirmed', 'completed')
                  AND reverses_transaction_id IS NULL
            SQL,
            [$tenantId, $businessDate],
        );
        $transactionCount = (int) ($countRow->cnt ?? 0);

        $receivablesRow = $db->selectOne(
            <<<'SQL'
                SELECT COALESCE(SUM(GREATEST(amount - paid_amount, 0)), 0)::text AS total
                FROM receivables
                WHERE tenant_id = ?
                  AND status IN ('open', 'partial')
            SQL,
            [$tenantId],
        );
        $receivablesDue = Money::toScale((string) ($receivablesRow->total ?? '0'), Money::SCALE_MONEY);

        $lowStockRow = $db->selectOne(
            <<<'SQL'
                SELECT COUNT(*)::bigint AS cnt
                FROM (
                    SELECT p.id
                    FROM products p
                    LEFT JOIN product_stock ps
                        ON ps.product_id = p.id
                       AND ps.tenant_id = p.tenant_id
                    WHERE p.tenant_id = ?
                      AND p.is_active = true
                      AND p.kind = 'goods'
                    GROUP BY p.id
                    HAVING COALESCE(SUM(ps.qty_on_hand), 0) <= 2
                ) low_stock
            SQL,
            [$tenantId],
        );
        $lowStockCount = (int) ($lowStockRow->cnt ?? 0);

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

        $cashBalance = null;
        if ($this->hasRoleOrPermission($tenantId, $userId, ['owner', 'manager'], 'cash.view')) {
            $cashRow = $db->selectOne(
                <<<'SQL'
                    SELECT COALESCE(SUM(ab.balance), 0)::text AS total_cash
                    FROM account_balances ab
                    INNER JOIN accounts a
                        ON a.id = ab.account_id
                       AND a.tenant_id = ab.tenant_id
                    WHERE ab.tenant_id = ?
                      AND a.is_cash = true
                SQL,
                [$tenantId],
            );
            $cashBalance = Money::toScale((string) ($cashRow->total_cash ?? '0'), Money::SCALE_MONEY);
        }

        return response()->json([
            'data' => [
                'business_date' => $businessDate,
                'revenue' => $revenue,
                'profit' => $profit,
                'transaction_count' => $transactionCount,
                'cash_balance' => $cashBalance,
                'receivables_due' => $receivablesDue,
                'low_stock_count' => $lowStockCount,
            ],
        ]);
    }

    /**
     * @param  list<string>  $roles
     */
    private function hasRoleOrPermission(string $tenantId, string $userId, array $roles, string $permissionCode): bool
    {
        if ($userId === '') {
            return false;
        }

        $db = DB::connection(DB::getDefaultConnection());

        $hasRole = $db->table('user_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->whereIn('r.code', $roles)
            ->exists();

        if ($hasRole) {
            return true;
        }

        return $db->table('user_role_assignments as a')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'a.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->where('p.code', $permissionCode)
            ->exists();
    }
}
