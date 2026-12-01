<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Exceptions\CatalogForbiddenException;
use App\Modules\Catalog\Exceptions\CatalogRejectedException;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Governance\Services\AuditLogger;
use App\Support\Money;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Layanan posting saldo awal konter (kas, piutang, persediaan, modal) (G3-8 · D-005..D-008).
 */
final class OpeningBalanceService
{
    private const IDEMPOTENCY_SCOPE = 'opening_balance';

    private const ACCOUNT_CASH = '1101';

    private const ACCOUNT_RECEIVABLES = '1200';

    private const ACCOUNT_INVENTORY = '1300';

    private const ACCOUNT_OWNER_EQUITY = '3100';

    private const ACCOUNT_OPENING_VARIANCE = '3900';

    public function __construct(
        private readonly JournalPoster $journalPoster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function post(string $tenantId, string $userId, array $payload): array
    {
        return DB::transaction(function () use ($tenantId, $userId, $payload): array {
            $db = DB::connection(DB::getDefaultConnection());
            $db->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            if (! $this->hasRoleOrPermission($db, $tenantId, $userId, ['owner', 'manager'], 'stock.opname')) {
                throw new CatalogForbiddenException('Hanya owner, manager, atau pengguna berizin stock.opname yang dapat memposting saldo awal.');
            }

            $idempotencyKey = isset($payload['idempotency_key']) && is_string($payload['idempotency_key'])
                ? trim($payload['idempotency_key'])
                : '';

            if ($idempotencyKey !== '') {
                $existing = $this->claimIdempotencyKey($db, $tenantId, $idempotencyKey);
                if ($existing !== null) {
                    return $existing;
                }
            }

            $response = $this->performPost($db, $tenantId, $userId, $payload);

            if ($idempotencyKey !== '') {
                $this->storeIdempotentResponse($db, $tenantId, $idempotencyKey, $response);
            }

            return $response;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function performPost(
        ConnectionInterface $db,
        string $tenantId,
        string $userId,
        array $payload,
    ): array {
        $businessDate = trim((string) ($payload['business_date'] ?? ''));
        if ($businessDate === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $businessDate) !== 1) {
            throw new CatalogRejectedException('business_date wajib berformat YYYY-MM-DD.', 'business_date');
        }

        $cashAmount = $this->parseNonNegativeMoney($payload['cash_amount'] ?? '0', 'cash_amount');
        $receivablesAmount = $this->parseNonNegativeMoney($payload['receivables_amount'] ?? '0', 'receivables_amount');
        $ownerEquityAmount = $this->parseNonNegativeMoney($payload['owner_equity_amount'] ?? '0', 'owner_equity_amount');
        $note = isset($payload['note']) && is_string($payload['note']) && trim($payload['note']) !== ''
            ? trim($payload['note'])
            : null;

        $branchId = $this->resolveBranchId($db, $tenantId, isset($payload['branch_id']) ? (string) $payload['branch_id'] : null);
        $this->ensureOpeningVarianceAccount($db, $tenantId);

        $openingId = (string) Str::uuid7();
        $now = now();

        /** @var list<mixed> $items */
        $items = isset($payload['items']) && is_array($payload['items']) ? array_values($payload['items']) : [];
        $stockTotalValue = '0.00';

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw new CatalogRejectedException("Item saldo awal #{$index} tidak valid.", 'items');
            }

            $productId = trim((string) ($item['product_id'] ?? ''));
            if (! Str::isUuid($productId)) {
                throw new CatalogRejectedException("product_id pada item #{$index} tidak valid.", "items.{$index}.product_id");
            }

            $productExists = $db->table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', $productId)
                ->exists();

            if (! $productExists) {
                throw new CatalogRejectedException("Produk {$productId} tidak ditemukan pada tenant ini.", "items.{$index}.product_id");
            }

            $qtyRaw = trim((string) ($item['qty'] ?? '0'));
            if (preg_match('/^\d+(\.\d+)?$/', $qtyRaw) !== 1) {
                throw new CatalogRejectedException("qty pada item #{$index} harus berupa angka.", "items.{$index}.qty");
            }
            $qty = Money::toScale($qtyRaw, Money::SCALE_QTY);
            if (Money::compare($qty, '0') <= 0) {
                throw new CatalogRejectedException("qty pada item #{$index} harus lebih besar dari nol.", "items.{$index}.qty");
            }

            $unitCostRaw = trim((string) ($item['unit_cost'] ?? '0'));
            if (preg_match('/^\d+(\.\d+)?$/', $unitCostRaw) !== 1) {
                throw new CatalogRejectedException("unit_cost pada item #{$index} harus berupa angka >= 0.", "items.{$index}.unit_cost");
            }
            $unitCost = Money::toScale($unitCostRaw, Money::SCALE_COST);

            $db->statement(
                <<<'SQL'
                    INSERT INTO product_stock (tenant_id, branch_id, product_id, qty_on_hand, avg_cost, updated_at)
                    VALUES (?, ?, ?, ?, ?, now())
                    ON CONFLICT (tenant_id, branch_id, product_id)
                    DO UPDATE SET
                        qty_on_hand = product_stock.qty_on_hand + EXCLUDED.qty_on_hand,
                        avg_cost = EXCLUDED.avg_cost,
                        updated_at = now()
                SQL,
                [$tenantId, $branchId, $productId, $qty, $unitCost],
            );

            $db->table('stock_movements')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'product_id' => $productId,
                'lot_id' => null,
                'qty_change' => $qty,
                'unit_cost' => $unitCost,
                'reason' => 'adjustment',
                'ref_type' => 'opening_balance',
                'ref_id' => $openingId,
                'business_date' => $businessDate,
                'occurred_at' => $now,
                'created_by' => $userId,
            ]);

            $rawLineValue = Money::mul($qty, $unitCost, 4);
            $roundedLineValue = Money::add($rawLineValue, '0.0050', Money::SCALE_MONEY);
            $stockTotalValue = Money::add($stockTotalValue, $roundedLineValue, Money::SCALE_MONEY);
        }

