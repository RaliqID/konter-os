<?php

namespace Database\Seeders;

use App\Modules\Customers\Services\ReceivableService;
use App\Modules\Digital\Services\DigitalService;
use App\Modules\Finance\Services\ExpenseService;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Sales\Services\SalesService;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Database\Connection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Data demo untuk mencoba fitur tanpa menunggu konter nyata.
 *
 * Prinsip yang dijaga:
 *  1. Semua transaksi dibuat lewat SERVICE ASLI (SalesService, ShiftService,
 *     ReceivableService, DigitalService, ExpenseService) — bukan INSERT manual.
 *     Konsekuensinya jurnal double-entry, mutasi stok, audit log, dan rekonsiliasi
 *     shift benar-benar terbentuk seperti pemakaian nyata. Kalau seeder menulis
 *     baris sendiri, demo akan menampilkan angka yang tidak bisa dipertanggungjawabkan.
 *  2. Tenant demo TERPISAH dari tenant pilot supaya angka demo tidak bercampur
 *     dengan data uji/nyata, dan bisa dihapus tanpa menyentuh data asli.
 *  3. Seeder menolak berjalan di produksi. Kata sandi demo hanya untuk lokal.
 *  4. Idempoten: aman dijalankan ulang. Kalau transaksi demo sudah ada, alur
 *     transaksi dilewati (hanya akun & katalog yang di-upsert).
 */
final class DemoDataSeeder extends Seeder
{
    public const TENANT_ID = '01900000-0000-7000-8000-00000000d001';

    public const BRANCH_ID = '01900000-0000-7000-8000-00000000d002';

    public const BRANCH_2_ID = '01900000-0000-7000-8000-00000000d003';

    public const SHIFT_ID = '01900000-0000-7000-8000-00000000d010';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoDataSeeder menolak berjalan di APP_ENV=production.');

