import type { Metadata } from "next";

import { ModuleScaffold } from "@/components/modules/module-scaffold";

export const metadata: Metadata = {
  title: "Pengaturan",
};

export default function SettingsPage() {
  return (
    <ModuleScaffold
      title="Pengaturan"
      description="Profil konter, jam cut-off tanggal bisnis, pembulatan tunai, status pajak, dan manajemen peran pengguna."
      endpoint="/api/settings"
      blockedAction="Penyimpanan perubahan pengaturan"
      capabilities={[
        "Identitas konter dan format struk 58/80mm untuk cetak atau bagikan PDF",
        "Pengaturan jam cut-off tanggal bisnis dan langkah pembulatan kembalian tunai",
        "Manajemen pengguna, penetapan peran, dan aturan persetujuan berjenjang",
        "Konfigurasi status pajak tenant dan kebijakan retensi data pelanggan",
      ]}
      emptyTitle="Pengaturan konter belum dimuat"
      emptyDescription="Konfigurasi tenant akan tampil setelah profil konter tersedia dari server."
    />
  );
}