        $totalAssets = Money::sum([$cashAmount, $receivablesAmount, $stockTotalValue], Money::SCALE_MONEY);
        if (Money::isZero($totalAssets) && Money::isZero($ownerEquityAmount)) {
            throw new CatalogRejectedException('Saldo awal tidak boleh bernilai nol seluruhnya.', 'opening_balance');
        }

        /** @var list<array{code: string, debit?: string, credit?: string, memo?: string}> $lines */
        $lines = [];

        if (! Money::isZero($cashAmount)) {
            $lines[] = ['code' => self::ACCOUNT_CASH, 'debit' => $cashAmount, 'memo' => 'Saldo awal kas'];
        }
        if (! Money::isZero($receivablesAmount)) {
            $lines[] = ['code' => self::ACCOUNT_RECEIVABLES, 'debit' => $receivablesAmount, 'memo' => 'Saldo awal piutang'];
        }
        if (! Money::isZero($stockTotalValue)) {
            $lines[] = ['code' => self::ACCOUNT_INVENTORY, 'debit' => $stockTotalValue, 'memo' => 'Saldo awal persediaan'];
        }
        if (! Money::isZero($ownerEquityAmount)) {
            $lines[] = ['code' => self::ACCOUNT_OWNER_EQUITY, 'credit' => $ownerEquityAmount, 'memo' => 'Modal awal owner'];
        }

        $variance = Money::sub($totalAssets, $ownerEquityAmount, Money::SCALE_MONEY);
        if (Money::compare($variance, '0') > 0) {
            $lines[] = ['code' => self::ACCOUNT_OPENING_VARIANCE, 'credit' => $variance, 'memo' => 'Selisih saldo awal'];
        } elseif (Money::compare($variance, '0') < 0) {
            $debitVariance = Money::sub('0', $variance, Money::SCALE_MONEY);
            $lines[] = ['code' => self::ACCOUNT_OPENING_VARIANCE, 'debit' => $debitVariance, 'memo' => 'Selisih saldo awal'];
        }

        $journal = $this->journalPoster->post(
            tenantId: $tenantId,
            branchId: $branchId,
            entryDate: $businessDate,
            sourceType: 'opening_balance',
            sourceId: $openingId,
            description: $note ?? 'Posting saldo awal konter',
            postedBy: $userId,
            lines: $lines,
        );

        $result = [
            'opening_balance_id' => $openingId,
            'branch_id' => $branchId,
            'business_date' => $businessDate,
            'cash_amount' => $cashAmount,
            'receivables_amount' => $receivablesAmount,
            'stock_total_value' => $stockTotalValue,
            'owner_equity_amount' => $ownerEquityAmount,
            'variance_amount' => $variance,
            'items_count' => count($items),
            'journal_entry_id' => $journal['entry_id'],
            'journal_entry_no' => $journal['entry_no'],
            'note' => $note,
        ];

        $this->auditLogger->record(
            tenantId: $tenantId,
            action: 'opening_balance.post',
            resourceType: 'opening_balance',
            resourceId: $openingId,
            before: null,
            after: $result,
            reason: $note,
            branchId: $branchId,
            actorUserId: $userId,
        );

        return $result;
    }

    private function parseNonNegativeMoney(mixed $raw, string $field): string
    {
        $text = trim((string) ($raw ?? '0'));
        if ($text === '') {
            $text = '0';
        }

        if (preg_match('/^\d+(\.\d+)?$/', $text) !== 1) {
            throw new CatalogRejectedException("{$field} harus berupa angka >= 0.", $field);
        }

        return Money::toScale($text, Money::SCALE_MONEY);
    }

    private function resolveBranchId(ConnectionInterface $db, string $tenantId, ?string $branchId): string
    {
        if ($branchId !== null && $branchId !== '' && Str::isUuid($branchId)) {
            $exists = $db->table('branches')
                ->where('tenant_id', $tenantId)
                ->where('id', $branchId)
                ->exists();

            if ($exists) {
                return $branchId;
            }
        }

        $resolved = $db->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN code = 'MAIN' THEN 0 ELSE 1 END")
            ->orderBy('created_at')
            ->value('id');

        if (! is_string($resolved) || $resolved === '') {
            throw new CatalogRejectedException('Cabang aktif tidak ditemukan untuk tenant ini.', 'branch_id');
        }

        return $resolved;
    }

    private function ensureOpeningVarianceAccount(ConnectionInterface $db, string $tenantId): void
    {
        $exists = $db->table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('code', self::ACCOUNT_OPENING_VARIANCE)
            ->exists();

        if ($exists) {
            return;
        }

        $now = now();
        $db->table('accounts')->upsert(
            [[
                'tenant_id' => $tenantId,
                'code' => self::ACCOUNT_OPENING_VARIANCE,
                'name' => 'Selisih Saldo Awal',
                'type' => 'equity',
                'is_cash' => false,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['tenant_id', 'code'],
            ['name', 'type', 'is_cash', 'is_active', 'updated_at'],
        );
    }

    /**
     * @param  list<string>  $roleCodes
     */
    private function hasRoleOrPermission(
        ConnectionInterface $db,
        string $tenantId,
        string $userId,
        array $roleCodes,
        string $permissionCode,
    ): bool {
        if ($userId === '') {
            return false;
        }

        $hasRole = $db->table('user_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->whereIn('r.code', $roleCodes)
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
            throw new CatalogRejectedException(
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
