import type { Metadata } from "next";

import { CustomersWorkspace } from "@/components/modules/customers/customers-workspace";

export const metadata: Metadata = {
  title: "Pelanggan & Piutang",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

export default function CustomersPage() {
  return <CustomersWorkspace />;
}
