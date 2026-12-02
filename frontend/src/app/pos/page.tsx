import type { Metadata } from "next";

import { PosWorkspace } from "@/components/modules/pos/pos-workspace";

import "./pos-print.css";

export const metadata: Metadata = {
  title: "Kasir",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

export default function PosPage() {
  return <PosWorkspace />;
}
