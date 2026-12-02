import type { Metadata } from "next";

import { DashboardView } from "@/components/modules/dashboard-view";

export const metadata: Metadata = {
  title: "Ringkasan",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

export default function DashboardPage() {
  return <DashboardView />;
}
