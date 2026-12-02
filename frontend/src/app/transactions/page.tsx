import type { Metadata } from "next";

import { TransactionsWorkspace } from "@/components/modules/transactions/transactions-workspace";

export const metadata: Metadata = {
  title: "Transaksi",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

export default function TransactionsPage() {
  return <TransactionsWorkspace />;
}
