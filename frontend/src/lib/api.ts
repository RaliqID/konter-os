/**
 * Klien API terpusat. Semua permintaan bersifat same-origin dan menembak `/api/...`
 * (AGENTS.md §3.3 butir 2: frontend dilarang menyebut port backend). Kredensial
 * dikirim sebagai cookie (DECISION_LOG D-002: Sanctum SPA cookie mode, bukan
 * bearer token di localStorage).
 */

export const API_PREFIX = "/api/";
const SANCTUM_CSRF_ENDPOINT = "/sanctum/csrf-cookie";
const XSRF_COOKIE_NAME = "XSRF-TOKEN";

let pendingCsrfRequest: Promise<void> | null = null;

export function readXsrfToken(): string | null {
  if (typeof document === "undefined" || document.cookie.length === 0) {
    return null;
  }

  const prefix = `${XSRF_COOKIE_NAME}=`;
  const cookies = document.cookie.split(";");
  for (const part of cookies) {
    const trimmed = part.trim();
    if (!trimmed.startsWith(prefix)) continue;
    const rawValue = trimmed.slice(prefix.length);
    if (rawValue.length === 0) return null;
    try {
      return decodeURIComponent(rawValue);
    } catch {
      return rawValue;
    }
  }

  return null;
}

export async function ensureCsrfCookie(): Promise<void> {
  if (typeof document === "undefined") return;
  if (readXsrfToken() !== null) return;
  if (pendingCsrfRequest !== null) {
    return pendingCsrfRequest;
  }

  pendingCsrfRequest = (async () => {
    let response: Response;
    try {
      response = await fetch(SANCTUM_CSRF_ENDPOINT, {
        method: "GET",
        headers: { Accept: "application/json" },
        credentials: "include",
      });
    } catch {
      throw new ApiError(0, "NETWORK", "Tidak bisa menghubungi server. Periksa koneksi.");
    }

    if (!response.ok) {
      throw new ApiError(
        response.status,
        codeForStatus(response.status),
        STATUS_MESSAGES[response.status] ?? `Gagal mengambil token CSRF (status ${response.status}).`,
      );
    }
  })().finally(() => {
    pendingCsrfRequest = null;
  });

  return pendingCsrfRequest;
}

export type HttpMethod = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

export type ApiErrorCode =
  | "INVALID_PATH"
  | "NETWORK"
  | "TIMEOUT"
  | "INVALID_RESPONSE"
  | "UNAUTHORIZED"
  | "FORBIDDEN"
  | "NOT_FOUND"
  | "VALIDATION"
  | "CONFLICT"
  | "RATE_LIMITED"
  | "SERVER";

export class ApiError extends Error {
  readonly status: number;
  readonly code: ApiErrorCode;
  readonly details: unknown;

  constructor(status: number, code: ApiErrorCode, message: string, details: unknown = null) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.code = code;
    this.details = details;
  }
}

export interface ApiRequestOptions {
  method?: HttpMethod;
  body?: unknown;
  headers?: Record<string, string>;
  signal?: AbortSignal;
  timeoutMs?: number;
}

interface ErrorPayload {
  message?: unknown;
  errors?: unknown;
}

const STATUS_MESSAGES: Record<number, string> = {
  401: "Sesi berakhir. Silakan masuk lagi.",
  403: "Anda tidak punya izin untuk tindakan ini.",
  404: "Data tidak ditemukan.",
  409: "Data sudah berubah. Muat ulang lalu ulangi.",
  422: "Periksa kembali isian yang ditandai.",
  429: "Terlalu banyak permintaan. Tunggu sebentar lalu ulangi.",
  500: "Server gagal memproses permintaan.",
  502: "Server tidak merespons dengan benar.",
  503: "Layanan sedang tidak tersedia.",
  504: "Server tidak merespons tepat waktu.",

};

