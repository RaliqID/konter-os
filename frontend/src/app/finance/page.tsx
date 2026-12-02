import type { Metadata } from "next";

import { FinanceWorkspace } from "@/components/modules/finance/finance-workspace";

export const metadata: Metadata = {
  title: "Keuangan & Jurnal",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

export default function FinancePage() {
  return <FinanceWorkspace />;
}
