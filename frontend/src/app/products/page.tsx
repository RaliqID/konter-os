import type { Metadata } from "next";

import { ProductsWorkspace } from "@/components/modules/products/products-workspace";

export const metadata: Metadata = {
  title: "Produk & Stok",
};

export default function ProductsPage() {
  return <ProductsWorkspace />;
}
