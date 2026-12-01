"use client";

import { ApiError, apiRequest } from "./api";
import { purgeClientCaches, type PurgeReport } from "./purge";

export const LOGOUT_ENDPOINT = "/api/v1/auth/logout";

export interface LogoutResult {
  serverRevoked: boolean;
  serverError: string | null;
  purge: PurgeReport;
}

/**
 * Logout = cabut sesi di server (best effort) lalu purge lokal tanpa syarat.
 * Purge tidak pernah dilewati meskipun permintaan server gagal, supaya data
 * tidak tertinggal di perangkat bergantian.
 */
export async function logout(): Promise<LogoutResult> {
  let serverRevoked = false;
  let serverError: string | null = null;

  try {
    await apiRequest<void>(LOGOUT_ENDPOINT, { method: "POST" });
    serverRevoked = true;
  } catch (error) {
    serverError = error instanceof ApiError ? error.message : "Tidak bisa menghubungi server untuk logout.";
  }

  const purge = await purgeClientCaches();
  return { serverRevoked, serverError, purge };
}
