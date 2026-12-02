"use client";

import { LogOut } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { logout } from "@/lib/auth";

import { useRole } from "./role-provider";

export function LogoutButton() {
  const router = useRouter();
  const { clearSession } = useRole();
  const [pending, setPending] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  async function handleLogout() {
    setPending(true);
    setNotice(null);
    const result = await logout();
    const purged = [
      `${result.purge.cacheNames.length} cache`,
      `${result.purge.databases.length} basis data lokal`,
      `${result.purge.storageKeys.length} kunci penyimpanan`,
    ].join(", ");
    setNotice(
      result.serverError === null
        ? `Keluar. Dibersihkan: ${purged}.`
        : `${result.serverError} Data lokal tetap dibersihkan: ${purged}.`,
    );
    clearSession();
    setPending(false);
    router.replace("/login");
  }

  return (
    <div className="flex flex-col gap-2">
      <button type="button" onClick={handleLogout} disabled={pending} aria-busy={pending} className="btn-secondary w-full justify-start">
        <LogOut aria-hidden="true" size={18} strokeWidth={1.75} />
        {pending ? "Membersihkan data…" : "Keluar"}
      </button>
      <p aria-live="polite" className="text-2xs text-muted-foreground">
        {notice}
      </p>
    </div>
  );
}
