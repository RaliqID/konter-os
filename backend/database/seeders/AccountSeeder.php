<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccountSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<string> $tenantIds */
        $tenantIds = DB::table('tenants')->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all();

        if ($tenantIds === []) {
            $this->call(TenantSeeder::class);
            $tenantIds = [TenantSeeder::DEFAULT_TENANT_ID];
        }

        foreach ($tenantIds as $tenantId) {
            $this->seedForTenant($tenantId);
        }
    }

    public function seedForTenant(string $tenantId): void
    {
        $now = now();

        $rows = array_map(
            static fn (array $account): array => [
                'tenant_id' => $tenantId,
                'code' => $account['code'],
                'name' => $account['name'],
                'type' => $account['type'],
                'is_cash' => $account['is_cash'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            self::defaultAccounts(),
        );

        DB::table('accounts')->upsert(
            $rows,
            ['tenant_id', 'code'],
            ['name', 'type', 'is_cash', 'is_active', 'updated_at'],
        );
    }

    /**
     * Authoritative 25 default COA accounts from docs/02_SYSTEM_DESIGN/database-design.md §C.
     *
     * @return list<array{code: string, name: string, type: string, is_cash: bool}>
     */
    public static function defaultAccounts(): array
    {
        return [
            ['code' => '1101', 'name' => 'Kas Laci (till)', 'type' => 'asset', 'is_cash' => true],
            ['code' => '1102', 'name' => 'Kas Kecil (petty cash)', 'type' => 'asset', 'is_cash' => true],
            ['code' => '1110', 'name' => 'Bank', 'type' => 'asset', 'is_cash' => true],
            ['code' => '1111', 'name' => 'E-Wallet / QRIS', 'type' => 'asset', 'is_cash' => true],
            ['code' => '1200', 'name' => 'Piutang Usaha', 'type' => 'asset', 'is_cash' => false],
            ['code' => '1300', 'name' => 'Persediaan Barang', 'type' => 'asset', 'is_cash' => false],
            ['code' => '1400', 'name' => 'PPN Masukan', 'type' => 'asset', 'is_cash' => false],
            ['code' => '2100', 'name' => 'Utang Supplier', 'type' => 'liability', 'is_cash' => false],
            ['code' => '2200', 'name' => 'PPN Keluaran', 'type' => 'liability', 'is_cash' => false],
            ['code' => '2300', 'name' => 'Pinjaman Owner', 'type' => 'liability', 'is_cash' => false],
            ['code' => '3100', 'name' => 'Modal Owner', 'type' => 'equity', 'is_cash' => false],
            ['code' => '3200', 'name' => 'Prive / Draw Owner', 'type' => 'equity', 'is_cash' => false],
            ['code' => '3300', 'name' => 'Laba Ditahan', 'type' => 'equity', 'is_cash' => false],
            ['code' => '3900', 'name' => 'Selisih Saldo Awal', 'type' => 'equity', 'is_cash' => false],
            ['code' => '4100', 'name' => 'Penjualan Barang', 'type' => 'revenue', 'is_cash' => false],
            ['code' => '4200', 'name' => 'Penjualan Digital (pulsa/data)', 'type' => 'revenue', 'is_cash' => false],
            ['code' => '4300', 'name' => 'Penjualan Jasa', 'type' => 'revenue', 'is_cash' => false],
            ['code' => '4900', 'name' => 'Pendapatan Lain (selisih kas lebih, ongkir ditagih)', 'type' => 'revenue', 'is_cash' => false],
            ['code' => '5000', 'name' => 'HPP Barang', 'type' => 'expense', 'is_cash' => false],
            ['code' => '5100', 'name' => 'HPP Digital (modal provider)', 'type' => 'expense', 'is_cash' => false],
            ['code' => '5200', 'name' => 'HPP Jasa (material langsung)', 'type' => 'expense', 'is_cash' => false],
            ['code' => '5300', 'name' => 'Selisih Pembulatan Kembalian', 'type' => 'expense', 'is_cash' => false],
            ['code' => '5400', 'name' => 'Selisih Kas Shift (kurang)', 'type' => 'expense', 'is_cash' => false],
            ['code' => '5900', 'name' => 'Kerugian Sengketa Provider', 'type' => 'expense', 'is_cash' => false],
            ['code' => '6100', 'name' => 'Beban Operasional', 'type' => 'expense', 'is_cash' => false],
            ['code' => '6200', 'name' => 'Gaji & Kasbon', 'type' => 'expense', 'is_cash' => false],
            ['code' => '6300', 'name' => 'Sewa & Utilitas', 'type' => 'expense', 'is_cash' => false],
        ];
    }
}