function codeForStatus(status: number): ApiErrorCode {
  if (status === 401) return "UNAUTHORIZED";
  if (status === 403) return "FORBIDDEN";
  if (status === 404) return "NOT_FOUND";
  if (status === 409) return "CONFLICT";
  if (status === 422) return "VALIDATION";
  if (status === 429) return "RATE_LIMITED";
  if (status >= 500) return "SERVER";
  return "SERVER";
}

function assertSameOriginPath(path: string): void {
  if (!path.startsWith(API_PREFIX) || path.includes("://") || path.startsWith("//")) {
    throw new ApiError(0, "INVALID_PATH", `Path API harus relatif dan diawali "${API_PREFIX}": "${path}"`);
  }
}

function readErrorPayload(payload: unknown): ErrorPayload {
  if (typeof payload !== "object" || payload === null) return {};
  const candidate = payload as ErrorPayload;
  return { message: candidate.message, errors: candidate.errors };
}

export function isApiError(value: unknown): value is ApiError {
  return value instanceof ApiError;
}

/** Pesan siap tampil untuk pengguna. Tidak pernah kosong. */
export function apiErrorMessage(error: unknown): string {
  if (isApiError(error)) return error.message;
  if (error instanceof Error && error.message.length > 0) return error.message;
  return "Terjadi kesalahan yang tidak terduga.";
}

async function readBody(response: Response): Promise<unknown> {
  const text = await response.text();
  if (text.length === 0) return null;
  try {
    return JSON.parse(text) as unknown;
  } catch {
    throw new ApiError(response.status, "INVALID_RESPONSE", "Respons server bukan JSON yang sah.");
  }
}

export async function apiRequest<T>(path: string, options: ApiRequestOptions = {}): Promise<T> {
  assertSameOriginPath(path);

  const { method = options.body === undefined ? "GET" : "POST", timeoutMs = 15000 } = options;

  const headers: Record<string, string> = { Accept: "application/json", ...options.headers };
  if (method !== "GET") {
    await ensureCsrfCookie();
    const xsrfToken = readXsrfToken();
    if (xsrfToken !== null && headers["X-XSRF-TOKEN"] === undefined) {
      headers["X-XSRF-TOKEN"] = xsrfToken;
    }
  }

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(new DOMException("timeout", "TimeoutError")), timeoutMs);
  const abortFromCaller = () => controller.abort(options.signal?.reason);
  options.signal?.addEventListener("abort", abortFromCaller, { once: true });

  let payload: string | undefined;
  if (options.body !== undefined) {
    headers["Content-Type"] = "application/json";
    payload = JSON.stringify(options.body);
  }

  let response: Response;
  try {
    response = await fetch(path, {
      method,
      headers,
      body: payload,
      credentials: "include",
      signal: controller.signal,
    });
  } catch (cause) {
    if (options.signal?.aborted) throw cause;
    if (controller.signal.aborted) {
      throw new ApiError(0, "TIMEOUT", "Permintaan melebihi batas waktu. Coba lagi.");
    }
    throw new ApiError(0, "NETWORK", "Tidak bisa menghubungi server. Periksa koneksi.");
  } finally {
    clearTimeout(timer);
    options.signal?.removeEventListener("abort", abortFromCaller);
  }

  if (response.status === 204) return undefined as T;

  const body = await readBody(response);
  if (!response.ok) {
    const { message, errors } = readErrorPayload(body);
    const fallback = STATUS_MESSAGES[response.status] ?? `Permintaan gagal dengan status ${response.status}.`;
    const text = typeof message === "string" && message.length > 0 ? message : fallback;
    throw new ApiError(response.status, codeForStatus(response.status), text, errors);
  }

  return body as T;
}

export function apiGet<T>(path: string, options: Omit<ApiRequestOptions, "method" | "body"> = {}): Promise<T> {
  return apiRequest<T>(path, { ...options, method: "GET" });
}

export function apiPost<T>(path: string, body: unknown, options: Omit<ApiRequestOptions, "method" | "body"> = {}): Promise<T> {
  return apiRequest<T>(path, { ...options, method: "POST", body });
}
