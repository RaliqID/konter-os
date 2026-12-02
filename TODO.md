# TODO — KONTER OS: Status Proyek & Task Board · update terakhir: 2026-12-02 oleh orchestrator

## Goal
KONTER OS jalan end-to-end sebagai aplikasi operasional konter HP: landing/daftar/login,
POS, katalog & stok, transaksi, pelanggan & piutang, keuangan double-entry, laporan,
pengaturan; semuanya terhubung PostgreSQL 18 dengan RLS; lolos `scripts/verify.ps1` (exit 0),
QA browser hijau, dan data demo siap pakai.

## Task Board

| ID | Task | Owner | Status | Bukti / Verifikasi |
|----|------|-------|--------|--------------------|
| Gate 1–2 | Kontrak + fondasi PG18 (54 tabel, RLS FORCE, trigger append-only) | tim Gate 1–2 | ✅ Done | commit `002e3df`; `verify.ps1` 11/11 |
| G3-1..G3-8 | Vertical slice: POS, shift, piutang, void, digital, import, saldo awal | backend + frontend | ✅ Done | Pest 102/102 |
| G3-10..G3-12 | Seeder owner, pengeluaran kas ↔ shift, uji stok konkuren | backend | ✅ Done | `ShiftFlowTest`, `ConcurrentStockRaceTest` |
| FIX-1 | Token tema lengkap (kontras tombol/kartu/badge) | frontend | ✅ Done | `globals.css`; screenshot QA |
| FIX-2 | PaymentRouting: uang masuk ikut metode bayar | backend | ✅ Done | `SalesFlowTest::test_qris_payment_lands_in_ewallet_account_not_till` |
| FIX-3 | Cicilan piutang tunai terikat shift | backend | ✅ Done | migrasi + `ShiftFlowTest::test_cash_receivable_payment_counts_toward_shift_expected_cash` |
| FIX-4 | `JournalPoster::post()` atomik | backend | ✅ Done | seeder demo tanpa error trigger DEFERRED |
| FIX-5 | Satu laci satu shift terbuka | backend | ✅ Done | `uq_cash_shifts_one_open_per_cash_account` |
| UI-1 | Halaman panjang diringkas (COA 8/27, jurnal 6 entri) | frontend | ✅ Done | `artifacts/qa/desktop-finance.png` |
| DEMO-1 | Data demo + akun siap pakai + dokumen | backend | ✅ Done | `docs/04_DEVELOPMENT/DEMO-ACCOUNTS.md`; 4/4 akun login 200 |
| QA-1 | Harness QA browser (Playwright) | QA | ✅ Done | `scripts/qa-e2e.mjs` — 19/19 PASS |
| G3-9b | Ikon PWA PNG 192/512 | frontend | ⏳ Queued | manifest belum memuat PNG; SW/purge sudah terbukti |
| Q-1 | Verifikasi DJP (PPN) & JDIH (UU PDP) | manusia | ⛔ Blocked | butuh sumber primer |
| Q-2 | Pilot 14 hari di konter nyata | manusia | ⛔ Blocked | kriteria sukses produk |

## Perintah verifikasi

```powershell
powershell -ExecutionPolicy Bypass -File scripts\start-dev.ps1 -WithDemo   # jalankan + data demo
powershell -ExecutionPolicy Bypass -File scripts\verify.ps1                # gerbang mekanis (exit 0)
powershell -ExecutionPolicy Bypass -File scripts\verify-demo-accounts.ps1  # login akun demo via HTTP
node scripts\qa-e2e.mjs --base=http://127.0.0.1:4244 --email=owner@demo.konter.local --password="KonterDemo#2026"
```

## Ringkasan
Selesai: 42 item terverifikasi · Sisa: 3 (1 pekerjaan kecil + 2 wajib manusia) ·
Baseline: Pest 102/102 · verify.ps1 exit 0 (PASS 11) · QA browser 19/19.
