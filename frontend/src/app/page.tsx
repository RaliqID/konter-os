import {
  ArrowRight,
  BookOpenCheck,
  Calculator,
  CheckCircle2,
  ClipboardCheck,
  Layers,
  ScanBarcode,
  ShieldCheck,
  Smartphone,
  Store,
  Wrench,
  Zap,
} from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";

export const metadata: Metadata = {
  title: "KONTER OS · Sistem Operasional Kasir & Keuangan Konter HP",
  description:
    "POS cepat, pelacakan stok IMEI, transaksi produk digital pending-safe, dan buku besar double-entry dengan rekonsiliasi kas Rp0 selisih untuk konter HP.",
};

// Halaman ini membaca sesi di server, jadi memang tidak instan. Opt-out eksplisit
// supaya Next.js 16 tidak melaporkan 'instant navigation' sebagai error palsu.
export const instant = false;

const WORKFLOW_PREVIEW_STEPS = [
  {
    step: "01",
    label: "Scan SKU / IMEI Unit",
    detail: "Aksesoris atau unit HP terikat nomor seri",
    meta: "Stok -1 atomik",
  },
  {
    step: "02",
    label: "Proses Pulsa & Data",
    detail: "Status pending-safe cegah potong saldo ganda",
    meta: "Idempotent",
  },
  {
    step: "03",
    label: "Checkout Tunai / QRIS",
    detail: "Struk 58/80mm siap cetak atau kirim WhatsApp",
    meta: "< 10 detik",
  },
  {
    step: "04",
    label: "Jurnal Double-Entry",
    detail: "Kas, HPP, dan laba tercatat otomatis tanpa input ulang",
    meta: "Selisih Rp 0",
  },
] as const;

const WORKFLOW_THREE_STEPS = [
  {
    number: "01",
    title: "Daftar & Import Stok",
    description:
      "Buat akun toko dalam hitungan menit. Masukkan daftar SKU aksesoris, nomor IMEI unit HP, serta saldo awal deposit provider.",
    icon: Store,
  },
  {
    number: "02",
    title: "Kasir & Pulsa",
    description:
      "Layani penjualan aksesoris, unit HP, dan pengisian pulsa atau token dalam satu layar kasir. Status pending ditangani aman tanpa dobel potong.",
    icon: ScanBarcode,
  },
  {
    number: "03",
    title: "Shift & Laba Otomatis",
    description:
      "Tutup shift dengan hitung fisik laci kas. Setiap transaksi langsung memposting jurnal double-entry sehingga laporan laba bersih selalu akurat.",
    icon: Calculator,
  },
] as const;

const FEATURE_MODULES = [
  {
    title: "Kasir POS Cepat",
    description:
      "Pencarian SKU dan barcode instan, dukungan pembayaran tunai, transfer, maupun QRIS, serta format struk thermal 58mm/80mm dan PDF.",
    icon: Zap,
    tag: "Operasional",
  },
  {
    title: "Stok & Pelacakan IMEI",
    description:
      "Pantau jumlah stok aksesoris dan riwayat IMEI per unit HP. Cegah selisih barang dengan kartu stok yang tercatat setiap mutasi.",
    icon: Smartphone,
    tag: "Inventori",
  },
  {
    title: "Produk Digital Pending-Safe",
    description:
      "Transaksi pulsa, paket data, dan PPOB memiliki status pending yang jelas. Saldo deposit dan kas tidak pernah terpotong dua kali.",
    icon: ShieldCheck,
    tag: "Keamanan Saldo",
  },
  {
    title: "Servis & Garansi HP",
    description:
      "Catat tiket masuk servis, keluhan perangkat, estimasi biaya, hingga pemakaian suku cadang yang langsung terhubung ke stok toko.",
    icon: Wrench,
    tag: "Layanan",
  },
  {
    title: "Shift & Rekonsiliasi Kas",
    description:
      "Buka dan tutup shift kasir dengan pencatatan modal awal, kas masuk-keluar, dan verifikasi fisik laci hingga target selisih Rp 0.",
    icon: ClipboardCheck,
    tag: "Kontrol Kasir",
  },
  {
    title: "Buku Besar Double-Entry",
    description:
      "Setiap penjualan, pembelian stok, dan biaya operasional otomatis membentuk jurnal seimbang. Pantau neraca dan laba rugi tanpa akuntan.",
    icon: BookOpenCheck,
    tag: "Keuangan",
  },
] as const;

