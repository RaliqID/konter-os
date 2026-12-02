"use client";

import { AlertCircle, Eye, EyeOff, Loader2 } from "lucide-react";
import { useRouter } from "next/navigation";
import { useCallback, useEffect, useState } from "react";

import { useRole } from "@/components/shell/role-provider";
import { ApiError, apiErrorMessage, apiPost, ensureCsrfCookie } from "@/lib/api";

interface RegisterResponse {
  data: {
    id: string;
    name: string;
    email: string;
    tenant_id: string;
    roles: string[];
  };
}

interface RegisterFormValues {
  store_name: string;
  branch_name: string;
  owner_name: string;
  email: string;
  password: string;
  password_confirmation: string;
}

const MIN_PASSWORD_LENGTH = 12;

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

function validateClient(values: RegisterFormValues): Record<string, string> {
  const errors: Record<string, string> = {};

  if (values.store_name.trim().length < 2) {
    errors.store_name = "Nama toko minimal 2 karakter.";
  }
  if (values.branch_name.trim().length < 2) {
    errors.branch_name = "Nama cabang minimal 2 karakter.";
  }
  if (values.owner_name.trim().length < 2) {
    errors.owner_name = "Nama pemilik minimal 2 karakter.";
  }
  const emailTrimmed = values.email.trim();
  if (emailTrimmed.length === 0 || !emailTrimmed.includes("@")) {
    errors.email = "Masukkan alamat email yang sah.";
  }
  if (values.password.length < MIN_PASSWORD_LENGTH) {
    errors.password = `Kata sandi minimal ${MIN_PASSWORD_LENGTH} karakter.`;
  }
  if (values.password_confirmation !== values.password) {
    errors.password_confirmation = "Konfirmasi kata sandi tidak sama.";
  }

  return errors;
}

