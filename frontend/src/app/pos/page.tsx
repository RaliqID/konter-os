import type { Metadata } from "next";

import { PosWorkspace } from "@/components/modules/pos/pos-workspace";

import "./pos-print.css";

export const metadata: Metadata = {
  title: "Kasir",
};

export default function PosPage() {
  return <PosWorkspace />;
}
