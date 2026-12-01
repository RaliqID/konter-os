"use client";

import { useRouter } from "next/navigation";
import Link from "next/link";
import { useCallback, useState } from "react";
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

interface ValidationErrorPayload {
  errors?: Record<string, string[]>;
}

function firstFieldError(error: unknown, field: string): string | null {
  if (!(error instanceof ApiError) || error.code !== "VALIDATION") return null;
  const payload = (error.details ?? null) as ValidationErrorPayload | null;
  const messages = payload?.errors?.[field];
  return Array.isArray(messages) && messages.length > 0 ? messages[0] : null;
}

export function LoginForm() {
  const router = useRouter();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const onSubmit = useCallback(
    async (event: React.FormEvent<HTMLFormElement>) => {
      event.preventDefault();
      setSubmitting(true);
      setError(null);
      setFieldErrors({});

      try {
        await ensureCsrfCookie();
        await apiPost<LoginResponse>("/api/v1/auth/login", { email, password });
        router.replace("/dashboard");
      } catch (cause) {
        const emailError = firstFieldError(cause, "email");
        if (emailError !== null) {
          setFieldErrors({ email: emailError });
        }
        setError(apiErrorMessage(cause));
        setSubmitting(false);
      }
    },
    [email, password, router],
  );

  const disabled = submitting || email.length === 0 || password.length === 0;

  return (
    <form onSubmit={onSubmit} className="flex w-full max-w-sm flex-col gap-4" noValidate>
      <div className="flex flex-col gap-1">
        <label htmlFor="email" className="text-sm font-medium">
          Email
        </label>
        <input
          id="email"
          name="email"
          type="email"
          autoComplete="username"
          required
          value={email}
          onChange={(event) => setEmail(event.target.value)}
          aria-invalid={fieldErrors.email !== undefined}
          aria-describedby={fieldErrors.email !== undefined ? "email-error" : undefined}
          className="min-h-11 rounded-md border px-3 py-2"
        />
        {fieldErrors.email !== undefined ? (
          <p id="email-error" role="alert" className="text-sm">
            {fieldErrors.email}
          </p>
        ) : null}
      </div>

      <div className="flex flex-col gap-1">
        <label htmlFor="password" className="text-sm font-medium">
          Kata sandi
        </label>
        <input
          id="password"
          name="password"
          type="password"
          autoComplete="current-password"
          required
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          className="min-h-11 rounded-md border px-3 py-2"
        />
      </div>

      {error !== null ? (
        <p role="alert" className="text-sm">
          {error}
        </p>
      ) : null}

      <button type="submit" disabled={disabled} className="min-h-11 rounded-md border px-4 py-2 font-medium">
        {submitting ? "Memeriksa..." : "Masuk"}
      </button>

      <p className="text-sm">
        <Link href="/dashboard">Lihat ringkasan tanpa masuk</Link>
      </p>
    </form>
  );
}
