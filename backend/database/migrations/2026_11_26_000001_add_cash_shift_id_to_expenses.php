<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * G3-11 · Hubungkan pengeluaran kas ke shift kasir.
 *
 * Alasan: `ShiftService::expectedCash()` menghitung uang yang seharusnya ada di
 * laci. Sebelum kolom ini ada, pengeluaran dari laci tidak terlihat oleh
 * rekonsiliasi, sehingga tutup shift akan melaporkan selisih (kekurangan) palsu
 * sebesar total pengeluaran.
 *
 * Kolom nullable: pengeluaran dari bank/transfer tidak menyentuh laci dan sah
 * tidak terikat shift.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->uuid('cash_shift_id')->nullable()->after('cash_account_id');
            $table->index(['tenant_id', 'cash_shift_id'], 'idx_expenses_tenant_shift');
            $table->foreign('cash_shift_id')
                ->references('id')
                ->on('cash_shifts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropForeign(['cash_shift_id']);
            $table->dropIndex('idx_expenses_tenant_shift');
            $table->dropColumn('cash_shift_id');
        });
    }
};
