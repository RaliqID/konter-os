import type { Metadata } from "next";
import { LoginForm } from "@/components/auth/login-form";

export const metadata: Metadata = {
  title: "Masuk - KONTER OS",
};

export default function LoginPage() {
  return (
    <main className="flex min-h-dvh items-center justify-center p-6">
      <section className="w-full max-w-sm" aria-labelledby="login-heading">
        <h1 id="login-heading" className="mb-2 text-xl font-semibold">
          Masuk ke KONTER OS
        </h1>
        <p className="mb-6 text-sm">Gunakan akun yang diberikan pemilik toko.</p>
        <LoginForm />
      </section>
    </main>
  );
}