export function RegisterForm() {
  const router = useRouter();
  const { authStatus, refreshSession } = useRole();

  const [values, setValues] = useState<RegisterFormValues>({
    store_name: "",
    branch_name: "Toko Utama",
    owner_name: "",
    email: "",
    password: "",
    password_confirmation: "",
  });
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmation, setShowConfirmation] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    if (authStatus === "authenticated") {
      router.replace("/dashboard");
    }
  }, [authStatus, router]);

  const updateField = useCallback(
    (field: keyof RegisterFormValues, nextValue: string) => {
      setValues((prev) => ({ ...prev, [field]: nextValue }));
      setFieldErrors((prev) => {
        if (prev[field] === undefined) return prev;
        const next = { ...prev };
        delete next[field];
        return next;
      });
    },
    [],
  );

  const onSubmit = useCallback(
    async (event: React.FormEvent<HTMLFormElement>) => {
      event.preventDefault();
      if (submitting) return;

      const clientErrors = validateClient(values);
      if (Object.keys(clientErrors).length > 0) {
        setFieldErrors(clientErrors);
        setError("Periksa kembali isian yang ditandai.");
        return;
      }

      setSubmitting(true);
      setError(null);
      setFieldErrors({});

      const payload: RegisterFormValues = {
        store_name: values.store_name.trim(),
        branch_name: values.branch_name.trim(),
        owner_name: values.owner_name.trim(),
        email: values.email.trim(),
        password: values.password,
        password_confirmation: values.password_confirmation,
      };

      try {
        await ensureCsrfCookie();
        await apiPost<RegisterResponse>("/api/v1/auth/register", payload);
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
    [refreshSession, router, submitting, values],
  );

  if (authStatus === "loading" || authStatus === "authenticated") {
    return (
      <div className="flex flex-col gap-4" aria-busy="true" aria-live="polite">
        <div className="h-11 w-full animate-pulse rounded-sm bg-surface-2" />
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
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="flex flex-col gap-1.5">
          <label htmlFor="store_name" className="text-sm font-medium text-primary">
            Nama Toko
          </label>
          <input
            id="store_name"
            name="store_name"
            type="text"
            autoComplete="organization"
            placeholder="Contoh: Berkah Cell"
            required
            value={values.store_name}
            onChange={(event) => updateField("store_name", event.target.value)}
            aria-invalid={fieldErrors.store_name !== undefined}
            aria-describedby={fieldErrors.store_name !== undefined ? "store_name-error" : undefined}
            className="field-input"
          />
          {fieldErrors.store_name !== undefined ? (
            <p id="store_name-error" role="alert" className="text-xs text-danger-fg">
              {fieldErrors.store_name}
            </p>
          ) : null}
        </div>

        <div className="flex flex-col gap-1.5">
          <label htmlFor="branch_name" className="text-sm font-medium text-primary">
            Nama Cabang
          </label>
          <input
            id="branch_name"
            name="branch_name"
            type="text"
            placeholder="Toko Utama"
            required
            value={values.branch_name}
            onChange={(event) => updateField("branch_name", event.target.value)}
            aria-invalid={fieldErrors.branch_name !== undefined}
            aria-describedby={
              fieldErrors.branch_name !== undefined ? "branch_name-error" : undefined
            }
            className="field-input"
          />
          {fieldErrors.branch_name !== undefined ? (
            <p id="branch_name-error" role="alert" className="text-xs text-danger-fg">
              {fieldErrors.branch_name}
            </p>
          ) : null}
        </div>
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor="owner_name" className="text-sm font-medium text-primary">
          Nama Pemilik
        </label>
        <input
          id="owner_name"
          name="owner_name"
          type="text"
          autoComplete="name"
          placeholder="Nama lengkap pemilik toko"
          required
          value={values.owner_name}
          onChange={(event) => updateField("owner_name", event.target.value)}
          aria-invalid={fieldErrors.owner_name !== undefined}
          aria-describedby={fieldErrors.owner_name !== undefined ? "owner_name-error" : undefined}
          className="field-input"
        />
        {fieldErrors.owner_name !== undefined ? (
          <p id="owner_name-error" role="alert" className="text-xs text-danger-fg">
            {fieldErrors.owner_name}
          </p>
        ) : null}
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor="email" className="text-sm font-medium text-primary">
          Email
        </label>
        <input
          id="email"
          name="email"
          type="email"
          autoComplete="email"
          placeholder="pemilik@konteranda.id"
          required
          value={values.email}
          onChange={(event) => updateField("email", event.target.value)}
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
          Kata Sandi
        </label>
        <div className="relative">
          <input
            id="password"
            name="password"
            type={showPassword ? "text" : "password"}
            autoComplete="new-password"
            minLength={MIN_PASSWORD_LENGTH}
            placeholder="Minimal 12 karakter"
            required
            value={values.password}
            onChange={(event) => updateField("password", event.target.value)}
            aria-invalid={fieldErrors.password !== undefined}
            aria-describedby={
              fieldErrors.password !== undefined ? "password-error" : "password-hint"
            }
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
        ) : (
          <p id="password-hint" className="text-xs text-muted-foreground">
            Gunakan minimal {MIN_PASSWORD_LENGTH} karakter kombinasi huruf dan angka.
          </p>
        )}
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor="password_confirmation" className="text-sm font-medium text-primary">
          Konfirmasi Kata Sandi
        </label>
        <div className="relative">
          <input
            id="password_confirmation"
            name="password_confirmation"
            type={showConfirmation ? "text" : "password"}
            autoComplete="new-password"
            minLength={MIN_PASSWORD_LENGTH}
            placeholder="Ulangi kata sandi"
            required
            value={values.password_confirmation}
            onChange={(event) => updateField("password_confirmation", event.target.value)}
            aria-invalid={fieldErrors.password_confirmation !== undefined}
            aria-describedby={
              fieldErrors.password_confirmation !== undefined
                ? "password_confirmation-error"
                : undefined
            }
            className="field-input pr-11"
          />
          <button
            type="button"
            onClick={() => setShowConfirmation((prev) => !prev)}
            aria-label={
              showConfirmation
                ? "Sembunyikan konfirmasi kata sandi"
                : "Tampilkan konfirmasi kata sandi"
            }
            aria-pressed={showConfirmation}
            className="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-muted-foreground transition-colors hover:text-primary"
          >
            {showConfirmation ? (
              <EyeOff aria-hidden="true" size={18} strokeWidth={1.75} />
            ) : (
              <Eye aria-hidden="true" size={18} strokeWidth={1.75} />
            )}
          </button>
        </div>
        {fieldErrors.password_confirmation !== undefined ? (
          <p id="password_confirmation-error" role="alert" className="text-xs text-danger-fg">
            {fieldErrors.password_confirmation}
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
            <span>Mendaftarkan toko...</span>
          </>
        ) : (
          <span>Daftar &amp; Mulai Pakai</span>
        )}
      </button>
    </form>
  );
}
