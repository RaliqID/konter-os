# KONTER OS

Sistem operasional konter HP berbasis SaaS multi-tenant: Landing Page, Registrasi Toko Otomatis, Kasir POS, Stok & Import CSV/XLSX, Produk Digital, Piutang, Pembukuan Double-Entry, dan Laporan Harian.

## Fitur Utama

- **Alur SaaS Utuh**: Landing page (`/`), daftar toko & akun owner baru (`/register` dengan provisioning tenant, cabang utama, register kas, dan 27 akun COA otomatis), masuk SPA cookie Sanctum (`/login`), dan workspace terproteksi sesi.
- **Kasir POS (`/pos`)**: Scan barcode/SKU cepat, dukungan pembayaran tunai & piutang sebagian, tahan keranjang (parkir), cetak struk thermal 58mm/80mm, serta manajemen buka/tutup shift dengan rekonsiliasi kas.
- **Katalog, Stok, & Saldo Awal (`/products`)**: Import massal `.csv`/`.xlsx` dengan validasi baris per baris, mode pembaruan harga modal khusus owner, serta posting Saldo Awal kas/piutang/stok dengan jurnal penyeimbang ke `3900 Selisih Saldo Awal`.
- **Transaksi & Produk Digital (`/transactions`)**: Riwayat penjualan, void/reversal berjenjang berbasis baris balik baru (append-only), serta transaksi produk digital (pulsa/paket data) berstatus `pending` yang aman sebelum settlement.
- **Pelanggan & Piutang (`/customers`)**: Direktori pelanggan dengan enkripsi nomor HP (`phone_enc` + masking PII berbasis peran), pemantauan aging piutang, pelunasan bertahap, dan write-off khusus owner.
- **Keuangan Double-Entry & Laporan (`/finance`, `/reports`)**: Register kas & saldo COA real-time, pencatatan pengeluaran operasional, buku jurnal double-entry seimbang (`SUM(debit) = SUM(credit)`), dan laporan harian per tanggal bisnis.
- **Pengaturan Toko & Tim (`/settings`)**: Manajemen profil konter, jam cut-off tanggal bisnis, dan penambahan akun staf/kasir/manager oleh owner.

## Arsitektur & Integritas Teknis

- **Backend**: Laravel + PHP 8.3 (Modular Monolith: `Identity`, `Catalog`, `Sales`, `Customers`, `Digital`, `Finance`, `Governance`).
- **Frontend**: Next.js 16 (App Router, Turbopack) + React 19 + TypeScript + Tailwind CSS 4.
- **Database**: PostgreSQL 18 dengan `FORCE ROW LEVEL SECURITY` di tabel multi-tenant, `uuidv7()`, `numeric(19,2)` / `numeric(19,4)` / `numeric(18,3)` (zero floating point untuk uang), serta trigger append-only pada `journal_entries`, `journal_lines`, `stock_movements`, dan `audit_logs`.
- **Cache & Session**: Redis 7 (`requirepass` + AOF) + Sanctum Stateful SPA Cookie & CSRF + Service Worker PWA statis-only (purge CacheStorage & IndexedDB saat logout).

## Cara Menjalankan (Windows Double-Click Launcher)

Cukup **double-click** berkas:

```text
start-konter-os.bat
```

Skrip `start-konter-os.bat` (memanggil `scripts/start-dev.ps1`) secara otomatis:
1. Memeriksa perkakas sistem (`php`, `composer`, `node`, `npm`, `docker`) dan menyalakan Docker Desktop bila belum aktif.
2. Menyiapkan `infrastructure/.env` & `backend/.env` dari template dan menghasilkan `APP_KEY` bila masih kosong.
3. Menjalankan kontainer PostgreSQL 18 dan Redis 7 hingga status `healthy`.
4. Memasang dependensi (`composer install` / `npm install`) bila belum tersedia, lalu menjalankan `php artisan migrate --force` dan `php artisan db:seed --force`.
5. Mendeteksi port bebas secara otomatis (mulai `4242` untuk backend & `4243` untuk frontend tanpa bentrok port), menyalakan Laravel + Next.js, dan membuka halaman aplikasi di browser.

## Akun Demo (untuk mencoba semua fitur)

Ingin langsung mengecek fungsi tanpa input data manual? Jalankan launcher dengan data demo:

```powershell
powershell -ExecutionPolicy Bypass -File scripts\start-dev.ps1 -WithDemo
```

Akun siap pakai (owner / manager / kasir / staff), rincian data demo, dan skenario uji:
**[`docs/08_AKUN_DEMO/README.md`](docs/08_AKUN_DEMO/README.md)** ·
**[rincian isi data](docs/08_AKUN_DEMO/DATA-DEMO.md)**.

> Data demo memakai tenant terpisah (`Konter Demo`) dan seeder menolak berjalan saat
> `APP_ENV=production`. Jangan pakai kredensial demo pada deployment nyata.

## Gerbang Verifikasi Mekanis

Untuk memverifikasi keseluruhan integritas (keberadaan berkas wajib, Docker Compose, pemindaian port, Pint, PHPStan Level 6, Pest Test Suite, TypeScript, ESLint, Next.js build, migrasi naik & turun):

```powershell
powershell -ExecutionPolicy Bypass -File scripts\verify.ps1
```

## Rujukan Dokumentasi

| Kebutuhan | Berkas |
|---|---|
| Keputusan arsitektural & asumsi | `DECISION_LOG.md` |
| Papan status tugas | `TODO.md` |
| Spesifikasi produk & acceptance criteria | `docs/01_PRODUCT/spec.md` |
| Desain basis data & COA | `docs/02_SYSTEM_DESIGN/database-design.md` |
| Matriks peran & izin | `docs/02_SYSTEM_DESIGN/permissions.md` |
| Aturan rekayasa lokal | `AGENTS.md` |
| Akun demo | `docs/08_AKUN_DEMO/README.md` |
| Isi data demo & saldo akun | `docs/08_AKUN_DEMO/DATA-DEMO.md` |
| Panduan deployment & backup | `docs/06_DEPLOYMENT/deployment-guide.md` · `docs/06_DEPLOYMENT/backup-strategy.md` |
