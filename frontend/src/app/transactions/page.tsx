import type { Metadata } from "next";

import { ModuleScaffold } from "@/components/modules/module-scaffold";

export const metadata: Metadata = {
  title: "Transaksi",
};

export default function TransactionsPage() {
  return (
    <ModuleScaffold
      title="Transaksi"
      description="Riwayat penjualan fisik, transaksi digital (pending/sukses/gagal), servis ringan, dan permintaan reversal."
      endpoint="/api/transactions"
      blockedAction="Perubahan status atau reversal"
      capabilities={[
        "Filter berdasarkan tanggal bisnis, kasir, metode bayar, dan status pembayaran",
        "Status terpisah untuk lifecycle, pembayaran, fulfillment, dan reversal",
        "Cetak ulang struk berjejak audit tanpa mengubah histori transaksi",
        "Alur reversal berjenjang sesuai batas nominal dan waktu persetujuan",
      ]}
      emptyTitle="Belum ada transaksi tercatat"
      emptyDescription="Transaksi yang dibuat dari layar Kasir akan muncul di sini beserta status pembayaran dan nomor struknya."
    />
  );
}
