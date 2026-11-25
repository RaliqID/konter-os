import type { Metadata } from "next";

import { ModuleScaffold } from "@/components/modules/module-scaffold";

export const metadata: Metadata = {
  title: "Laporan",
};

export default function ReportsPage() {
  return (
    <ModuleScaffold
      title="Laporan"
      description="Laporan penjualan harian berdasarkan tanggal bisnis, laba rugi berbasis HPP aktual, neraca saldo, dan arus kas."
      endpoint="/api/reports/daily"
      blockedAction="Ekspor atau tutup periode laporan"
      capabilities={[
        "Rekap penjualan dan laba kotor berdasarkan tanggal bisnis (bukan tanggal kalender)",
        "Neraca saldo dan verifikasi keseimbangan debit terhadap kredit per periode",
        "Laporan rekonsiliasi shift kasir termasuk selisih pembulatan tunai",
        "Riwayat jejak audit dan ringkasan persetujuan berjenjang",
      ]}
      emptyTitle="Belum ada laporan untuk periode ini"
      emptyDescription="Laporan harian akan terbentuk otomatis dari transaksi dan jurnal yang sudah terkonfirmasi."
    />
  );
}
