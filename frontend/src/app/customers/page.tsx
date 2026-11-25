import type { Metadata } from "next";

import { ModuleScaffold } from "@/components/modules/module-scaffold";

export const metadata: Metadata = {
  title: "Pelanggan",
};

export default function CustomersPage() {
  return (
    <ModuleScaffold
      title="Pelanggan"
      description="Daftar pelanggan, catatan piutang jatuh tempo, riwayat servis, dan pengelolaan persetujuan data."
      endpoint="/api/customers"
      blockedAction="Penyimpanan data pelanggan"
      capabilities={[
        "Profil pelanggan terhubung ke riwayat transaksi dan tiket servis ringan",
        "Pemantauan piutang aktif dan pembayaran cicilan dengan jurnal otomatis",
        "Pencatatan persetujuan subjek data dan permintaan pseudonimisasi",
        "Pencarian cepat berdasarkan nama atau nomor telepon pelanggan",
      ]}
      emptyTitle="Belum ada data pelanggan"
      emptyDescription="Pelanggan yang dicatat saat transaksi kredit atau servis akan tampil di daftar ini."
    />
  );
}
