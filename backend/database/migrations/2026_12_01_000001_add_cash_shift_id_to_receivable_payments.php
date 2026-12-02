<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hubungkan pelunasan piutang ke shift kasir.
 *
 * Alasan: uang yang diterima dari pelanggan saat melunasi piutang secara tunai
 * MASUK ke laci. Sebelum kolom ini ada, `ShiftService::expectedCash()` tidak
 * menghitungnya sehingga tutup shift melaporkan kelebihan kas palsu — dan
 * "rekonsiliasi kas Rp0" (kriteria sukses pilot) jadi mustahil dicapai saat ada
 * cicilan piutang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receivable_payments', function (Blueprint $table): void {
            $table->uuid('cash_shift_id')->nullable()->after('cash_account_id');
            $table->index(['tenant_id', 'cash_shift_id'], 'idx_receivable_payments_tenant_shift');
            $table->foreign('cash_shift_id')
                ->references('id')
                ->on('cash_shifts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('receivable_payments', function (Blueprint $table): void {
            $table->dropForeign(['cash_shift_id']);
            $table->dropIndex('idx_receivable_payments_tenant_shift');
            $table->dropColumn('cash_shift_id');
        });
    }
};