export default function HomePage() {
  return (
    <div className="min-h-dvh bg-surface-0 text-primary">
      {/* Navbar */}
      <header className="sticky top-0 z-30 border-b border-line-subtle bg-surface-1/95 backdrop-blur-xs">
        <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
          <Link
            href="/"
            className="flex shrink-0 items-center gap-2.5 rounded-sm focus-visible:outline-2 focus-visible:outline-focus"
          >
            <span className="flex h-9 w-9 items-center justify-center rounded-sm bg-brand text-on-brand">
              <Layers aria-hidden="true" size={18} strokeWidth={2} />
            </span>
            <span className="flex flex-col leading-none">
              <span className="font-mono text-sm font-semibold tracking-tight text-primary">
                KONTER OS
              </span>
              <span className="text-2xs text-muted-foreground">Operasional Konter HP</span>
            </span>
          </Link>

          <nav aria-label="Navigasi halaman utama" className="hidden items-center gap-6 md:flex">
            <a
              href="#alur-kerja"
              className="text-sm font-medium text-secondary transition-colors hover:text-primary"
            >
              Alur Kerja
            </a>
            <a
              href="#fitur"
              className="text-sm font-medium text-secondary transition-colors hover:text-primary"
            >
              Fitur Modul
            </a>
          </nav>

          <div className="flex shrink-0 items-center gap-2">
            <Link href="/login" className="btn-secondary px-3 text-xs sm:px-4 sm:text-sm">
              Masuk
            </Link>
            <Link href="/register" className="btn-primary px-3 text-xs sm:px-4 sm:text-sm">
              Daftar Toko
            </Link>
          </div>
        </div>
      </header>

      <main>
        {/* Hero Section */}
        <section className="border-b border-line-subtle bg-surface-1">
          <div className="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:px-6 sm:py-16 lg:grid-cols-12 lg:items-center lg:gap-12 lg:py-20">
            <div className="lg:col-span-7">
              <div className="chip mb-5 border-line-default bg-surface-selected text-brand">
                <CheckCircle2 aria-hidden="true" size={14} strokeWidth={2} />
                <span>Dirancang khusus konter HP, pulsa, &amp; servis</span>
              </div>

              <h1 className="text-3xl font-bold tracking-tight text-primary sm:text-4xl lg:text-[2.625rem] lg:leading-[1.15]">
                Kasir cepat, stok IMEI tertib, dan kas tutup shift selisih Rp 0.
              </h1>

              <p className="mt-4 max-w-2xl text-md leading-relaxed text-secondary">
                Satukan transaksi aksesoris, pengisian pulsa pending-safe, tiket servis HP, dan buku
                besar double-entry dalam satu sistem operasional yang rapi untuk 1–2 kasir maupun
                multi-cabang.
              </p>

              <div className="mt-7 flex flex-col gap-3 sm:flex-row sm:items-center">
                <Link href="/register" className="btn-primary w-full sm:w-auto">
                  <span>Daftar Toko Baru</span>
                  <ArrowRight aria-hidden="true" size={16} strokeWidth={2} />
                </Link>
                <Link href="/login" className="btn-secondary w-full sm:w-auto">
                  Masuk ke Akun Toko
                </Link>
              </div>

              <dl className="mt-8 grid grid-cols-2 gap-4 border-t border-line-subtle pt-6 sm:grid-cols-3">
                <div>
                  <dt className="text-xs text-muted-foreground">Target Rekonsiliasi</dt>
                  <dd className="tabular mt-1 font-mono text-lg font-semibold text-primary">
                    Rp 0 selisih
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Transaksi Digital</dt>
                  <dd className="tabular mt-1 font-mono text-lg font-semibold text-primary">
                    Pending-safe
                  </dd>
                </div>
                <div className="col-span-2 sm:col-span-1">
                  <dt className="text-xs text-muted-foreground">Standar Pembukuan</dt>
                  <dd className="tabular mt-1 font-mono text-lg font-semibold text-primary">
                    Double-entry
                  </dd>
                </div>
              </dl>
            </div>

            {/* Workflow Summary Card */}
            <div className="lg:col-span-5">
              <div className="card overflow-hidden border-line-default bg-surface-0 shadow-e2">
                <div className="flex items-center justify-between border-b border-line-subtle bg-surface-1 px-4 py-3">
                  <div>
                    <p className="font-mono text-xs font-medium text-brand">ALUR TRANSAKSI HARIAN</p>
                    <p className="text-xs text-muted-foreground">Ringkasan siklus kasir hingga jurnal</p>
                  </div>
                  <span className="rounded-xs bg-success-bg px-2 py-0.5 font-mono text-2xs font-medium text-success-fg">
                    SEIMBANG
                  </span>
                </div>

                <ol className="divide-y divide-line-subtle p-4">
                  {WORKFLOW_PREVIEW_STEPS.map((item) => (
                    <li key={item.step} className="flex items-start gap-3 py-3 first:pt-1 last:pb-1">
                      <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-sm border border-line-default bg-surface-1 font-mono text-xs font-semibold text-brand">
                        {item.step}
                      </span>
                      <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                          <p className="text-sm font-semibold text-primary">{item.label}</p>
                          <span className="rounded-xs border border-line-subtle bg-surface-1 px-1.5 py-0.5 font-mono text-2xs text-secondary">
                            {item.meta}
                          </span>
                        </div>
                        <p className="mt-0.5 text-xs text-muted-foreground">{item.detail}</p>
                      </div>
                    </li>
                  ))}
                </ol>

                <div className="flex items-center justify-between border-t border-line-subtle bg-surface-1 px-4 py-3 text-xs">
                  <span className="text-secondary">Audit Trail Append-Only</span>
                  <span className="tabular font-mono font-medium text-primary">
                    Debit = Kredit (100%)
                  </span>
                </div>
              </div>
            </div>
          </div>
        </section>

        {/* Seksi Alur Kerja */}
        <section id="alur-kerja" className="border-b border-line-subtle py-14 sm:py-16">
          <div className="mx-auto max-w-6xl px-4 sm:px-6">
            <div className="max-w-2xl">
              <p className="font-mono text-xs font-medium uppercase tracking-wider text-brand">
                Alur Kerja Konter
              </p>
              <h2 className="mt-2 text-2xl font-bold text-primary sm:text-3xl">
                Tiga langkah dari barang masuk hingga tutup shift
              </h2>
              <p className="mt-2 text-base text-secondary">
                Tidak perlu proses rumit. Kasir langsung bekerja di layar transaksi, sementara sistem
                menjaga konsistensi stok dan buku besar di belakang layar.
              </p>
            </div>

            <div className="mt-8 grid gap-5 md:grid-cols-3">
              {WORKFLOW_THREE_STEPS.map((step) => {
                const Icon = step.icon;
                return (
                  <article key={step.number} className="card flex flex-col justify-between p-5">
                    <div>
                      <div className="flex items-center justify-between">
                        <span className="flex h-10 w-10 items-center justify-center rounded-sm bg-surface-selected text-brand">
                          <Icon aria-hidden="true" size={20} strokeWidth={1.75} />
                        </span>
                        <span className="font-mono text-sm font-semibold text-muted-foreground">
                          LANGKAH {step.number}
                        </span>
                      </div>
                      <h3 className="mt-4 text-lg font-semibold text-primary">{step.title}</h3>
                      <p className="mt-2 text-sm leading-relaxed text-secondary">
                        {step.description}
                      </p>
                    </div>
                  </article>
                );
              })}
            </div>
          </div>
        </section>

        {/* Seksi Fitur */}
        <section id="fitur" className="py-14 sm:py-16">
          <div className="mx-auto max-w-6xl px-4 sm:px-6">
            <div className="max-w-2xl">
              <p className="font-mono text-xs font-medium uppercase tracking-wider text-brand">
                Modul Utama
              </p>
              <h2 className="mt-2 text-2xl font-bold text-primary sm:text-3xl">
                Enam modul inti operasional konter HP
              </h2>
              <p className="mt-2 text-base text-secondary">
                Semua fungsi penting konter terhubung satu sama lain tanpa pencatatan ulang di
                spreadsheet terpisah.
              </p>
            </div>

            <div className="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
              {FEATURE_MODULES.map((mod) => {
                const Icon = mod.icon;
                return (
                  <article key={mod.title} className="card flex flex-col p-5">
                    <div className="flex items-center justify-between gap-2">
                      <span className="flex h-10 w-10 items-center justify-center rounded-sm border border-line-subtle bg-surface-0 text-brand">
                        <Icon aria-hidden="true" size={20} strokeWidth={1.75} />
                      </span>
                      <span className="chip font-mono text-2xs">{mod.tag}</span>
                    </div>
                    <h3 className="mt-4 text-lg font-semibold text-primary">{mod.title}</h3>
                    <p className="mt-2 text-sm leading-relaxed text-secondary">{mod.description}</p>
                  </article>
                );
              })}
            </div>

            {/* Bottom CTA Banner */}
            <div className="card mt-12 flex flex-col items-start justify-between gap-6 border-line-default bg-surface-1 p-6 sm:flex-row sm:items-center sm:p-8">
              <div className="max-w-xl">
                <h2 className="text-xl font-bold text-primary sm:text-2xl">
                  Siap merapikan kas dan stok konter hari ini?
                </h2>
                <p className="mt-1.5 text-sm text-secondary">
                  Daftarkan toko Anda, buat cabang utama, dan mulai catat transaksi pertama dalam
                  hitungan menit.
                </p>
              </div>
              <div className="flex w-full flex-col gap-2.5 sm:w-auto sm:flex-row">
                <Link href="/register" className="btn-primary w-full sm:w-auto">
                  <span>Daftar Toko Gratis</span>
                  <ArrowRight aria-hidden="true" size={16} strokeWidth={2} />
                </Link>
                <Link href="/login" className="btn-secondary w-full sm:w-auto">
                  Masuk
                </Link>
              </div>
            </div>
          </div>
        </section>
      </main>

      {/* Footer */}
      <footer className="border-t border-line-subtle bg-surface-1 py-8">
        <div className="mx-auto flex max-w-6xl flex-col items-start justify-between gap-4 px-4 sm:flex-row sm:items-center sm:px-6">
          <div className="flex items-center gap-2.5">
            <span className="flex h-7 w-7 items-center justify-center rounded-xs bg-brand text-on-brand">
              <Layers aria-hidden="true" size={14} strokeWidth={2} />
            </span>
            <span className="font-mono text-xs font-semibold text-primary">KONTER OS</span>
            <span className="text-xs text-muted-foreground">· Sistem Operasional Konter HP</span>
          </div>

          <div className="flex flex-wrap items-center gap-5 text-xs text-secondary">
            <a href="#alur-kerja" className="hover:text-primary">
              Alur Kerja
            </a>
            <a href="#fitur" className="hover:text-primary">
              Fitur
            </a>
            <Link href="/login" className="hover:text-primary">
              Masuk
            </Link>
            <Link href="/register" className="hover:text-primary">
              Daftar Toko
            </Link>
          </div>
        </div>
      </footer>
    </div>
  );
}
