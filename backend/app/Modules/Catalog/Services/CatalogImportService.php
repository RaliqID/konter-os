<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Exceptions\CatalogForbiddenException;
use App\Modules\Catalog\Exceptions\CatalogRejectedException;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Governance\Services\AuditLogger;
use App\Modules\Identity\Services\DocumentNumberService;
use App\Support\Money;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Layanan katalog produk, import CSV/XLSX batch, dan saldo awal stok saat import (G3-8 · D-009).
 */
final class CatalogImportService
{
    private const ACCOUNT_INVENTORY = '1300';

    private const ACCOUNT_OPENING_VARIANCE = '3900';

    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
        private readonly JournalPoster $journalPoster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Daftar produk aktif bergabung dengan `categories` dan `product_stock`.
     * `cost_price` dan `avg_cost` TIDAK disertakan bila `$includeCost === false` (D-009).
     *
     * @return list<array<string, mixed>>
     */
    public function listProducts(
        string $tenantId,
        ?string $branchId = null,
        ?string $search = null,
        ?string $categoryId = null,
        bool $includeCost = false,
    ): array {
        return DB::transaction(function () use ($tenantId, $branchId, $search, $categoryId, $includeCost): array {
            $db = DB::connection(DB::getDefaultConnection());
            $db->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            $resolvedBranchId = $this->resolveBranchId($db, $tenantId, $branchId);

            $query = $db->table('products as p')
                ->leftJoin('categories as c', static function ($join): void {
                    $join->on('c.id', '=', 'p.category_id')
                        ->on('c.tenant_id', '=', 'p.tenant_id');
                })
                ->leftJoin('product_stock as ps', static function ($join) use ($resolvedBranchId): void {
                    $join->on('ps.product_id', '=', 'p.id')
                        ->on('ps.tenant_id', '=', 'p.tenant_id')
                        ->where('ps.branch_id', '=', $resolvedBranchId);
                })
                ->where('p.tenant_id', $tenantId)
                ->where('p.is_active', true);

            if ($search !== null && trim($search) !== '') {
                $escaped = addcslashes(trim($search), '%_\\');
                $pattern = '%'.$escaped.'%';

                $query->where(static function ($sub) use ($pattern): void {
                    $sub->where('p.name', 'ILIKE', $pattern)
                        ->orWhere('p.sku', 'ILIKE', $pattern)
                        ->orWhere('p.barcode', 'ILIKE', $pattern);
                });
            }

            if ($categoryId !== null && $categoryId !== '' && Str::isUuid($categoryId)) {
                $query->where('p.category_id', $categoryId);
            }

            $rows = $query
                ->orderBy('p.name')
                ->orderBy('p.sku')
                ->get([
                    'p.id',
                    'p.sku',
                    'p.barcode',
                    'p.name',
                    'p.category_id',
                    'c.name as category_name',
                    'p.kind',
                    'p.track_serial',
                    'p.sell_price',
                    'p.cost_price',
                    'p.is_active',
                    'ps.qty_on_hand',
                    'ps.avg_cost',
                ]);

            return $rows->map(static function (object $row) use ($includeCost): array {
                $item = [
                    'id' => (string) $row->id,
                    'sku' => (string) $row->sku,
                    'barcode' => $row->barcode === null ? null : (string) $row->barcode,
                    'name' => (string) $row->name,
                    'category_id' => $row->category_id === null ? null : (string) $row->category_id,
                    'category_name' => $row->category_name === null ? null : (string) $row->category_name,
                    'kind' => (string) $row->kind,
                    'track_serial' => (bool) $row->track_serial,
                    'sell_price' => Money::toScale((string) $row->sell_price, Money::SCALE_MONEY),
                    'qty_on_hand' => Money::toScale((string) ($row->qty_on_hand ?? '0'), Money::SCALE_QTY),
                    'is_active' => (bool) $row->is_active,
                ];

                if ($includeCost) {
                    $item['cost_price'] = Money::toScale((string) $row->cost_price, Money::SCALE_COST);
                    $item['avg_cost'] = Money::toScale((string) ($row->avg_cost ?? '0'), Money::SCALE_COST);
                }

                return $item;
            })->all();
        });
    }

