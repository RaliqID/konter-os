"use client";

import { AlertCircle, Eye, EyeOff, Loader2 } from "lucide-react";
import { useRouter } from "next/navigation";
import { useCallback, useEffect, useState } from "react";

import { useRole } from "@/components/shell/role-provider";
import { ApiError, apiErrorMessage, apiPost, ensureCsrfCookie } from "@/lib/api";

interface SessionUser {
  id: string;
  name: string;
  email: string;
  tenant_id: string;
  roles: string[];
}

interface LoginResponse {
  data: SessionUser;
}

function extractFieldErrors(error: unknown): Record<string, string> {
  if (!(error instanceof ApiError) || error.code !== "VALIDATION") return {};
  if (typeof error.details !== "object" || error.details === null) return {};

  const record = error.details as Record<string, unknown>;
  const source =
    typeof record.errors === "object" && record.errors !== null
      ? (record.errors as Record<string, unknown>)
      : record;

  const result: Record<string, string> = {};
  for (const [key, value] of Object.entries(source)) {
    if (Array.isArray(value) && typeof value[0] === "string" && value[0].length > 0) {
      result[key] = value[0];
    }
  }
  return result;
}

export function LoginForm() {
  const router = useRouter();
  const { authStatus, refreshSession } = useRole();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    if (authStatus === "authenticated") {
      router.replace("/dashboard");
    }
  }, [authStatus, router]);

  const onSubmit = useCallback(
    async (event: React.FormEvent<HTMLFormElement>) => {
      event.preventDefault();
      if (submitting) return;

      const nextErrors: Record<string, string> = {};
      const trimmedEmail = email.trim();
      if (trimmedEmail.length === 0) {
        nextErrors.email = "Email wajib diisi.";
      }
      if (password.length === 0) {
        nextErrors.password = "Kata sandi wajib diisi.";
      }
      if (Object.keys(nextErrors).length > 0) {
        setFieldErrors(nextErrors);
        setError("Periksa kembali isian yang ditandai.");
        return;
      }

      setSubmitting(true);
      setError(null);
      setFieldErrors({});

      try {
        await ensureCsrfCookie();
        await apiPost<LoginResponse>("/api/v1/auth/login", {
          email: trimmedEmail,
          password,
        });
        await refreshSession();
        router.replace("/dashboard");
      } catch (cause) {
        const parsedFields = extractFieldErrors(cause);
        if (Object.keys(parsedFields).length > 0) {
          setFieldErrors(parsedFields);
        }
        setError(apiErrorMessage(cause));
        setSubmitting(false);
      }
    },
    [email, password, refreshSession, router, submitting],
  );

  if (authStatus === "loading" || authStatus === "authenticated") {
    return (
      <div className="flex flex-col gap-4" aria-busy="true" aria-live="polite">
        <div className="h-11 w-full animate-pulse rounded-sm bg-surface-2" />
        <div className="h-11 w-full animate-pulse rounded-sm bg-surface-2" />
        <div className="mt-1 flex items-center gap-2 text-xs text-muted-foreground">
          <Loader2 aria-hidden="true" size={14} className="animate-spin text-brand" />
          <span>
            {authStatus === "authenticated"
              ? "Sesi aktif ditemukan, mengalihkan ke dashboard..."
              : "Memeriksa sesi masuk..."}
          </span>
        </div>
      </div>
    );
  }

  return (
    <form onSubmit={onSubmit} className="flex w-full flex-col gap-4" noValidate>
      <div className="flex flex-col gap-1.5">
        <label htmlFor="email" className="text-sm font-medium text-primary">
          Email
        </label>
        <input
          id="email"
          name="email"
          type="email"
          autoComplete="username"
          placeholder="pemilik@konteranda.id"
          required
          value={email}
          onChange={(event) => {
            setEmail(event.target.value);
            if (fieldErrors.email !== undefined) {
              setFieldErrors((prev) => {
                const next = { ...prev };
                delete next.email;
                return next;
              });
            }
          }}
          aria-invalid={fieldErrors.email !== undefined}
          aria-describedby={fieldErrors.email !== undefined ? "email-error" : undefined}
          className="field-input"
        />
        {fieldErrors.email !== undefined ? (
          <p id="email-error" role="alert" className="text-xs text-danger-fg">
            {fieldErrors.email}
          </p>
        ) : null}
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor="password" className="text-sm font-medium text-primary">
          Kata sandi
        </label>
        <div className="relative">
          <input
            id="password"
            name="password"
            type={showPassword ? "text" : "password"}
            autoComplete="current-password"
            placeholder="Masukkan kata sandi"
            required
            value={password}
            onChange={(event) => {
              setPassword(event.target.value);
              if (fieldErrors.password !== undefined) {
                setFieldErrors((prev) => {
                  const next = { ...prev };
                  delete next.password;
                  return next;
                });
              }
            }}
            aria-invalid={fieldErrors.password !== undefined}
            aria-describedby={fieldErrors.password !== undefined ? "password-error" : undefined}
            className="field-input pr-11"
          />
          <button
            type="button"
            onClick={() => setShowPassword((prev) => !prev)}
            aria-label={showPassword ? "Sembunyikan kata sandi" : "Tampilkan kata sandi"}
            aria-pressed={showPassword}
            className="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-muted-foreground transition-colors hover:text-primary"
          >
            {showPassword ? (
              <EyeOff aria-hidden="true" size={18} strokeWidth={1.75} />
            ) : (
              <Eye aria-hidden="true" size={18} strokeWidth={1.75} />
            )}
          </button>
        </div>
        {fieldErrors.password !== undefined ? (
          <p id="password-error" role="alert" className="text-xs text-danger-fg">
            {fieldErrors.password}
          </p>
        ) : null}
      </div>

      {error !== null ? (
        <div
          role="alert"
          className="flex items-start gap-2 rounded-sm border border-danger-fg/20 bg-danger-bg px-3 py-2.5 text-xs text-danger-fg"
        >
          <AlertCircle aria-hidden="true" size={16} className="mt-0.5 shrink-0" />
          <span>{error}</span>
        </div>
      ) : null}

      <button type="submit" disabled={submitting} className="btn-primary mt-1 w-full">
        {submitting ? (
          <>
            <Loader2 aria-hidden="true" size={16} className="animate-spin" />
            <span>Memeriksa akun...</span>
          </>
        ) : (
          <span>Masuk ke Dashboard</span>
        )}
      </button>
    </form>
  );
}
