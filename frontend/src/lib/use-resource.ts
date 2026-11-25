"use client";

import { useCallback, useEffect, useRef, useState } from "react";

import { ApiError, apiErrorMessage, isApiError } from "./api";
import { readCache, writeCache } from "./session-cache";

export type ResourcePhase = "idle" | "loading" | "success" | "error";

export interface Resource<T> {
  phase: ResourcePhase;
  data: T | null;
  error: ApiError | null;
  /** true = data dari cache sesi karena pemuatan terbaru gagal (D-003: baca = cache). */
  stale: boolean;
  syncedAt: string | null;
  reload: () => void;
}

export interface UseResourceOptions {
  enabled?: boolean;
}

function toApiError(error: unknown): ApiError {
  if (isApiError(error)) return error;
  return new ApiError(0, "NETWORK", apiErrorMessage(error));
}

/**
 * Pemuatan data dengan 4 state (loading/empty ditentukan pemanggil/error/success)
 * plus penanda stale. Hasil sukses disimpan di cache memori sesi saja.
 */
export function useResource<T>(
  key: string,
  load: (signal: AbortSignal) => Promise<T>,
  options: UseResourceOptions = {},
): Resource<T> {
  const enabled = options.enabled ?? true;
  const loadRef = useRef(load);
  loadRef.current = load;

  const [nonce, setNonce] = useState(0);
  const [state, setState] = useState<Omit<Resource<T>, "reload">>(() => {
    const cached = readCache<T>(key);
    if (cached !== undefined) {
      return { phase: "loading", data: cached.value, error: null, stale: false, syncedAt: cached.storedAt };
    }
    return { phase: enabled ? "loading" : "idle", data: null, error: null, stale: false, syncedAt: null };
  });

  useEffect(() => {
    if (!enabled) {
      setState((previous) => ({ ...previous, phase: "idle", error: null, stale: false }));
      return;
    }

    const controller = new AbortController();
    let cancelled = false;
    setState((previous) => ({ ...previous, phase: "loading", error: null }));

    loadRef.current(controller.signal).then(
      (value) => {
        if (cancelled) return;
        writeCache(key, value);
        setState({ phase: "success", data: value, error: null, stale: false, syncedAt: new Date().toISOString() });
      },
      (error: unknown) => {
        if (cancelled) return;
        const apiError = toApiError(error);
        const cached = readCache<T>(key);
        if (cached !== undefined) {
          setState({ phase: "success", data: cached.value, error: apiError, stale: true, syncedAt: cached.storedAt });
          return;
        }
        setState({ phase: "error", data: null, error: apiError, stale: false, syncedAt: null });
      },
    );

    return () => {
      cancelled = true;
      controller.abort();
    };
  }, [key, nonce, enabled]);

  const reload = useCallback(() => {
    setNonce((value) => value + 1);
  }, []);

  return { ...state, reload };
}
