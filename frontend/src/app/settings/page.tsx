import type { Metadata } from "next";

import { SettingsWorkspace } from "@/components/modules/settings/settings-workspace";

export const metadata: Metadata = {
  title: "Pengaturan Konter",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

export default function SettingsPage() {
  return <SettingsWorkspace />;
}
