"use client";

import { createContext, useCallback, useContext, useMemo, useSyncExternalStore, type ReactNode } from "react";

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
const listeners = new Set<() => void>();

function readRoleCookie(): Role | null {
  if (typeof document === "undefined") return null;
  const entry = document.cookie
    .split(";")
    .map((part) => part.trim())
    .find((part) => part.startsWith(`${ROLE_COOKIE}=`));
  if (entry === undefined) return null;
  const value = decodeURIComponent(entry.slice(ROLE_COOKIE.length + 1));
  return isRole(value) ? value : null;
}

function subscribeRole(listener: () => void): () => void {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

function getServerRoleSnapshot(): Role | null {
  return null;
}

function notifyRoleListeners(): void {
  for (const listener of listeners) {
    listener();
  }
}

/**
 * Peran di klien hanya mengatur visibilitas navigasi. Otorisasi tetap di server
 * (DECISION_LOG D-009). Sampai endpoint sesi tersedia, peran dibaca dari cookie
 * via `useSyncExternalStore` agar bebas hydration mismatch.
 */
export function RoleProvider({ children }: { children: ReactNode }) {
  const storedRole = useSyncExternalStore(subscribeRole, readRoleCookie, getServerRoleSnapshot);
  const role: Role = storedRole ?? DEFAULT_ROLE;
  const source: RoleSource = storedRole !== null ? "cookie" : "default";

  const setRole = useCallback((next: Role) => {
    clearSessionCache();
    document.cookie = `${ROLE_COOKIE}=${encodeURIComponent(next)}; path=/; max-age=31536000; samesite=lax`;
    notifyRoleListeners();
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