    /**
     * Import baris produk (dari CSV/XLSX atau JSON) secara idempotent per (tenant_id, sku).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *     summary: array{total: int, inserted: int, updated: int, failed: int, duration_ms: int},
     *     errors: list<array{row: int, sku: string, reason: string}>
     * }
     */
    public function importRows(string $tenantId, string $userId, array $rows, string $mode = 'upsert'): array
    {
        if (! in_array($mode, ['upsert', 'cost_only'], true)) {
            throw new CatalogRejectedException('Mode import tidak valid. Gunakan upsert atau cost_only.', 'mode');
        }

        $startNs = hrtime(true);

        return DB::transaction(function () use ($tenantId, $userId, $rows, $mode, $startNs): array {
            $db = DB::connection(DB::getDefaultConnection());
            $db->selectOne("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            $requiredPermission = $mode === 'cost_only' ? 'product.update.cost_price' : 'product.create';
            if (! $this->hasRoleOrPermission($db, $tenantId, $userId, ['owner', 'manager'], $requiredPermission)) {
                throw new CatalogForbiddenException('Anda tidak memiliki izin untuk melakukan import katalog pada mode ini.');
            }

            $canUpdateCost = $this->hasRoleOrPermission($db, $tenantId, $userId, ['owner', 'manager'], 'product.update.cost_price');
            $branchId = $this->resolveBranchId($db, $tenantId, null);
            $businessDate = $this->documentNumbers->businessDate($tenantId);
            $importBatchId = (string) Str::uuid7();

            $inserted = 0;
            $updated = 0;
            $failed = 0;
            /** @var list<array{row: int, sku: string, reason: string}> $errors */
            $errors = [];
            /** @var array<string, string> $categoryCache */
            $categoryCache = [];
            $openingStockTotal = '0.00';

            foreach ($rows as $index => $entry) {
                [$rowNumber, $raw] = $this->extractRowPayload($entry, $index);
                $sku = trim((string) ($raw['sku'] ?? ''));

                if ($sku === '') {
                    $failed++;
                    $errors[] = [
                        'row' => $rowNumber,
                        'sku' => '',
                        'reason' => 'SKU wajib diisi.',
                    ];

                    continue;
                }

                if ($mode === 'cost_only') {
                    $costResult = $this->processCostOnlyRow($db, $tenantId, $sku, $raw);
                    if ($costResult !== null) {
                        $failed++;
                        $errors[] = [
                            'row' => $rowNumber,
                            'sku' => $sku,
                            'reason' => $costResult,
                        ];

                        continue;
                    }

                    $updated++;

                    continue;
                }

                $upsertResult = $this->processUpsertRow(
                    db: $db,
                    tenantId: $tenantId,
                    branchId: $branchId,
                    userId: $userId,
                    businessDate: $businessDate,
                    importBatchId: $importBatchId,
                    sku: $sku,
                    raw: $raw,
                    canUpdateCost: $canUpdateCost,
                    categoryCache: $categoryCache,
                );

                if ($upsertResult['error'] !== null) {
                    $failed++;
                    $errors[] = [
                        'row' => $rowNumber,
                        'sku' => $sku,
                        'reason' => $upsertResult['error'],
                    ];

                    continue;
                }

                if ($upsertResult['action'] === 'inserted') {
                    $inserted++;
                } else {
                    $updated++;
                }

                if (Money::compare($upsertResult['opening_value'], '0') > 0) {
                    $openingStockTotal = Money::add($openingStockTotal, $upsertResult['opening_value'], Money::SCALE_MONEY);
                }
            }

            if (Money::compare($openingStockTotal, '0') > 0) {
                $this->ensureOpeningVarianceAccount($db, $tenantId);

                $this->journalPoster->post(
                    tenantId: $tenantId,
                    branchId: $branchId,
                    entryDate: $businessDate,
                    sourceType: 'opening_balance',
                    sourceId: $importBatchId,
                    description: 'Saldo awal persediaan dari import katalog',
                    postedBy: $userId,
                    lines: [
                        ['code' => self::ACCOUNT_INVENTORY, 'debit' => $openingStockTotal, 'memo' => 'Persediaan awal import'],
                        ['code' => self::ACCOUNT_OPENING_VARIANCE, 'credit' => $openingStockTotal, 'memo' => 'Selisih saldo awal'],
                    ],
                );
            }

            $durationMs = (int) round((hrtime(true) - $startNs) / 1_000_000);
            $summary = [
                'total' => count($rows),
                'inserted' => $inserted,
                'updated' => $updated,
                'failed' => $failed,
                'duration_ms' => $durationMs,
            ];

            $this->auditLogger->record(
                tenantId: $tenantId,
                action: 'catalog.import',
                resourceType: 'catalog_import',
                resourceId: $importBatchId,
                before: null,
                after: [
                    'mode' => $mode,
                    'summary' => $summary,
                ],
                reason: null,
                branchId: $branchId,
                actorUserId: $userId,
            );

            return [
                'summary' => $summary,
                'errors' => $errors,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{0: int, 1: array<string, string>}
     */
    private function extractRowPayload(array $entry, int $index): array
    {
        if (isset($entry['row'], $entry['data']) && is_array($entry['data'])) {
            $rowNumber = (int) $entry['row'];
            $source = $entry['data'];
        } else {
            $rowNumber = $index + 1;
            $source = $entry;
        }

        $normalized = [];
        foreach ($source as $key => $value) {
            $normalizedKey = strtolower(trim((string) $key));
            if ($normalizedKey === '') {
                continue;
            }

            if (is_bool($value)) {
                $normalized[$normalizedKey] = $value ? 'true' : 'false';
            } elseif (is_scalar($value) || $value === null) {
                $normalized[$normalizedKey] = trim((string) ($value ?? ''));
            }
        }

        return [$rowNumber, $normalized];
    }

    /**
     * @param  array<string, string>  $raw
     */
    private function processCostOnlyRow(
        ConnectionInterface $db,
        string $tenantId,
        string $sku,
        array $raw,
    ): ?string {
        $costRaw = $raw['cost_price'] ?? '';
        if ($costRaw === '' || ! $this->isNonNegativeNumeric($costRaw)) {
            return 'cost_price wajib berupa angka >= 0 pada mode cost_only.';
        }

        $existing = $db->table('products')
            ->where('tenant_id', $tenantId)
            ->where('sku', $sku)
            ->first(['id']);

        if ($existing === null) {
            return "Produk dengan SKU {$sku} tidak ditemukan.";
        }

        $db->table('products')
            ->where('tenant_id', $tenantId)
            ->where('id', (string) $existing->id)
            ->update([
                'cost_price' => Money::toScale($costRaw, Money::SCALE_COST),
                'updated_at' => now(),
            ]);

        return null;
    }

    /**
     * @param  array<string, string>  $raw
     * @param  array<string, string>  $categoryCache
     * @return array{action: 'inserted'|'updated', opening_value: string, error: ?string}
     */
    private function processUpsertRow(
        ConnectionInterface $db,
        string $tenantId,
        string $branchId,
        string $userId,
        string $businessDate,
        string $importBatchId,
        string $sku,
        array $raw,
        bool $canUpdateCost,
        array &$categoryCache,
    ): array {
        $name = $raw['name'] ?? '';
        if ($name === '') {
            return ['action' => 'inserted', 'opening_value' => '0.00', 'error' => 'Nama produk wajib diisi.'];
        }

        $sellPriceRaw = $raw['sell_price'] ?? '';
        if ($sellPriceRaw === '' || ! $this->isNonNegativeNumeric($sellPriceRaw)) {
            return ['action' => 'inserted', 'opening_value' => '0.00', 'error' => 'sell_price wajib berupa angka >= 0.'];
        }

        $hasCostPrice = array_key_exists('cost_price', $raw) && $raw['cost_price'] !== '';
        $costPriceRaw = $hasCostPrice ? $raw['cost_price'] : '0';
        if (! $this->isNonNegativeNumeric($costPriceRaw)) {
            return ['action' => 'inserted', 'opening_value' => '0.00', 'error' => 'cost_price harus berupa angka >= 0.'];
        }

        $kind = strtolower($raw['kind'] ?? 'goods');
        if ($kind === '') {
            $kind = 'goods';
        }
        if (! in_array($kind, ['goods', 'digital', 'service'], true)) {
            return ['action' => 'inserted', 'opening_value' => '0.00', 'error' => 'kind harus goods, digital, atau service.'];
        }

        $openingQtyRaw = ($raw['opening_qty'] ?? '') !== '' ? $raw['opening_qty'] : '0';
        if (! $this->isNonNegativeNumeric($openingQtyRaw)) {
            return ['action' => 'inserted', 'opening_value' => '0.00', 'error' => 'opening_qty harus berupa angka >= 0.'];
        }

        $trackSerial = $this->parseBoolean($raw['track_serial'] ?? 'false');
        $barcode = ($raw['barcode'] ?? '') !== '' ? $raw['barcode'] : null;
        $categoryName = $raw['category'] ?? ($raw['category_name'] ?? '');
        $categoryId = $categoryName !== '' ? $this->resolveOrCreateCategory($db, $tenantId, $categoryName, $categoryCache) : null;

        $sellPrice = Money::toScale($sellPriceRaw, Money::SCALE_MONEY);
        $costPrice = Money::toScale($costPriceRaw, Money::SCALE_COST);
        $openingQty = Money::toScale($openingQtyRaw, Money::SCALE_QTY);
        $now = now();

        $existing = $db->table('products')
            ->where('tenant_id', $tenantId)
            ->where('sku', $sku)
            ->first(['id']);

        if ($existing !== null) {
            $updateData = [
                'barcode' => $barcode,
                'name' => $name,
                'category_id' => $categoryId,
                'kind' => $kind,
                'track_serial' => $trackSerial,
                'sell_price' => $sellPrice,
                'updated_at' => $now,
            ];

            if ($canUpdateCost && $hasCostPrice) {
                $updateData['cost_price'] = $costPrice;
            }

            $db->table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', (string) $existing->id)
                ->update($updateData);

            return ['action' => 'updated', 'opening_value' => '0.00', 'error' => null];
        }

        $productId = (string) Str::uuid7();
        $db->table('products')->insert([
            'id' => $productId,
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'barcode' => $barcode,
            'name' => $name,
            'category_id' => $categoryId,
            'kind' => $kind,
            'track_serial' => $trackSerial,
            'sell_price' => $sellPrice,
            'cost_price' => $costPrice,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $openingValue = '0.00';
        if (Money::compare($openingQty, '0') > 0) {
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
                [$tenantId, $branchId, $productId, $openingQty, $costPrice],
            );

            $db->table('stock_movements')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'product_id' => $productId,
                'lot_id' => null,
                'qty_change' => $openingQty,
                'unit_cost' => $costPrice,
                'reason' => 'adjustment',
                'ref_type' => 'opening_balance',
                'ref_id' => $importBatchId,
                'business_date' => $businessDate,
                'occurred_at' => $now,
                'created_by' => $userId,
            ]);

            $rawLineValue = Money::mul($openingQty, $costPrice, 4);
            $openingValue = Money::add($rawLineValue, '0.0050', Money::SCALE_MONEY);
        }

        return ['action' => 'inserted', 'opening_value' => $openingValue, 'error' => null];
    }

    /**
     * @param  array<string, string>  $categoryCache
     */
    private function resolveOrCreateCategory(
        ConnectionInterface $db,
        string $tenantId,
        string $name,
        array &$categoryCache,
    ): string {
        $cacheKey = strtolower($name);
        if (isset($categoryCache[$cacheKey])) {
            return $categoryCache[$cacheKey];
        }

        $existing = $db->table('categories')
            ->where('tenant_id', $tenantId)
            ->whereNull('parent_id')
            ->where('name', $name)
            ->first(['id']);

        if ($existing !== null) {
            $categoryCache[$cacheKey] = (string) $existing->id;

            return $categoryCache[$cacheKey];
        }

        $categoryId = (string) Str::uuid7();
        $now = now();

        $db->table('categories')->insert([
            'id' => $categoryId,
            'tenant_id' => $tenantId,
            'parent_id' => null,
            'name' => $name,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $categoryCache[$cacheKey] = $categoryId;

        return $categoryId;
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

    private function isNonNegativeNumeric(string $value): bool
    {
        return preg_match('/^\d+(\.\d+)?$/', trim($value)) === 1;
    }

    private function parseBoolean(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'ya'], true);
    }
}
