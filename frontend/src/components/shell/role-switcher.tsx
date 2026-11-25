"use client";

import { ShieldCheck } from "lucide-react";
import { useId } from "react";

import { ROLES, useRole } from "./role-provider";

const ROLE_LABELS: Record<string, string> = {
  owner: "Owner",
  manager: "Manager",
  kasir: "Kasir",
  staff: "Staff",
};

export function RoleSwitcher() {
  const { role, source, setRole } = useRole();
  const selectId = useId();

  return (
    <div className="flex flex-col gap-1">
      <label htmlFor={selectId} className="text-2xs font-medium uppercase tracking-[0.04em] text-muted">
        Peran aktif
      </label>
      <select
        id={selectId}
        className="field-input"
        value={role}
        onChange={(event) => {
          const next = event.target.value;
          const match = ROLES.find((candidate) => candidate === next);
          if (match !== undefined) setRole(match);
        }}
      >
        {ROLES.map((candidate) => (
          <option key={candidate} value={candidate}>
            {ROLE_LABELS[candidate]}
          </option>
        ))}
      </select>
      <p className="flex items-start gap-1 text-2xs text-muted">
        <ShieldCheck aria-hidden="true" size={14} strokeWidth={1.75} className="mt-0.5 shrink-0" />
        {source === "cookie"
          ? "Menentukan menu yang tampil. Izin sebenarnya diverifikasi server."
          : "Peran sementara sampai endpoint sesi tersedia. Izin sebenarnya diverifikasi server."}
      </p>
    </div>
  );
}
