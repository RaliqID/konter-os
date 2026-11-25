<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    /**
     * Authoritative 43 permissions from docs/02_SYSTEM_DESIGN/permissions.md §B.
     *
     * @var list<array{code: string, category: string, description: string}>
     */
    public const PERMISSIONS = [
        ['code' => 'sale.create', 'category' => 'sale', 'description' => 'Buat transaksi penjualan (barang/jasa/digital)'],
        ['code' => 'sale.view', 'category' => 'sale', 'description' => 'Lihat daftar/detail transaksi'],
        ['code' => 'sale.void', 'category' => 'sale', 'description' => 'Batalkan transaksi draft (setelah confirmed hanya reversal)'],
        ['code' => 'sale.refund', 'category' => 'sale', 'description' => 'Refund / reversal transaksi terkonfirmasi'],
        ['code' => 'sale.discount.apply', 'category' => 'sale', 'description' => 'Terapkan diskon dalam batas role'],
        ['code' => 'sale.discount.override', 'category' => 'sale', 'description' => 'Diskon melebihi batas role (butuh approval)'],
        ['code' => 'sale.price_override', 'category' => 'sale', 'description' => 'Ubah harga jual per baris di bawah master'],
        ['code' => 'transaction.receipt.reprint', 'category' => 'sale', 'description' => 'Cetak ulang struk berjejak audit'],
        ['code' => 'product.view', 'category' => 'product', 'description' => 'Lihat katalog & detail produk'],
        ['code' => 'product.create', 'category' => 'product', 'description' => 'Buat produk baru'],
        ['code' => 'product.update.sell_price', 'category' => 'product', 'description' => 'Ubah harga jual master'],
        ['code' => 'product.update.cost_price', 'category' => 'product', 'description' => 'Ubah harga modal (MAC / specific-id)'],
        ['code' => 'product.cost_price.view', 'category' => 'product', 'description' => 'Lihat harga modal & margin'],
        ['code' => 'product.delete', 'category' => 'product', 'description' => 'Soft-delete / arsip produk'],
        ['code' => 'stock.adjust', 'category' => 'stock', 'description' => 'Koreksi stok (rusak/hilang/salah input)'],
        ['code' => 'stock.opname', 'category' => 'stock', 'description' => 'Sesi opname fisik & reconciliation'],
        ['code' => 'purchase.create', 'category' => 'stock', 'description' => 'Buat PO & terima barang'],
        ['code' => 'purchase.update.cost', 'category' => 'stock', 'description' => 'Ubah harga beli di PO'],
        ['code' => 'customer.view', 'category' => 'customer', 'description' => 'Lihat data pelanggan (non-PII sensitif)'],
        ['code' => 'customer.pii.view', 'category' => 'customer', 'description' => 'Lihat nomor HP/NIK/alamat pelanggan'],
        ['code' => 'customer.receivable.writeoff', 'category' => 'finance', 'description' => 'Hapus piutang via reversal (write-off)'],
        ['code' => 'cash.shift.open', 'category' => 'finance', 'description' => 'Buka shift kasir (opening float)'],
        ['code' => 'cash.shift.close', 'category' => 'finance', 'description' => 'Tutup shift (rekonsiliasi wajib)'],
        ['code' => 'cash.shift.close.variance', 'category' => 'finance', 'description' => 'Setujui tutup shift dengan selisih != 0'],
        ['code' => 'cash.reconcile', 'category' => 'finance', 'description' => 'Lihat/lakukan rekonsiliasi kas'],
        ['code' => 'cash.view', 'category' => 'finance', 'description' => 'Lihat saldo kas (scope shift/cabang)'],
        ['code' => 'finance.expense.create', 'category' => 'finance', 'description' => 'Catat pengeluaran'],
        ['code' => 'report.view', 'category' => 'finance', 'description' => 'Lihat laporan non-profit'],
        ['code' => 'report.profit.view', 'category' => 'finance', 'description' => 'Lihat profit & COGS'],
        ['code' => 'report.cost.view', 'category' => 'finance', 'description' => 'Lihat nilai modal per gerakan stok'],
        ['code' => 'data.export', 'category' => 'settings', 'description' => 'Ekspor data (diwatermark + audit)'],
        ['code' => 'user.manage', 'category' => 'user', 'description' => 'Buat/ubah user & assign role'],
        ['code' => 'user.reset_password', 'category' => 'user', 'description' => 'Reset password bawahan'],
        ['code' => 'device.enroll', 'category' => 'user', 'description' => 'Enroll PC kasir baru'],
        ['code' => 'settings.tax.update', 'category' => 'settings', 'description' => 'Ubah pengaturan pajak (step-up 2FA)'],
        ['code' => 'settings.discount_policy.update', 'category' => 'settings', 'description' => 'Ubah kebijakan batas diskon'],
        ['code' => 'settings.business.update', 'category' => 'settings', 'description' => 'Ubah profil toko/cabang/business_date cut-off'],
        ['code' => 'digital.provider.manage', 'category' => 'settings', 'description' => 'Kelola kredensial provider pulsa (step-up 2FA)'],
        ['code' => 'digital.markup.update', 'category' => 'product', 'description' => 'Ubah markup/harga jual produk digital'],
        ['code' => 'audit.view', 'category' => 'audit', 'description' => 'Lihat audit trail'],
        ['code' => 'audit.export', 'category' => 'audit', 'description' => 'Ekspor audit trail'],
        ['code' => 'backup.trigger', 'category' => 'settings', 'description' => 'Trigger backup (realm platform, 2 orang)'],
        ['code' => 'backup.restore', 'category' => 'settings', 'description' => 'Restore DB (realm platform, 2 orang + audit)'],
    ];

    public function run(): void
    {
        $now = now();

        $rows = array_map(
            static fn (array $permission): array => [
                'code' => $permission['code'],
                'category' => $permission['category'],
                'description' => $permission['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            self::PERMISSIONS,
        );

        DB::table('permissions')->upsert(
            $rows,
            ['code'],
            ['category', 'description', 'updated_at'],
        );
    }
}
