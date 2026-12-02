import { ArrowLeft, Layers } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";

import { RegisterForm } from "@/components/auth/register-form";

export const metadata: Metadata = {
  title: "Daftar Toko Baru",
  description:
    "Buat akun toko KONTER OS baru lengkap dengan cabang utama untuk mulai menjalankan kasir, stok IMEI, dan buku besar.",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

export default function RegisterPage() {
  return (
    <main className="flex min-h-dvh flex-col items-center justify-center bg-surface-0 px-4 py-10 sm:px-6">
      <div className="w-full max-w-lg">
        <div className="mb-5">
          <Link
            href="/"
            className="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-secondary transition-colors hover:text-primary"
          >
            <ArrowLeft aria-hidden="true" size={16} strokeWidth={1.75} />
            <span>Kembali ke beranda</span>
          </Link>
        </div>

        <section
          className="card border-line-default bg-surface-1 p-6 shadow-e2 sm:p-8"
          aria-labelledby="register-heading"
        >
          <div className="mb-6 flex items-center gap-2.5">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-sm bg-brand text-on-brand">
              <Layers aria-hidden="true" size={18} strokeWidth={2} />
            </span>
            <div className="leading-tight">
              <p className="font-mono text-xs font-semibold tracking-tight text-brand">KONTER OS</p>
              <h1 id="register-heading" className="text-xl font-bold text-primary">
                Daftar toko baru
              </h1>
            </div>
          </div>

          <p className="mb-6 text-sm text-secondary">
            Siapkan profil toko dan akun pemilik. Cabang utama otomatis dibuat agar Anda bisa
            langsung membuka shift kasir.
          </p>

          <RegisterForm />

          <div className="mt-6 border-t border-line-subtle pt-5 text-center text-sm text-secondary">
            Sudah punya akun toko?{" "}
            <Link
              href="/login"
              className="font-medium text-brand underline-offset-4 hover:text-brand-strong hover:underline"
            >
              Masuk di sini
            </Link>
          </div>
        </section>
      </div>
    </main>
  );
}
