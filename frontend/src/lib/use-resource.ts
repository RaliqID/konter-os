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

interface InternalResourceState<T> {
  requestId: string;
  phase: ResourcePhase;
  data: T | null;
  error: ApiError | null;
  stale: boolean;
  syncedAt: string | null;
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

  useEffect(() => {
    loadRef.current = load;
  });

  const [nonce, setNonce] = useState(0);
  const requestId = `${key}:${nonce}`;

  const [state, setState] = useState<InternalResourceState<T>>(() => {
    const cached = readCache<T>(key);
    if (cached !== undefined) {
      return {
        requestId: "",
        phase: "loading",
        data: cached.value,
        error: null,
        stale: false,
        syncedAt: cached.storedAt,
      };
    }
    return {
      requestId: "",
      phase: enabled ? "loading" : "idle",
      data: null,
      error: null,
      stale: false,
      syncedAt: null,
    };
  });

  useEffect(() => {
    if (!enabled) return;

    const controller = new AbortController();
    let cancelled = false;

    loadRef.current(controller.signal).then(
      (value) => {
        if (cancelled) return;
        writeCache(key, value);
        setState({
          requestId,
          phase: "success",
          data: value,
          error: null,
          stale: false,
          syncedAt: new Date().toISOString(),
        });
      },
      (error: unknown) => {
        if (cancelled) return;
        const apiError = toApiError(error);
        const cached = readCache<T>(key);
        if (cached !== undefined) {
          setState({
            requestId,
            phase: "success",
            data: cached.value,
            error: apiError,
            stale: true,
            syncedAt: cached.storedAt,
          });
          return;
        }
        setState({
          requestId,
          phase: "error",
          data: null,
          error: apiError,
          stale: false,
          syncedAt: null,
        });
      },
    );

    return () => {
      cancelled = true;
      controller.abort();
    };
  }, [key, requestId, enabled]);

  const reload = useCallback(() => {
    setNonce((value) => value + 1);
  }, []);

  if (!enabled) {
    return {
      phase: "idle",
      data: state.data,
      error: null,
      stale: false,
      syncedAt: state.syncedAt,
      reload,
    };
  }

  const isPending = state.requestId !== requestId;
  if (isPending) {
    return {
      phase: "loading",
      data: state.data,
      error: null,
      stale: state.stale,
      syncedAt: state.syncedAt,
      reload,
    };
  }

  return {
    phase: state.phase,
    data: state.data,
    error: state.error,
    stale: state.stale,
    syncedAt: state.syncedAt,
    reload,
  };
}
