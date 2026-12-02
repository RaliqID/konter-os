import type { Metadata } from "next";

import { ProductsWorkspace } from "@/components/modules/products/products-workspace";

export const metadata: Metadata = {
  title: "Produk & Stok",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

export default function ProductsPage() {
  return <ProductsWorkspace />;
}