            return;
        }

        $migrator = DB::connection('pgsql_migrator');
        $password = (string) config('konter.demo.password', '');

        if (mb_strlen($password) < 12) {
            $this->command?->error('KONTER_DEMO_PASSWORD minimal 12 karakter (config/konter.php).');

            return;
        }

        $this->seedTenant($migrator);
        $this->seedReferenceData($migrator);

        $users = $this->seedUsers($migrator, $password);
        $tillId = $this->seedCashAccounts($migrator);
        [$goods, $services, $digitalProducts] = $this->seedCatalog($migrator, $users['owner']);
        $customers = $this->seedCustomers($migrator);

        // Jaring pengaman: kalau run sebelumnya mati di tengah (pernah terjadi), cache
        // stok bisa tertinggal tanpa movement penjelas. Tambahkan baris koreksi supaya
        // INV-4 (cache stok = jumlah movement) kembali bersih, bukan dibiarkan drift.
        $repaired = $this->repairStockExplanations($migrator, $users['owner']);

        if ($repaired > 0) {
            $this->command?->warn("{$repaired} baris stok demo dikoreksi agar bisa dijelaskan oleh stock_movements.");
        }

        // Saldo awal (kas + persediaan) dijurnal lebih dulu, sebelum transaksi apa pun.
        // Aman dipanggil berkali-kali: setiap jurnal dikenali dari deskripsinya.
        $this->postOpeningAndDrawJournals($migrator, $users['owner']);

        $existingTransactions = $migrator->table('transactions')
            ->where('tenant_id', self::TENANT_ID)
            ->count();

        if ($existingTransactions > 0) {
            $this->command?->warn("Data demo sudah ada ({$existingTransactions} transaksi). Alur transaksi dilewati.");

            return;
        }

        $cashierId = $users['kasir'];
        $ownerId = $users['owner'];

        /** @var SalesService $sales */
        $sales = app(SalesService::class);
        /** @var ShiftService $shifts */
        $shifts = app(ShiftService::class);
        /** @var ReceivableService $receivables */
        $receivables = app(ReceivableService::class);
        /** @var DigitalService $digital */
        $digital = app(DigitalService::class);
        /** @var ExpenseService $expenses */
        $expenses = app(ExpenseService::class);

        // --- Shift pagi: dijalankan lalu ditutup dengan kas pas (variance 0) ---
        $morning = $shifts->openShift(
            tenantId: self::TENANT_ID,
            userId: $cashierId,
            openingFloat: '200000.00',
            branchId: self::BRANCH_ID,
            cashAccountId: $tillId,
        );

        $sale1 = $sales->createSale(
            payload: [
                'items' => [
                    ['product_id' => $goods['tempered'], 'qty' => '2'],
                    ['product_id' => $goods['charger'], 'qty' => '1'],
                ],
                'payment' => ['method' => 'cash', 'cash_received' => '200000.00'],
            ],
            tenantId: self::TENANT_ID,
            cashierId: $cashierId,
            idempotencyKey: 'demo-sale-1',
        );

        $sales->createSale(
            payload: [
                'items' => [['product_id' => $goods['casing'], 'qty' => '1']],
                'payment' => ['method' => 'qris', 'cash_received' => null, 'reference' => 'QRIS-DEMO-001'],
            ],
            tenantId: self::TENANT_ID,
            cashierId: $cashierId,
            idempotencyKey: 'demo-sale-2',
        );

        // Penjualan sebagian -> piutang pelanggan (untuk mencoba menu Piutang).
        $partial = $sales->createSale(
            payload: [
                'items' => [
                    ['product_id' => $services['anti_gores'], 'qty' => '1'],
                    ['product_id' => $goods['kabel'], 'qty' => '1'],
                ],
                'payment' => ['method' => 'cash', 'cash_received' => '20000.00'],
                'customer_id' => $customers['budi'],
            ],
            tenantId: self::TENANT_ID,
            cashierId: $cashierId,
            idempotencyKey: 'demo-sale-3',
        );

        // Pembelian digital: pending -> settle (untuk mencoba alur pulsa).
        $digitalPurchase = $digital->purchase(
            tenantId: self::TENANT_ID,
            userId: $cashierId,
            payload: [
                'digital_product_id' => $digitalProducts['pulsa10'],
                'destination' => '081234567890',
                'payment_method' => 'cash',
            ],
        );

        $digital->manualSettle(
            tenantId: self::TENANT_ID,
            userId: $ownerId,
            digitalTransactionId: (string) $digitalPurchase['id'],
            status: 'success',
            reason: 'Konfirmasi manual demo (provider belum terhubung)',
            providerRef: 'TSEL-DEMO-OK',
        );

        // Pengeluaran kas dari laci -> ikut mengurangi expected cash shift.
        $expenses->record(
            tenantId: self::TENANT_ID,
            userId: $ownerId,
            cashAccountId: $tillId,
            category: 'Bensin kurir',
            amount: '25000.00',
            expenseAccountCode: '6100',
            note: 'Antar pesanan pelanggan',
        );

        // Pelunasan sebagian piutang -> sisa piutang masih terbuka.
        $receivableId = (string) $migrator->table('receivables')
            ->where('transaction_id', $partial['id'])
            ->value('id');

        if ($receivableId !== '') {
            $receivables->pay(
                tenantId: self::TENANT_ID,
                userId: $cashierId,
                receivableId: $receivableId,
                amount: '10000.00',
                method: 'cash',
                reference: 'CICIL-DEMO-1',
            );
        }

        // Tutup shift dengan kas fisik = kas seharusnya (variance 0).
        $expected = $shifts->expectedCash(
            self::TENANT_ID,
            (string) $morning['id'],
            (string) $morning['opening_float'],
        );

        $shifts->closeShift(
            tenantId: self::TENANT_ID,
            userId: $cashierId,
            shiftId: (string) $morning['id'],
            cashCounted: $expected,
        );

        // --- Shift berikutnya DIBUKA dan dibiarkan terbuka ---
        // Supaya pengguna bisa langsung mencoba POS (penjualan menolak tanpa shift).
        // Pembukanya OWNER: laci demo jangan "dikuasai" kasir, biar login demo mana pun
        // tetap melihat laci dengan jujur (is_mine hanya benar untuk owner).
        $migrator->table('cash_shifts')->insert([
            'id' => self::SHIFT_ID,
            'tenant_id' => self::TENANT_ID,
            'branch_id' => self::BRANCH_ID,
            'cash_account_id' => $tillId,
            'opened_by' => $ownerId,
            'opened_at' => now(),
            'opening_float' => '200000.00',
            'business_date' => now()->format('Y-m-d'),
            'status' => 'open',
        ]);

        $this->postOpeningAndDrawJournals($migrator, $ownerId);

        $this->command?->info(sprintf(
            'Demo siap. Penjualan #1 %s (total %s), shift ditutup dengan kas %s, 1 piutang terbuka, 1 shift baru dibuka.',
            $sale1['doc_no'],
            $sale1['total'],
            $expected,
        ));
    }

    private function seedTenant(Connection $migrator): void
    {
        $now = now();

        $migrator->table('tenants')->upsert([[
            'id' => self::TENANT_ID,
            'name' => 'Konter Demo',
            'timezone' => 'Asia/Jakarta',
            'business_cutoff_time' => '03:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['id'], ['name', 'timezone', 'business_cutoff_time', 'updated_at']);

        $migrator->table('branches')->upsert([
            [
                'id' => self::BRANCH_ID,
                'tenant_id' => self::TENANT_ID,
                'code' => 'PUSAT',
                'name' => 'Konter Demo Pusat',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => self::BRANCH_2_ID,
                'tenant_id' => self::TENANT_ID,
                'code' => 'CABANG2',
                'name' => 'Konter Demo Cabang 2',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['tenant_id', 'code'], ['name', 'timezone', 'is_active', 'updated_at']);
    }

    private function seedReferenceData(Connection $migrator): void
    {
        // COA + role + permission memakai seeder yang sudah ada supaya demo
        // memakai bagan akun & matriks izin yang sama dengan produksi.
        app(AccountSeeder::class)->seedForTenant(self::TENANT_ID);
        app(RoleSeeder::class)->seedForTenant(self::TENANT_ID);

        $missing = [];

        foreach (['owner', 'manager', 'kasir', 'staff'] as $roleCode) {
            if (! $migrator->table('roles')->where('tenant_id', self::TENANT_ID)->where('code', $roleCode)->exists()) {
                $missing[] = $roleCode;
            }
        }

        if ($missing !== []) {
            $this->command?->warn('Role belum lengkap untuk tenant demo: '.implode(', ', $missing).'. Jalankan RoleSeeder lebih dulu.');
        }
    }

    /**
     * @return array{owner: string, manager: string, kasir: string, staff: string}
     */
    private function seedUsers(Connection $migrator, string $password): array
    {
        $people = [
            'owner' => ['name' => 'Rina (Pemilik)', 'email' => 'owner@demo.konter.local', 'role' => 'owner'],
            'manager' => ['name' => 'Dewi (Manager)', 'email' => 'manager@demo.konter.local', 'role' => 'manager'],
            'kasir' => ['name' => 'Agus (Kasir)', 'email' => 'kasir@demo.konter.local', 'role' => 'kasir'],
            'staff' => ['name' => 'Bima (Staff)', 'email' => 'staff@demo.konter.local', 'role' => 'staff'],
        ];

        $ids = [];

        foreach ($people as $key => $person) {
            $existingId = (string) $migrator->table('users')
                ->where('tenant_id', self::TENANT_ID)
                ->where('email', $person['email'])
                ->value('id');

            $userId = $existingId !== '' ? $existingId : (string) Str::uuid7();

            if ($existingId !== '') {
                $migrator->table('users')->where('id', $userId)->update([
                    'name' => $person['name'],
                    'password_hash' => Hash::make($password),
                    'status' => 'active',
                    'default_branch_id' => self::BRANCH_ID,
                    'updated_at' => now(),
                ]);
            } else {
                $migrator->table('users')->insert([
                    'id' => $userId,
                    'tenant_id' => self::TENANT_ID,
                    'name' => $person['name'],
                    'email' => $person['email'],
                    'password_hash' => Hash::make($password),
                    'status' => 'active',
                    'default_branch_id' => self::BRANCH_ID,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $roleId = (string) $migrator->table('roles')
                ->where('tenant_id', self::TENANT_ID)
                ->where('code', $person['role'])
                ->value('id');

            if ($roleId !== '') {
                $assigned = $migrator->table('user_role_assignments')
                    ->where('user_id', $userId)
                    ->where('role_id', $roleId)
                    ->exists();

                if (! $assigned) {
                    $migrator->table('user_role_assignments')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => self::TENANT_ID,
                        'user_id' => $userId,
                        'role_id' => $roleId,
                        'branch_id' => null,
                        'assigned_at' => now(),
                    ]);
                }
            }

            $ids[$key] = $userId;
        }

        return $ids;
    }

    private function seedCashAccounts(Connection $migrator): string
    {
        $account = static fn (string $code): string => (string) $migrator->table('accounts')
            ->where('tenant_id', self::TENANT_ID)
            ->where('code', $code)
            ->value('id');

        $rows = [
            ['name' => 'Kas Laci Utama', 'code' => '1101', 'kind' => 'till'],
            ['name' => 'Bank BCA', 'code' => '1110', 'kind' => 'bank'],
            ['name' => 'QRIS / E-Wallet', 'code' => '1111', 'kind' => 'ewallet'],
        ];

        $tillId = '';

        foreach ($rows as $row) {
            $existingId = (string) $migrator->table('cash_accounts')
                ->where('tenant_id', self::TENANT_ID)
                ->where('branch_id', self::BRANCH_ID)
                ->where('name', $row['name'])
                ->value('id');

            if ($existingId !== '') {
                if ($row['kind'] === 'till') {
                    $tillId = $existingId;
                }

                continue;
            }

            $id = (string) Str::uuid7();
            $migrator->table('cash_accounts')->insert([
                'id' => $id,
                'tenant_id' => self::TENANT_ID,
                'branch_id' => self::BRANCH_ID,
                'account_id' => $account($row['code']),
                'name' => $row['name'],
                'kind' => $row['kind'],
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($row['kind'] === 'till') {
                $tillId = $id;
            }
        }

        return $tillId;
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array<string, string>}
     */
    private function seedCatalog(Connection $migrator, string $actorUserId): array
    {
        $goodsSpecs = [
            'tempered' => ['sku' => 'AKS-TG-001', 'name' => 'Tempered Glass Universal', 'sell' => '35000.00', 'cost' => '15000.0000', 'qty' => '24.000'],
            'charger' => ['sku' => 'AKS-CH-020', 'name' => 'Charger 20W Fast', 'sell' => '75000.00', 'cost' => '42000.0000', 'qty' => '12.000'],
            'casing' => ['sku' => 'AKS-CS-003', 'name' => 'Casing Silikon Bening', 'sell' => '30000.00', 'cost' => '12000.0000', 'qty' => '18.000'],
            'kabel' => ['sku' => 'AKS-KB-004', 'name' => 'Kabel USB-C 1m', 'sell' => '25000.00', 'cost' => '9000.0000', 'qty' => '30.000'],
        ];

        $serviceSpecs = [
            'anti_gores' => ['sku' => 'JSA-AG-001', 'name' => 'Pasang Anti Gores', 'sell' => '15000.00', 'cost' => '0.0000'],
            'servis_ringan' => ['sku' => 'JSA-SR-002', 'name' => 'Servis Ringan (bersih HP)', 'sell' => '50000.00', 'cost' => '5000.0000'],
        ];

        $goods = [];
        $services = [];

        foreach ($goodsSpecs as $key => $spec) {
            $productId = (string) $migrator->table('products')
                ->where('tenant_id', self::TENANT_ID)->where('sku', $spec['sku'])->value('id');

            if ($productId === '') {
                $productId = (string) Str::uuid7();
                $migrator->table('products')->insert([
                    'id' => $productId,
                    'tenant_id' => self::TENANT_ID,
                    'sku' => $spec['sku'],
                    'name' => $spec['name'],
                    'kind' => 'goods',
                    'track_serial' => false,
                    'sell_price' => $spec['sell'],
                    'cost_price' => $spec['cost'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $goods[$key] = $productId;

            $stockExists = $migrator->table('product_stock')
                ->where('tenant_id', self::TENANT_ID)
                ->where('branch_id', self::BRANCH_ID)
                ->where('product_id', $productId)
                ->exists();

            if (! $stockExists) {
                // Stok + movement pembuka harus ATOMIK. Kalau tidak, kegagalan di
                // tengah (mis. created_by NOT NULL) meninggalkan cache stok tanpa
                // penjelasan movement — persis drift yang dideteksi INV-4.
                $migrator->transaction(function () use ($migrator, $productId, $spec, $actorUserId): void {
                    $migrator->table('product_stock')->insert([
                        'tenant_id' => self::TENANT_ID,
                        'branch_id' => self::BRANCH_ID,
                        'product_id' => $productId,
                        'qty_on_hand' => $spec['qty'],
                        'avg_cost' => $spec['cost'],
                        'updated_at' => now(),
                    ]);

                    $migrator->table('stock_movements')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => self::TENANT_ID,
                        'branch_id' => self::BRANCH_ID,
                        'product_id' => $productId,
                        'lot_id' => null,
                        'qty_change' => $spec['qty'],
                        'unit_cost' => $spec['cost'],
                        'reason' => 'adjustment',
                        'ref_type' => 'opening_balance',
                        'ref_id' => null,
                        'business_date' => now()->format('Y-m-d'),
                        'occurred_at' => now(),
                        'created_by' => $actorUserId,
                    ]);
                });
            }
        }

        foreach ($serviceSpecs as $key => $spec) {
            $productId = (string) $migrator->table('products')
                ->where('tenant_id', self::TENANT_ID)->where('sku', $spec['sku'])->value('id');

            if ($productId === '') {
                $productId = (string) Str::uuid7();
                $migrator->table('products')->insert([
                    'id' => $productId,
                    'tenant_id' => self::TENANT_ID,
                    'sku' => $spec['sku'],
                    'name' => $spec['name'],
                    'kind' => 'service',
                    'track_serial' => false,
                    'sell_price' => $spec['sell'],
                    'cost_price' => $spec['cost'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $services[$key] = $productId;
        }

        // Produk digital: provider + denominasi pulsa.
        $providerId = (string) $migrator->table('providers')
            ->where('tenant_id', self::TENANT_ID)->where('code', 'TSEL')->value('id');

        if ($providerId === '') {
            $providerId = (string) Str::uuid7();
            $migrator->table('providers')->insert([
                'id' => $providerId,
                'tenant_id' => self::TENANT_ID,
                'code' => 'TSEL',
                'name' => 'Telkomsel',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $digitalSpecs = [
            'pulsa10' => ['label' => 'Pulsa Telkomsel 10.000', 'denom' => '10000.00', 'cost' => '10250.0000', 'sell' => '12000.00'],
            'pulsa25' => ['label' => 'Pulsa Telkomsel 25.000', 'denom' => '25000.00', 'cost' => '24750.0000', 'sell' => '27000.00'],
            'kuota10' => ['label' => 'Paket Data 10 GB / 30 hari', 'denom' => '65000.00', 'cost' => '58000.0000', 'sell' => '65000.00'],
        ];

        $digitalProducts = [];

        foreach ($digitalSpecs as $key => $spec) {
            $digitalId = (string) $migrator->table('digital_products')
                ->where('tenant_id', self::TENANT_ID)->where('label', $spec['label'])->value('id');

            if ($digitalId === '') {
                $digitalId = (string) Str::uuid7();
                $migrator->table('digital_products')->insert([
                    'id' => $digitalId,
                    'tenant_id' => self::TENANT_ID,
                    'provider_id' => $providerId,
                    'product_id' => null,
                    'denomination' => $spec['denom'],
                    'label' => $spec['label'],
                    'provider_cost' => $spec['cost'],
                    'sell_price' => $spec['sell'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $digitalProducts[$key] = $digitalId;
        }

        return [$goods, $services, $digitalProducts];
    }

    /**
     * Jurnal saldo awal & penarikan kas.
     *
     * Kenapa perlu: uang di laci dan stok yang diisi lewat seeder adalah ASET NYATA.
     * Kalau tidak dijurnal, buku akan melaporkan persediaan negatif dan kas yang
     * tidak cocok dengan laci. Di konter nyata, owner juga menarik sebagian uang
     * setelah tutup shift dan menyisakan uang awal untuk shift berikutnya — itu
     * penarikan (Prive), bukan hilang.
     *
     * Idempoten: setiap jurnal dikenali dari deskripsinya, jadi seeder boleh
     * dijalankan berulang tanpa menggandakan jurnal.
     */
    private function postOpeningAndDrawJournals(Connection $migrator, string $ownerId): void
    {
        /** @var JournalPoster $poster */
        $poster = app(JournalPoster::class);
        $businessDate = now()->format('Y-m-d');

        $hasEntry = static fn (string $description): bool => $migrator->table('journal_entries')
            ->where('tenant_id', self::TENANT_ID)
            ->where('description', $description)
            ->exists();

        // 1. Modal awal kas: uang laci yang disetor owner ke kasir.
        $cashDescription = 'Saldo awal kas demo';

        if (! $hasEntry($cashDescription)) {
            $poster->post(
                tenantId: self::TENANT_ID,
                branchId: self::BRANCH_ID,
                entryDate: $businessDate,
                sourceType: 'opening_balance',
                sourceId: null,
                description: $cashDescription,
                postedBy: $ownerId,
                lines: [
                    ['code' => '1101', 'debit' => '200000.00', 'memo' => 'modal awal kas laci'],
                    ['code' => '3100', 'credit' => '200000.00', 'memo' => 'modal owner'],
                ],
            );
        }

        // 2. Saldo awal persediaan: barang yang sudah ada di rak saat mulai.
        $stockValue = (string) $migrator->selectOne(
            'SELECT COALESCE(SUM(s.qty_on_hand * s.avg_cost), 0)::text AS v FROM product_stock s WHERE s.tenant_id = ?',
            [self::TENANT_ID],
        )->v;

        $inventoryBalance = (string) $migrator->selectOne(
            <<<'SQL'
                SELECT COALESCE(ab.balance, 0)::text AS v
                FROM account_balances ab
                INNER JOIN accounts a ON a.id = ab.account_id AND a.tenant_id = ab.tenant_id
                WHERE ab.tenant_id = ? AND a.code = '1300'
            SQL,
            [self::TENANT_ID],
        )->v;

        $inventoryDelta = bcsub($stockValue, $inventoryBalance, 2);

        if (bccomp($inventoryDelta, '0', 2) > 0) {
            $poster->post(
                tenantId: self::TENANT_ID,
                branchId: self::BRANCH_ID,
                entryDate: $businessDate,
                sourceType: 'opening_balance',
                sourceId: null,
                description: 'Saldo awal persediaan demo',
                postedBy: $ownerId,
                lines: [
                    ['code' => '1300', 'debit' => $inventoryDelta, 'memo' => 'persediaan awal'],
                    ['code' => '3900', 'credit' => $inventoryDelta, 'memo' => 'selisih saldo awal'],
                ],
            );
        }

        // 3. Penarikan kas setelah tutup shift: fisik laci dikurangi uang awal shift
        //    berikutnya. Hanya dicatat kalau memang ada shift tertutup.
        $drawDescription = 'Penarikan kas setelah shift demo';

        $this->reconcileDemoBalances($migrator, $ownerId);

        if (! $hasEntry($drawDescription)) {
            $counted = (string) $migrator->table('shift_closings')
                ->where('tenant_id', self::TENANT_ID)
                ->orderByDesc('closed_at')
                ->value('cash_counted');

            $openFloat = (string) $migrator->table('cash_shifts')
                ->where('tenant_id', self::TENANT_ID)
                ->where('status', 'open')
                ->value('opening_float');

            if ($counted !== '' && $openFloat !== '') {
                $draw = bcsub($counted, $openFloat, 2);

                if (bccomp($draw, '0', 2) > 0) {
                    $poster->post(
                        tenantId: self::TENANT_ID,
                        branchId: self::BRANCH_ID,
                        entryDate: $businessDate,
                        sourceType: 'owner_draw',
                        sourceId: null,
                        description: $drawDescription,
                        postedBy: $ownerId,
                        lines: [
                            ['code' => '3200', 'debit' => $draw, 'memo' => 'owner menarik kas'],
                            ['code' => '1101', 'credit' => $draw, 'memo' => 'kas laci berkurang'],
                        ],
                    );
                }
            }
        }
    }

    /**
     * Rekonsiliasi data demo ke kondisi yang bisa dipertanggungjawabkan.
     *
     * Pendekatan: hitung SELISIH saldo saat ini terhadap target, lalu posting hanya
     * selisihnya. Ini konvergen dan idempoten — begitu saldo sudah sama, tidak ada
     * jurnal baru. Menghitung lewat penanda (marker) terbukti rapuh: satu jurnal
     * koreksi ter-posting berulang dan angka demo jadi salah.
     *
     * Target:
     *  - E-Wallet (1111) = total penerimaan non-tunai (QRIS/transfer/e-wallet).
     *    Sebelum PaymentRouting diperbaiki, semuanya didebitkan ke Kas Laci.
     *  - Kas Laci (1101) = uang awal shift yang sedang terbuka. Selisihnya adalah
     *    penarikan owner (Prive) atau setoran modal, bukan angka yang hilang.
     */
    private function reconcileDemoBalances(Connection $migrator, string $ownerId): void
    {
        /** @var JournalPoster $poster */
        $poster = app(JournalPoster::class);

        $businessDate = now()->format('Y-m-d');
        $balanceOf = static function (string $code) use ($migrator): string {
            return (string) $migrator->selectOne(
                <<<'SQL'
                    SELECT COALESCE(ab.balance, 0)::text AS v
                    FROM account_balances ab
                    INNER JOIN accounts a ON a.id = ab.account_id AND a.tenant_id = ab.tenant_id
                    WHERE ab.tenant_id = ? AND a.code = ?
                SQL,
                [self::TENANT_ID, $code],
            )->v;
        };

        // 1. Penerimaan non-tunai harus berada di E-Wallet, bukan di laci.
        $nonCashTarget = (string) $migrator->selectOne(
            <<<'SQL'
                SELECT COALESCE(SUM(p.amount), 0)::text AS v
                FROM payments p
                WHERE p.tenant_id = ? AND p.method <> 'cash'
            SQL,
            [self::TENANT_ID],
        )->v;

        $ewalletExcess = bcsub($balanceOf('1111'), $nonCashTarget, 2);

        if (bccomp($ewalletExcess, '0', 2) > 0) {
            $poster->post(
                tenantId: self::TENANT_ID,
                branchId: self::BRANCH_ID,
                entryDate: $businessDate,
                sourceType: 'correction',
                sourceId: null,
                description: 'Rekonsiliasi kas QRIS demo',
                postedBy: $ownerId,
                lines: [
                    ['code' => '1101', 'debit' => $ewalletExcess, 'memo' => 'kembalikan kelebihan ke kas laci'],
                    ['code' => '1111', 'credit' => $ewalletExcess, 'memo' => 'samakan e-wallet dengan penerimaan QRIS'],
                ],
            );
        }

        // 2. Kas laci harus sama dengan uang awal shift yang sedang terbuka.
        $openFloat = (string) $migrator->table('cash_shifts')
            ->where('tenant_id', self::TENANT_ID)
            ->where('status', 'open')
            ->value('opening_float');

        if ($openFloat === '') {
            return;
        }

        $tillDelta = bcsub($balanceOf('1101'), $openFloat, 2);

        if (bccomp($tillDelta, '0', 2) > 0) {
            $poster->post(
                tenantId: self::TENANT_ID,
                branchId: self::BRANCH_ID,
                entryDate: $businessDate,
                sourceType: 'correction',
                sourceId: null,
                description: 'Rekonsiliasi kas laci demo',
                postedBy: $ownerId,
                lines: [
                    ['code' => '3200', 'debit' => $tillDelta, 'memo' => 'owner menarik kelebihan kas'],
                    ['code' => '1101', 'credit' => $tillDelta, 'memo' => 'kas laci disamakan dengan uang awal shift'],
                ],
            );

            return;
        }

        if (bccomp($tillDelta, '0', 2) < 0) {
            $shortage = bcmul($tillDelta, '-1', 2);

            $poster->post(
                tenantId: self::TENANT_ID,
                branchId: self::BRANCH_ID,
                entryDate: $businessDate,
                sourceType: 'correction',
                sourceId: null,
                description: 'Rekonsiliasi kas laci demo',
                postedBy: $ownerId,
                lines: [
                    ['code' => '1101', 'debit' => $shortage, 'memo' => 'tambahan modal untuk kas laci'],
                    ['code' => '3100', 'credit' => $shortage, 'memo' => 'setoran modal owner'],
                ],
            );
        }
    }

    /**
     * Pastikan setiap cache stok demo bisa dijelaskan oleh `stock_movements`.
     *
     * @return int jumlah baris yang dikoreksi
     */
    private function repairStockExplanations(Connection $migrator, string $actorUserId): int
    {
        $rows = $migrator->select(
            <<<'SQL'
                SELECT s.product_id,
                       s.branch_id,
                       s.qty_on_hand::text AS qty_on_hand,
                       COALESCE(SUM(m.qty_change), 0)::text AS derived
                FROM product_stock s
                LEFT JOIN stock_movements m
                    ON m.tenant_id = s.tenant_id
                   AND m.branch_id = s.branch_id
                   AND m.product_id = s.product_id
                WHERE s.tenant_id = ?
                GROUP BY s.product_id, s.branch_id, s.qty_on_hand
                HAVING s.qty_on_hand <> COALESCE(SUM(m.qty_change), 0)
            SQL,
            [self::TENANT_ID],
        );

        foreach ($rows as $row) {
            $delta = bcsub((string) $row->qty_on_hand, (string) $row->derived, 3);

            $migrator->table('stock_movements')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => self::TENANT_ID,
                'branch_id' => (string) $row->branch_id,
                'product_id' => (string) $row->product_id,
                'lot_id' => null,
                'qty_change' => $delta,
                'unit_cost' => (string) $migrator->table('products')->where('id', $row->product_id)->value('cost_price'),
                'reason' => 'adjustment',
                'ref_type' => 'demo_repair',
                'ref_id' => null,
                'business_date' => now()->format('Y-m-d'),
                'occurred_at' => now(),
                'created_by' => $actorUserId,
            ]);
        }

        return count($rows);
    }

    /**
     * @return array<string, string>
     */
    private function seedCustomers(Connection $migrator): array
    {
        $people = [
            'budi' => ['name' => 'Budi Santoso', 'phone' => '081234567890', 'note' => 'Langganan pulsa bulanan'],
            'siti' => ['name' => 'Siti Aminah', 'phone' => '085712345678', 'note' => 'Servis terakhir: ganti LCD'],
            'agus' => ['name' => 'Agus Salim', 'phone' => '089912345678', 'note' => null],
        ];

        $ids = [];

        foreach ($people as $key => $person) {
            $customerId = (string) $migrator->table('customers')
                ->where('tenant_id', self::TENANT_ID)->where('name', $person['name'])->value('id');

            if ($customerId !== '') {
                $ids[$key] = $customerId;

                continue;
            }

            $customerId = (string) Str::uuid7();
            $digits = (string) preg_replace('/\D+/', '', $person['phone']);

            $migrator->table('customers')->insert([
                'id' => $customerId,
                'tenant_id' => self::TENANT_ID,
                'name' => $person['name'],
                'phone_enc' => Crypt::encryptString($person['phone']),
                'phone_hash' => hash('sha256', $digits),
                'note' => $person['note'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids[$key] = $customerId;
        }

        return $ids;
    }
}
