"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";

import { ROLES, isRole, type Role } from "@/lib/navigation";
import { clearSessionCache } from "@/lib/session-cache";

const ROLE_COOKIE = "konter_role";
const DEFAULT_ROLE: Role = "owner";

export type RoleSource = "cookie" | "default";

interface RoleContextValue {
  role: Role;
  source: RoleSource;
  setRole: (role: Role) => void;
}

const RoleContext = createContext<RoleContextValue | null>(null);

function readRoleCookie(): Role | null {
  const entry = document.cookie
    .split(";")
    .map((part) => part.trim())
    .find((part) => part.startsWith(`${ROLE_COOKIE}=`));
  if (entry === undefined) return null;
  const value = decodeURIComponent(entry.slice(ROLE_COOKIE.length + 1));
  return isRole(value) ? value : null;
}

/**
 * Peran di klien hanya mengatur visibilitas navigasi. Otorisasi tetap di server
 * (DECISION_LOG D-009). Sampai endpoint sesi tersedia, peran dibaca dari cookie
 * dan dapat diubah lewat pemilih peran sementara di area akun.
 */
export function RoleProvider({ children }: { children: ReactNode }) {
  const [role, setRoleState] = useState<Role>(DEFAULT_ROLE);
  const [source, setSource] = useState<RoleSource>("default");

  useEffect(() => {
    const stored = readRoleCookie();
    if (stored !== null) {
      setRoleState(stored);
      setSource("cookie");
    }
  }, []);

  const setRole = useCallback((next: Role) => {
    clearSessionCache();
    document.cookie = `${ROLE_COOKIE}=${encodeURIComponent(next)}; path=/; max-age=31536000; samesite=lax`;
    setRoleState(next);
    setSource("cookie");
  }, []);

  const value = useMemo<RoleContextValue>(() => ({ role, source, setRole }), [role, source, setRole]);

  return <RoleContext.Provider value={value}>{children}</RoleContext.Provider>;
}

export function useRole(): RoleContextValue {
  const context = useContext(RoleContext);
  if (context === null) {
    throw new Error("useRole harus dipakai di dalam RoleProvider");
  }
  return context;
}

export { ROLES };
