<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{
    /**
     * Authoritative 4 seeded tenant roles from DECISION_LOG.md D-009 & permissions.md §A.1.
     *
     * @var list<array{code: string, name: string}>
     */
    public const ROLES = [
        ['code' => 'owner', 'name' => 'Owner'],
        ['code' => 'manager', 'name' => 'Manager'],
        ['code' => 'kasir', 'name' => 'Kasir'],
        ['code' => 'staff', 'name' => 'Staff'],
    ];

    /**
     * Role -> permission codes matrix from docs/02_SYSTEM_DESIGN/permissions.md §C.
     * Note: backup.trigger & backup.restore are intentionally never assigned to any tenant role.
     *
     * @var array<string, list<string>>
     */
    private const ROLE_PERMISSION_MATRIX = [
        'owner' => [
            'sale.create',
            'sale.view',
            'sale.void',
            'sale.refund',
            'sale.discount.apply',
            'sale.discount.override',
            'sale.price_override',
            'transaction.receipt.reprint',
            'product.view',
            'product.create',
            'product.update.sell_price',
            'product.update.cost_price',
            'product.cost_price.view',
            'product.delete',
            'stock.adjust',
            'stock.opname',
            'purchase.create',
            'purchase.update.cost',
            'customer.view',
            'customer.pii.view',
            'customer.receivable.writeoff',
            'cash.shift.open',
            'cash.shift.close',
            'cash.shift.close.variance',
            'cash.reconcile',
            'cash.view',
            'finance.expense.create',
            'report.view',
            'report.profit.view',
            'report.cost.view',
            'data.export',
            'user.manage',
            'user.reset_password',
            'device.enroll',
            'settings.tax.update',
            'settings.discount_policy.update',
            'settings.business.update',
            'digital.provider.manage',
            'digital.markup.update',
            'audit.view',
            'audit.export',
        ],
        'manager' => [
            'sale.create',
            'sale.view',
            'sale.void',
            'sale.refund',
            'sale.discount.apply',
            'sale.discount.override',
            'sale.price_override',
            'transaction.receipt.reprint',
            'product.view',
            'product.create',
            'product.update.sell_price',
            'product.update.cost_price',
            'product.cost_price.view',
            'stock.adjust',
            'stock.opname',
            'purchase.create',
            'purchase.update.cost',
            'customer.view',
            'customer.pii.view',
            'cash.shift.open',
            'cash.shift.close',
            'cash.shift.close.variance',
            'cash.reconcile',
            'cash.view',
            'finance.expense.create',
            'report.view',
            'report.profit.view',
            'report.cost.view',
            'data.export',
            'user.manage',
            'user.reset_password',
            'device.enroll',
            'digital.markup.update',
            'audit.view',
        ],
        'kasir' => [
            'sale.create',
            'sale.view',
            'sale.void',
            'sale.refund',
            'sale.discount.apply',
            'transaction.receipt.reprint',
            'product.view',
            'customer.view',
            'customer.pii.view',
            'cash.shift.open',
            'cash.shift.close',
            'cash.view',
        ],
        'staff' => [
            'sale.view',
            'product.view',
            'stock.adjust',
            'stock.opname',
            'purchase.create',
            'cash.shift.open',
            'cash.shift.close',
        ],
    ];

    public function run(): void
    {
        /** @var list<string> $tenantIds */
        $tenantIds = DB::table('tenants')->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all();

        if ($tenantIds === []) {
            $this->call(TenantSeeder::class);
            $tenantIds = [TenantSeeder::DEFAULT_TENANT_ID];
        }

        if (DB::table('permissions')->count() < count(PermissionSeeder::PERMISSIONS)) {
            $this->call(PermissionSeeder::class);
        }

        foreach ($tenantIds as $tenantId) {
            $this->seedForTenant($tenantId);
        }
    }

    public function seedForTenant(string $tenantId): void
    {
        $now = now();

        $roleRows = array_map(
            static fn (array $role): array => [
                'tenant_id' => $tenantId,
                'code' => $role['code'],
                'name' => $role['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            self::ROLES,
        );

        DB::table('roles')->upsert(
            $roleRows,
            ['tenant_id', 'code'],
            ['name', 'updated_at'],
        );

        /** @var array<string, string> $roleIdsByCode */
        $roleIdsByCode = DB::table('roles')
            ->where('tenant_id', $tenantId)
            ->pluck('id', 'code')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        /** @var array<string, string> $permissionIdsByCode */
        $permissionIdsByCode = DB::table('permissions')
            ->pluck('id', 'code')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        $pivotRows = [];
        foreach (self::ROLE_PERMISSION_MATRIX as $roleCode => $permissionCodes) {
            $roleId = $roleIdsByCode[$roleCode] ?? null;
            if ($roleId === null) {
                continue;
            }

            foreach ($permissionCodes as $permissionCode) {
                $permissionId = $permissionIdsByCode[$permissionCode] ?? null;
                if ($permissionId === null) {
                    continue;
                }

                $pivotRows[] = [
                    'tenant_id' => $tenantId,
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                ];
            }
        }

        if ($pivotRows !== []) {
            DB::table('role_permissions')->insertOrIgnore($pivotRows);
        }
    }
}
