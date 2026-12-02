<?php

namespace App\Modules\Finance\Services;

use App\Modules\Identity\Services\DocumentNumberService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Posting jurnal double-entry (D-005 · database-design.md §D.8).
 *
 * Kontrak yang dijaga:
 *  - Σ debit = Σ credit (ditegakkan constraint trigger DEFERRABLE di DB; kelas ini
 *    juga memvalidasi sebelum menulis supaya pesan error jelas).
 *  - Jurnal tidak pernah diubah/dihapus: koreksi = jurnal balik baru.
 *  - Cache `account_balances` diperbarui dalam transaksi yang sama supaya
 *    detektor drift (INV-3) tetap bisa 0 baris.
 */
final class JournalPoster
{
    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
    ) {}

    /**
     * @param  list<array{code: string, debit?: string, credit?: string, memo?: string}>  $lines
     * @return array{entry_id: string, entry_no: int, lines: list<array{account_id: string, debit: string, credit: string}>}
     */
    /**
     * Posting jurnal — SELALU satu transaksi.
     *
     * Kenapa dibungkus di sini: constraint trigger keseimbangan bersifat DEFERRED,
     * jadi ia baru dievaluasi saat COMMIT. Kalau pemanggil tidak berada dalam
     * transaksi (mis. seeder atau skrip CLI), setiap statement autocommit sendiri
     * dan trigger akan menilai header jurnal sebelum barisnya sempat masuk —
     * hasilnya error "must have at least 2 lines". Membungkus di sini membuat
     * pemanggil mana pun aman, dan tetap memakai savepoint saat sudah ada
     * transaksi luar.
     *
     * @param  list<array{code: string, debit?: string, credit?: string, memo?: string}>  $lines
     * @return array{entry_id: string, entry_no: int, lines: list<array{account_id: string, debit: string, credit: string}>}
     */
    public function post(
        string $tenantId,
        string $branchId,
        string $entryDate,
        string $sourceType,
        ?string $sourceId,
        string $description,
        string $postedBy,
        array $lines,
    ): array {
        return DB::connection(DB::getDefaultConnection())->transaction(
            fn (): array => $this->postAtomic(
                tenantId: $tenantId,
                branchId: $branchId,
                entryDate: $entryDate,
                sourceType: $sourceType,
                sourceId: $sourceId,
                description: $description,
                postedBy: $postedBy,
                lines: $lines,
            ),
        );
    }

    /**
     * @param  list<array{code: string, debit?: string, credit?: string, memo?: string}>  $lines
     * @return array{entry_id: string, entry_no: int, lines: list<array{account_id: string, debit: string, credit: string}>}
     */
    private function postAtomic(
        string $tenantId,
        string $branchId,
        string $entryDate,
        string $sourceType,
        ?string $sourceId,
        string $description,
        string $postedBy,
        array $lines,
    ): array {
        if ($lines === []) {
            throw new RuntimeException('Jurnal tanpa baris ditolak.');
        }

        $connection = DB::getDefaultConnection();
        $accounts = $this->resolveAccounts($tenantId, $lines);

        $debitTotal = '0';
        $creditTotal = '0';

        foreach ($lines as $index => $line) {
            $debit = Money::toScale($line['debit'] ?? '0', Money::SCALE_MONEY);
            $credit = Money::toScale($line['credit'] ?? '0', Money::SCALE_MONEY);

            if (! Money::isZero($debit) && ! Money::isZero($credit)) {
                throw new RuntimeException("Baris jurnal #{$index} memuat debit dan kredit sekaligus.");
            }

            if (Money::isNegative($debit) || Money::isNegative($credit)) {
                throw new RuntimeException("Baris jurnal #{$index} bernilai negatif.");
            }

            $debitTotal = Money::add($debitTotal, $debit);
            $creditTotal = Money::add($creditTotal, $credit);
        }

        if (Money::compare($debitTotal, $creditTotal) !== 0) {
            throw new RuntimeException("Jurnal tidak balance: debit={$debitTotal} credit={$creditTotal}.");
        }

        $entryId = (string) Str::uuid7();
        $entryNo = $this->documentNumbers->nextSequence($tenantId, $branchId, 'JE');

        DB::connection($connection)->table('journal_entries')->insert([
            'id' => $entryId,
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'entry_no' => $entryNo,
            'entry_date' => $entryDate,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'description' => $description,
            'reverses_entry_id' => null,
            'posted_at' => now(),
            'posted_by' => $postedBy,
        ]);

        $resolved = [];

        foreach ($lines as $index => $line) {
            $accountId = $accounts[$line['code']];
            $debit = Money::toScale($line['debit'] ?? '0', Money::SCALE_MONEY);
            $credit = Money::toScale($line['credit'] ?? '0', Money::SCALE_MONEY);

            DB::connection($connection)->table('journal_lines')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'entry_id' => $entryId,
                'line_no' => $index + 1,
                'account_id' => $accountId,
                'debit' => $debit,
                'credit' => $credit,
                'memo' => $line['memo'] ?? null,
            ]);

            $this->bumpBalance($tenantId, $accountId, $debit, $credit);

            $resolved[] = ['account_id' => $accountId, 'debit' => $debit, 'credit' => $credit];
        }

        return ['entry_id' => $entryId, 'entry_no' => $entryNo, 'lines' => $resolved];
    }

    /**
     * @param  list<array{code: string}>  $lines
     * @return array<string, string> kode akun => id akun
     */
    private function resolveAccounts(string $tenantId, array $lines): array
    {
        $codes = array_values(array_unique(array_map(
            static fn (array $line): string => $line['code'],
            $lines,
        )));

        $rows = DB::connection(DB::getDefaultConnection())->table('accounts')
            ->where('tenant_id', $tenantId)
            ->whereIn('code', $codes)
            ->pluck('id', 'code');

        $resolved = [];

        foreach ($codes as $code) {
            $id = $rows[$code] ?? null;

            if (! is_string($id) || $id === '') {
                throw new RuntimeException("Akun COA dengan kode {$code} tidak ditemukan untuk tenant ini.");
            }

            $resolved[$code] = $id;
        }

        return $resolved;
    }

    private function bumpBalance(string $tenantId, string $accountId, string $debit, string $credit): void
    {
        $delta = Money::sub($debit, $credit, Money::SCALE_MONEY);
        $connection = DB::getDefaultConnection();

        DB::connection($connection)->statement(
            <<<'SQL'
                INSERT INTO account_balances (tenant_id, account_id, balance, updated_at)
                VALUES (?, ?, ?, now())
                ON CONFLICT (tenant_id, account_id)
                DO UPDATE SET balance = account_balances.balance + EXCLUDED.balance, updated_at = now()
            SQL,
            [$tenantId, $accountId, $delta],
        );
    }
}
