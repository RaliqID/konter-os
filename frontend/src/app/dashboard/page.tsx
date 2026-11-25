import type { Metadata } from "next";

import { DashboardView } from "@/components/modules/dashboard-view";

export const metadata: Metadata = {
  title: "Ringkasan",
};

export default function DashboardPage() {
  return <DashboardView />;
}
