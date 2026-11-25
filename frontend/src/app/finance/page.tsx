import type { Metadata } from "next";

import { ModuleScaffold } from "@/components/modules/module-scaffold";

export const metadata: Metadata = {
  title: "Keuangan",
};

export default function FinancePage() {
  return (
    <ModuleScaffold
      title="Keuangan"
      description="Register kas dan bank, pembelian stok ke pemasok, biaya operasional, jurnal double-entry, dan tutup buku."
      endpoint="/api/finance/accounts"
      blockedAction="Pencatatan transaksi keuangan"
      capabilities={[
        "Register kas fisik, rekening bank, dan saldo deposit pulsa berbasis COA",
        "Pembelian barang ke pemasok, utang dagang, dan pencatatan biaya operasional",
        "Jurnal double-entry seimbang otomatis dengan koreksi berbasis baris reversal",
        "Penutupan shift harian, tutup buku EOD, dan penguncian periode akuntansi",
      ]}
      emptyTitle="Belum ada akun keuangan dimuat"
      emptyDescription="Daftar akun kas, bank, dan buku besar akan tampil setelah akun awal tenant selesai disiapkan."
    />
  );
}
