<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Money;
use Database\Seeders\AccountSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * G3-8 · Modul Katalog Import CSV/XLSX & Saldo Awal.
 */
final class CatalogImportAndOpeningBalanceTest extends TestCase
{
    private string $tenantId;

    private string $branchId;

    private string $cashierId;

    private string $ownerId;

    private string $runTag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runTag = Str::lower(Str::random(10));
        $this->tenantId = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $migrator = DB::connection('pgsql_migrator');

        $this->branchId = (string) $migrator->table('branches')
            ->where('tenant_id', $this->tenantId)
            ->where('code', 'MAIN')
            ->value('id');

        if ($this->branchId === '') {
            $this->branchId = (string) Str::uuid7();
            $migrator->table('branches')->insert([
                'id' => $this->branchId,
                'tenant_id' => $this->tenantId,
                'code' => 'MAIN',
                'name' => 'Toko Utama',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
            ]);
        }

        (new AccountSeeder)->seedForTenant($this->tenantId);

        $this->cashierId = $this->makeUser('Kasir Uji Katalog', 'kasir-cat-'.$this->runTag.'@konter.local', ['kasir']);
        $this->ownerId = $this->makeUser('Owner Uji Katalog', 'owner-cat-'.$this->runTag.'@konter.local', ['owner']);
    }

    public function test_list_products_hides_cost_for_cashier_and_exposes_for_owner(): void
    {
        $sku = 'MASK-'.$this->runTag;
        $migrator = DB::connection('pgsql_migrator');
        $productId = (string) Str::uuid7();

        $migrator->table('products')->insert([
            'id' => $productId,
            'tenant_id' => $this->tenantId,
            'sku' => $sku,
            'barcode' => '899000'.$this->runTag,
            'name' => 'Produk Masking '.$this->runTag,
            'kind' => 'goods',
            'track_serial' => false,
            'sell_price' => '50000.00',
            'cost_price' => '32500.0000',
            'is_active' => true,
        ]);

        $migrator->table('product_stock')->insert([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'product_id' => $productId,
            'qty_on_hand' => '5.000',
            'avg_cost' => '32500.0000',
        ]);

        $migrator->table('stock_movements')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'product_id' => $productId,
            'lot_id' => null,
            'qty_change' => '5.000',
            'unit_cost' => '32500.0000',
            'reason' => 'adjustment',
            'ref_type' => 'opening_balance',
            'ref_id' => null,
            'business_date' => now()->format('Y-m-d'),
            'occurred_at' => now(),
            'created_by' => $this->ownerId,
        ]);

        $cashierRes = $this->actingAs($this->cashier(), 'sanctum')
            ->getJson('/api/v1/products?search='.$sku);

        $cashierRes->assertStatus(200);
        /** @var list<array<string, mixed>> $cashierRows */
        $cashierRows = $cashierRes->json('data') ?? [];
        $this->assertCount(1, $cashierRows);
        $this->assertSame($sku, $cashierRows[0]['sku']);
        $this->assertSame('50000.00', $cashierRows[0]['sell_price']);
        $this->assertSame('5.000', $cashierRows[0]['qty_on_hand']);
        $this->assertArrayNotHasKey('cost_price', $cashierRows[0]);
        $this->assertArrayNotHasKey('avg_cost', $cashierRows[0]);

        $ownerRes = $this->actingAs($this->owner(), 'sanctum')
            ->getJson('/api/v1/products?search='.$sku);

        $ownerRes->assertStatus(200);
        /** @var list<array<string, mixed>> $ownerRows */
        $ownerRows = $ownerRes->json('data') ?? [];
        $this->assertCount(1, $ownerRows);
        $this->assertSame('32500.0000', $ownerRows[0]['cost_price']);
        $this->assertSame('32500.0000', $ownerRows[0]['avg_cost']);
    }

    public function test_download_import_template_csv_and_json_schema(): void
    {
        $jsonRes = $this->actingAs($this->owner(), 'sanctum')
            ->getJson('/api/v1/products/import/template');

        $jsonRes->assertStatus(200);
        $this->assertContains('sku', $jsonRes->json('data.columns') ?? []);

        $csvRes = $this->actingAs($this->owner(), 'sanctum')
            ->get('/api/v1/products/import/template?format=csv');

        $csvRes->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $this->assertStringContainsString('sku,barcode,name,category,kind,track_serial,sell_price,cost_price,opening_qty', (string) $csvRes->getContent());
    }

    public function test_import_150_valid_products_succeeds_fast(): void
    {
        $rows = [];
        for ($i = 1; $i <= 150; $i++) {
            $rows[] = [
                'sku' => sprintf('BULK-%s-%03d', $this->runTag, $i),
                'name' => sprintf('Produk Massal %s %03d', $this->runTag, $i),
                'category' => 'Aksesoris '.$this->runTag,
                'kind' => 'goods',
                'sell_price' => '25000',
                'cost_price' => '15000',
            ];
        }

        $res = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/products/import', [
                'mode' => 'upsert',
                'rows' => $rows,
            ]);

        $res->assertStatus(200);
        $this->assertSame(150, $res->json('data.summary.total'));
        $this->assertSame(150, $res->json('data.summary.inserted'));
        $this->assertSame(0, $res->json('data.summary.failed'));
        $this->assertSame([], $res->json('data.errors'));
        $this->assertLessThan(10000, (int) $res->json('data.summary.duration_ms'));
    }

    public function test_import_145_valid_and_5_invalid_returns_row_errors_without_aborting(): void
    {
        $rows = [];
        for ($i = 1; $i <= 145; $i++) {
            $rows[] = [
                'sku' => sprintf('MIX-%s-%03d', $this->runTag, $i),
                'name' => sprintf('Produk Campuran %03d', $i),
                'sell_price' => '15000',
                'cost_price' => '10000',
            ];
        }

        // 5 baris tidak valid.
        $rows[] = ['sku' => '', 'name' => 'Tanpa SKU', 'sell_price' => '10000'];
        $rows[] = ['sku' => 'BAD-NAME-'.$this->runTag, 'name' => '', 'sell_price' => '10000'];
        $rows[] = ['sku' => 'BAD-PRICE-'.$this->runTag, 'name' => 'Harga Negatif', 'sell_price' => '-500'];
        $rows[] = ['sku' => 'BAD-KIND-'.$this->runTag, 'name' => 'Kind Salah', 'sell_price' => '10000', 'kind' => 'invalid_kind'];
        $rows[] = ['sku' => 'BAD-QTY-'.$this->runTag, 'name' => 'Qty Salah', 'sell_price' => '10000', 'opening_qty' => 'abc'];

        $res = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/products/import', [
                'mode' => 'upsert',
                'rows' => $rows,
            ]);

        $res->assertStatus(200);
        $this->assertSame(150, $res->json('data.summary.total'));
        $this->assertSame(145, $res->json('data.summary.inserted'));
        $this->assertSame(5, $res->json('data.summary.failed'));

        /** @var list<array{row: int, sku: string, reason: string}> $errors */
        $errors = $res->json('data.errors') ?? [];
        $this->assertCount(5, $errors);
        $this->assertSame(146, $errors[0]['row']);
        $this->assertNotEmpty($errors[0]['reason']);
        $this->assertSame(150, $errors[4]['row']);
    }

    public function test_reimport_is_idempotent_cost_only_preserves_sell_price_and_cashier_is_forbidden(): void
    {
        $sku = 'IDEM-'.$this->runTag;

        // Kasir ditolak 403.
        $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/products/import', [
                'mode' => 'upsert',
                'rows' => [['sku' => $sku, 'name' => 'Produk', 'sell_price' => '10000']],
            ])
            ->assertStatus(403);

        // Import pertama: insert.
        $first = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/products/import', [
                'mode' => 'upsert',
                'rows' => [[
                    'sku' => $sku,
                    'name' => 'Case Awal',
                    'sell_price' => '45000',
                    'cost_price' => '20000',
                ]],
            ]);
        $first->assertStatus(200);
        $this->assertSame(1, $first->json('data.summary.inserted'));

        // Re-import SKU sama: update tanpa duplikat.
        $second = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/products/import', [
                'mode' => 'upsert',
                'rows' => [[
                    'sku' => $sku,
                    'name' => 'Case Diperbarui',
                    'sell_price' => '48000',
                    'cost_price' => '21000',
                ]],
            ]);
        $second->assertStatus(200);
        $this->assertSame(0, $second->json('data.summary.inserted'));
        $this->assertSame(1, $second->json('data.summary.updated'));

        $count = DB::connection('pgsql_migrator')->table('products')
            ->where('tenant_id', $this->tenantId)
            ->where('sku', $sku)
            ->count();
        $this->assertSame(1, $count);

        // Mode cost_only: ubah cost_price tanpa mengubah sell_price.
        $costOnly = $this->actingAs($this->owner(), 'sanctum')
            ->postJson('/api/v1/products/import', [
                'mode' => 'cost_only',
                'rows' => [[
                    'sku' => $sku,
                    'sell_price' => '99999',
                    'cost_price' => '23500',
                ]],
            ]);
        $costOnly->assertStatus(200);
        $this->assertSame(1, $costOnly->json('data.summary.updated'));

        $product = DB::connection('pgsql_migrator')->table('products')
            ->where('tenant_id', $this->tenantId)
            ->where('sku', $sku)
            ->first();
        $this->assertNotNull($product);
        $this->assertSame('48000.00', Money::toScale((string) $product->sell_price, 2));
        $this->assertSame('23500.0000', Money::toScale((string) $product->cost_price, 4));
    }

    public function test_upload_real_xlsx_file_parses_and_imports_with_opening_stock(): void
    {
        $sku = 'XLSX-'.$this->runTag;
        $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'catalog-'.$this->runTag.'.xlsx';

        $this->createSampleXlsx($tmpPath, [
            ['sku', 'name', 'category', 'kind', 'sell_price', 'cost_price', 'opening_qty'],
            [$sku, 'Kabel Data XLSX '.$this->runTag, 'Kabel', 'goods', '30000', '12500', '4'],
        ]);

        try {
            $upload = new UploadedFile(
                $tmpPath,
                'katalog.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $res = $this->actingAs($this->owner(), 'sanctum')
                ->post('/api/v1/products/import', [
                    'mode' => 'upsert',
                    'file' => $upload,
                ]);

            $res->assertStatus(200);
            $this->assertSame(1, $res->json('data.summary.inserted'));
            $this->assertSame(0, $res->json('data.summary.failed'));

            $migrator = DB::connection('pgsql_migrator');
            $product = $migrator->table('products')
                ->where('tenant_id', $this->tenantId)
                ->where('sku', $sku)
                ->first();
            $this->assertNotNull($product);

            $stock = $migrator->table('product_stock')
                ->where('tenant_id', $this->tenantId)
                ->where('branch_id', $this->branchId)
                ->where('product_id', (string) $product->id)
                ->first();
            $this->assertNotNull($stock);
            $this->assertSame('4.000', Money::toScale((string) $stock->qty_on_hand, 3));
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    public function test_opening_balance_posts_balanced_journal_with_3900_variance_and_forbids_cashier(): void
    {
        $migrator = DB::connection('pgsql_migrator');
        $productId = (string) Str::uuid7();
        $migrator->table('products')->insert([
            'id' => $productId,
            'tenant_id' => $this->tenantId,
            'sku' => 'OB-'.$this->runTag,
            'name' => 'Produk Saldo Awal '.$this->runTag,
            'kind' => 'goods',
            'track_serial' => false,
            'sell_price' => '50000.00',
            'cost_price' => '25000.0000',
            'is_active' => true,
        ]);

        $payload = [
            'business_date' => now()->toDateString(),
            'cash_amount' => '1000000.00',
            'receivables_amount' => '250000.00',
            'owner_equity_amount' => '1000000.00',
            'items' => [
                [
                    'product_id' => $productId,
                    'qty' => '3.000',
                    'unit_cost' => '25000.0000',
                ],
            ],
            'note' => 'Saldo awal uji '.$this->runTag,
        ];

        // Kasir ditolak 403.
        $this->actingAs($this->cashier(), 'sanctum')
            ->postJson('/api/v1/products/opening-balance', $payload)
            ->assertStatus(403);

        $idempotencyKey = 'ob-key-'.$this->runTag.'-0001';

        $res = $this->actingAs($this->owner(), 'sanctum')
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->postJson('/api/v1/products/opening-balance', $payload);

        $res->assertStatus(201);
        $this->assertSame('75000.00', $res->json('data.stock_total_value'));
        // Total aset = 1.000.000 + 250.000 + 75.000 = 1.325.000; modal = 1.000.000; selisih = 325.000.
        $this->assertSame('325000.00', $res->json('data.variance_amount'));

        $entryId = (string) $res->json('data.journal_entry_id');
        $lines = $migrator->table('journal_lines as jl')
            ->join('accounts as a', 'a.id', '=', 'jl.account_id')
            ->where('jl.tenant_id', $this->tenantId)
            ->where('jl.entry_id', $entryId)
            ->get(['a.code', 'jl.debit', 'jl.credit']);

        $totalDebit = '0.00';
        $totalCredit = '0.00';
        $varianceCredit = '0.00';

        foreach ($lines as $line) {
            $totalDebit = Money::add($totalDebit, (string) $line->debit, 2);
            $totalCredit = Money::add($totalCredit, (string) $line->credit, 2);
            if ($line->code === '3900') {
                $varianceCredit = Money::toScale((string) $line->credit, 2);
            }
        }

        $this->assertSame('1325000.00', $totalDebit);
        $this->assertSame($totalDebit, $totalCredit);
        $this->assertSame('325000.00', $varianceCredit);

        $movement = $migrator->table('stock_movements')
            ->where('tenant_id', $this->tenantId)
            ->where('ref_type', 'opening_balance')
            ->where('ref_id', (string) $res->json('data.opening_balance_id'))
            ->first();
        $this->assertNotNull($movement);
        $this->assertSame('adjustment', $movement->reason);
        $this->assertSame('3.000', Money::toScale((string) $movement->qty_change, 3));

        // Replay dengan Idempotency-Key yang sama tidak memposting jurnal ulang.
        $replay = $this->actingAs($this->owner(), 'sanctum')
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->postJson('/api/v1/products/opening-balance', $payload);
        $replay->assertStatus(201);
        $this->assertTrue((bool) $replay->json('data.idempotent_replay'));
        $this->assertSame($entryId, $replay->json('data.journal_entry_id'));
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function createSampleXlsx(string $path, array $rows): void
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        $sharedStrings = [];
        $stringIndex = [];

        $rowsXml = '';
        foreach ($rows as $rowIdx => $cols) {
            $rNum = $rowIdx + 1;
            $cellsXml = '';
            foreach ($cols as $colIdx => $val) {
                $colLetter = chr(ord('A') + $colIdx);
                $ref = $colLetter.$rNum;

                if (! array_key_exists($val, $stringIndex)) {
                    $stringIndex[$val] = count($sharedStrings);
                    $sharedStrings[] = $val;
                }

                $sIdx = $stringIndex[$val];
                $cellsXml .= "<c r=\"{$ref}\" t=\"s\"><v>{$sIdx}</v></c>";
            }
            $rowsXml .= "<row r=\"{$rNum}\">{$cellsXml}</row>";
        }

        $siXml = '';
        foreach ($sharedStrings as $str) {
            $escaped = htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $siXml .= "<si><t>{$escaped}</t></si>";
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($sharedStrings).'" uniqueCount="'.count($sharedStrings).'">'.$siXml.'</sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rowsXml.'</sheetData></worksheet>');

        $zip->close();
    }

    private function cashier(): User
    {
        return $this->userModel($this->cashierId, 'Kasir Uji Katalog', 'kasir-cat-'.$this->runTag.'@konter.local');
    }

    private function owner(): User
    {
        return $this->userModel($this->ownerId, 'Owner Uji Katalog', 'owner-cat-'.$this->runTag.'@konter.local');
    }

    private function userModel(string $userId, string $name, string $email): User
    {
        $user = new User;
        $user->forceFill([
            'id' => $userId,
            'tenant_id' => $this->tenantId,
            'name' => $name,
            'email' => $email,
            'status' => 'active',
        ]);

        return $user;
    }

    /**
     * @param  list<string>  $roleCodes
     */
    private function makeUser(string $name, string $email, array $roleCodes): string
    {
        $migrator = DB::connection('pgsql_migrator');
        $userId = (string) Str::uuid7();

        $migrator->table('users')->insert([
            'id' => $userId,
            'tenant_id' => $this->tenantId,
            'name' => $name,
            'email' => $email,
            'password_hash' => Hash::make('tidak-dipakai'),
            'status' => 'active',
            'default_branch_id' => $this->branchId,
        ]);

        foreach ($roleCodes as $roleCode) {
            $roleId = (string) $migrator->table('roles')
                ->where('tenant_id', $this->tenantId)
                ->where('code', $roleCode)
                ->value('id');

            if ($roleId === '') {
                $roleId = (string) Str::uuid7();
                $migrator->table('roles')->insert([
                    'id' => $roleId,
                    'tenant_id' => $this->tenantId,
                    'code' => $roleCode,
                    'name' => ucfirst($roleCode),
                ]);
            }

            $migrator->table('user_role_assignments')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantId,
                'user_id' => $userId,
                'role_id' => $roleId,
                'branch_id' => null,
            ]);
        }

        return $userId;
    }
}
