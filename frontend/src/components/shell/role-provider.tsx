"use client";

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";

import { apiGet } from "@/lib/api";
import { ROLES, isRole, type Role } from "@/lib/navigation";
import { clearSessionCache } from "@/lib/session-cache";

const AUTH_ME_ENDPOINT = "/api/v1/auth/me";
const FALLBACK_ROLE: Role = "kasir";

export type RoleSource = "session" | "default";
export type AuthStatus = "loading" | "authenticated" | "unauthenticated";

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  tenant_id: string;
  tenant_name: string;
  roles: string[];
}

interface MeResponse {
  data: AuthUser;
}

interface RoleContextValue {
  role: Role;
  user: AuthUser | null;
  tenantName: string | null;
  authStatus: AuthStatus;
  source: RoleSource;
  setRole: (role: Role) => void;
  refreshSession: () => Promise<void>;
  clearSession: () => void;
}

const RoleContext = createContext<RoleContextValue | null>(null);

function resolvePrimaryRole(roles: readonly string[] | undefined): Role {
  if (!Array.isArray(roles)) return FALLBACK_ROLE;
  for (const candidate of roles) {
    if (isRole(candidate)) {
      return candidate;
    }
  }
  return FALLBACK_ROLE;
}

function isValidAuthUser(value: unknown): value is AuthUser {
  if (typeof value !== "object" || value === null) return false;
  const candidate = value as Partial<AuthUser>;
  return (
    typeof candidate.id === "string" &&
    typeof candidate.name === "string" &&
    typeof candidate.email === "string" &&
    typeof candidate.tenant_id === "string" &&
    typeof candidate.tenant_name === "string" &&
    Array.isArray(candidate.roles)
  );
}

/**
 * Menyediakan state sesi terautentikasi dari `GET /api/v1/auth/me`.
 * State awal selalu `loading` pada server dan klien untuk mencegah hydration mismatch.
 */
export function RoleProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [authStatus, setAuthStatus] = useState<AuthStatus>("loading");

  const refreshSession = useCallback(async () => {
    try {
      const response = await apiGet<MeResponse>(AUTH_ME_ENDPOINT);
      if (isValidAuthUser(response?.data)) {
        setUser(response.data);
        setAuthStatus("authenticated");
      } else {
        setUser(null);
        setAuthStatus("unauthenticated");
      }
    } catch {
      setUser(null);
      setAuthStatus("unauthenticated");
    }
  }, []);

  const clearSession = useCallback(() => {
    clearSessionCache();
    setUser(null);
    setAuthStatus("unauthenticated");
  }, []);

  useEffect(() => {
    let active = true;

    async function loadInitialSession() {
      try {
        const response = await apiGet<MeResponse>(AUTH_ME_ENDPOINT);
        if (!active) return;
        if (isValidAuthUser(response?.data)) {
          setUser(response.data);
          setAuthStatus("authenticated");
        } else {
          setUser(null);
          setAuthStatus("unauthenticated");
        }
      } catch {
        if (!active) return;
        setUser(null);
        setAuthStatus("unauthenticated");
      }
    }

    void loadInitialSession();

    return () => {
      active = false;
    };
  }, []);

  const setRole = useCallback(() => {
    // No-op aman: peran ditentukan oleh sesi server, tidak bisa diubah di klien.
  }, []);

  const role: Role = user !== null ? resolvePrimaryRole(user.roles) : FALLBACK_ROLE;
  const source: RoleSource = user !== null ? "session" : "default";
  const tenantName: string | null = user !== null ? user.tenant_name : null;

  const value = useMemo<RoleContextValue>(
    () => ({
      role,
      user,
      tenantName,
      authStatus,
      source,
      setRole,
      refreshSession,
      clearSession,
    }),
    [role, user, tenantName, authStatus, source, setRole, refreshSession, clearSession],
  );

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
