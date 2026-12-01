<?php

namespace Tests\Feature;

use App\Modules\Finance\Services\JournalPoster;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi multi-branch journal sequence (entry_no unik per tenant, bukan per cabang).
 *
 * Membuktikan dua cabang berbeda dalam satu tenant yang sama dapat memposting
 * jurnal melalui JournalPoster tanpa tabrakan `journal_entries_tenant_id_entry_no_key`
 * dan menghasilkan `entry_no` berurutan.
 */
final class MultiBranchJournalSequenceTest extends TestCase
{
    private string $tenantId;

    private string $mainBranchId;

    private string $secondBranchId;

    private string $userId;

    private string $runTag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runTag = Str::lower(Str::random(10));
        $this->tenantId = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $migrator = DB::connection('pgsql_migrator');

        $this->mainBranchId = (string) $migrator->table('branches')
            ->where('tenant_id', $this->tenantId)
            ->where('code', 'MAIN')
            ->value('id');

        if ($this->mainBranchId === '') {
            $this->mainBranchId = (string) Str::uuid7();
            $migrator->table('branches')->insert([
                'id' => $this->mainBranchId,
                'tenant_id' => $this->tenantId,
                'code' => 'MAIN',
                'name' => 'Toko Utama',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
            ]);
        }

        $this->secondBranchId = (string) Str::uuid7();
        $migrator->table('branches')->insert([
            'id' => $this->secondBranchId,
            'tenant_id' => $this->tenantId,
            'code' => 'CAB-'.strtoupper($this->runTag),
            'name' => 'Cabang Kedua '.$this->runTag,
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $this->userId = (string) Str::uuid7();
        $migrator->table('users')->insert([
            'id' => $this->userId,
            'tenant_id' => $this->tenantId,
            'name' => 'Kasir Multi Cabang',
            'email' => "multibranch-{$this->runTag}@konter.local",
            'password_hash' => Hash::make('Rahasia123!'),
            'status' => 'active',
            'default_branch_id' => $this->mainBranchId,
        ]);
    }

    public function test_two_branches_in_same_tenant_post_journals_with_sequential_entry_no(): void
    {
        $poster = app(JournalPoster::class);
        $entryDate = now()->format('Y-m-d');
        $lines = [
            ['code' => '1101', 'debit' => '10000.00', 'memo' => 'Kas masuk cabang'],
            ['code' => '4100', 'credit' => '10000.00', 'memo' => 'Pendapatan uji multi-branch'],
        ];

        $connection = DB::connection();

        /** @var array{first: array{entry_id: string, entry_no: int}, second: array{entry_id: string, entry_no: int}, third: array{entry_id: string, entry_no: int}} $posted */
        $posted = $connection->transaction(function () use ($connection, $poster, $entryDate, $lines): array {
            $connection->statement("SELECT set_config('app.tenant_id', ?, true)", [$this->tenantId]);

            $first = $poster->post(
                tenantId: $this->tenantId,
                branchId: $this->mainBranchId,
                entryDate: $entryDate,
                sourceType: 'manual_test',
                sourceId: (string) Str::uuid7(),
                description: 'Jurnal cabang MAIN #1 '.$this->runTag,
                postedBy: $this->userId,
                lines: $lines,
            );

            $second = $poster->post(
                tenantId: $this->tenantId,
                branchId: $this->secondBranchId,
                entryDate: $entryDate,
                sourceType: 'manual_test',
                sourceId: (string) Str::uuid7(),
                description: 'Jurnal cabang kedua #2 '.$this->runTag,
                postedBy: $this->userId,
                lines: $lines,
            );

            $third = $poster->post(
                tenantId: $this->tenantId,
                branchId: $this->mainBranchId,
                entryDate: $entryDate,
                sourceType: 'manual_test',
                sourceId: (string) Str::uuid7(),
                description: 'Jurnal cabang MAIN #3 '.$this->runTag,
                postedBy: $this->userId,
                lines: $lines,
            );

            return [
                'first' => $first,
                'second' => $second,
                'third' => $third,
            ];
        });

        $this->assertSame($posted['first']['entry_no'] + 1, $posted['second']['entry_no']);
        $this->assertSame($posted['second']['entry_no'] + 1, $posted['third']['entry_no']);

        $migrator = DB::connection('pgsql_migrator');
        $rows = $migrator->table('journal_entries')
            ->whereIn('id', [
                $posted['first']['entry_id'],
                $posted['second']['entry_id'],
                $posted['third']['entry_id'],
            ])
            ->get()
            ->keyBy('id');

        $this->assertCount(3, $rows);
        $this->assertSame($this->mainBranchId, (string) $rows[$posted['first']['entry_id']]->branch_id);
        $this->assertSame($this->secondBranchId, (string) $rows[$posted['second']['entry_id']]->branch_id);
        $this->assertSame($this->mainBranchId, (string) $rows[$posted['third']['entry_id']]->branch_id);
    }
}
