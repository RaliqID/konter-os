import type { Metadata } from "next";

import { ModuleScaffold } from "@/components/modules/module-scaffold";

export const metadata: Metadata = {
  title: "Kasir",
};

export default function PosPage() {
  return (
    <ModuleScaffold
      title="Kasir"
      description="Transaksi penjualan aksesoris, pulsa/paket data, dan pembayaran tunai maupun nontunai dalam satu shift."
      endpoint="/api/pos/catalog"
      loadingVariant="pos"
      blockedAction="Transaksi penjualan"
      capabilities={[
        "Pencarian produk berdasarkan SKU, barcode, atau nama barang",
        "Keranjang dengan perhitungan nominal string desimal presisi tanpa floating point",
        "Pembulatan kembalian tunai eksplisit dan jejak cetak struk 58/80mm",
        "Buka dan tutup shift kasir dengan rekonsiliasi kas harian",
      ]}
      emptyTitle="Katalog kasir belum memiliki item"
      emptyDescription="Tambahkan produk atau saldo pulsa di menu Produk & Stok agar siap dijual dari layar Kasir."
    />
  );
}
