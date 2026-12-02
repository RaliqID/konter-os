<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Satu laci fisik hanya boleh punya SATU shift terbuka.
 *
 * Alasan: rekonsiliasi kas menghitung "uang yang seharusnya ada di laci" per
 * shift. Kalau dua shift terbuka pada laci yang sama, pengeluaran dan penjualan
 * tunai tidak bisa dibagi ke shift yang benar — selisih kas jadi tidak bisa
 * dipertanggungjawabkan ke orang tertentu. Index parsial ini menjadikan keadaan
 * ambigu itu mustahil, bukan sekadar "tidak disarankan di dokumen".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX uq_cash_shifts_one_open_per_cash_account
            ON cash_shifts (tenant_id, branch_id, cash_account_id)
            WHERE status = 'open'
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS uq_cash_shifts_one_open_per_cash_account');
    }
};
