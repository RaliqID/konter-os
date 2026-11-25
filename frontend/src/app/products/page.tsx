import type { Metadata } from "next";

import { ModuleScaffold } from "@/components/modules/module-scaffold";

export const metadata: Metadata = {
  title: "Produk & Stok",
};

export default function ProductsPage() {
  return (
    <ModuleScaffold
      title="Produk & Stok"
      description="Master katalog aksesoris, perangkat ber-IMEI, paket digital, kartu stok, dan penyesuaian opname."
      endpoint="/api/products"
      blockedAction="Perubahan katalog atau stok"
      capabilities={[
        "Pengelolaan SKU aksesoris (MAC) dan perangkat dengan nomor seri/IMEI",
        "Kartu pergerakan stok append-only dengan harga pokok per movement",
        "Peringatan stok menipis dan stok opname dengan persetujuan berjenjang",
        "Kolom harga modal dan margin difilter oleh server sesuai peran pengguna",
      ]}
      emptyTitle="Belum ada produk di katalog"
      emptyDescription="Tambahkan produk pertama atau impor daftar stok awal agar tersedia di kasir dan pemantauan stok."
    />
  );
}
