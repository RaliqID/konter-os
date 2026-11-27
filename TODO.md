# TODO — KONTER OS: Status Proyek & Task Board · update terakhir: 2026-11-26T08:15+07:00 oleh orchestrator

## Goal
Implementasi bertahap sistem operasional konter HP (Gate 3 — Vertical Slice: POS, inventory, piutang, shift, keuangan double-entry, struk) di `C:\Users\raso8\projects\konter-os` dengan integritas multi-tenant, zero float, append-only ledger, dan uji mekanis lolos exit 0.

## Task Board
| ID | Task | Owner Agent | Status | Bukti / Verifikasi |
|----|------|------------|--------|--------------------|
| Gate 1 | Kontrak, Review, Governance, SPEC, DB Design, Permissions | orchestrator + tim Gate 1 | ✅ Done | Commit `0a02414` + `0bf05fe` |
| Gate 2 | Fondasi: 54 tabel PG18, RLS FORCE 45 tabel, 14 trigger, CI, verify.ps1 exit 0 | orchestrator + tim Gate 2 | ✅ Done | Commit `002e3df` (11/11 PASS verify.ps1) |
| G3-1 | Model domain + tenant scope fail-closed | @backend-engineer | ✅ Done | `TenantScopeFailClosedTest` 7/7 passed |
| G3-2 | POST /api/v1/sales atomik + idempotency + jurnal double-entry | @backend-engineer | ✅ Done | Commit `58892cb`, `SalesFlowTest` 7/7 passed |
| G3-3 | Shift kasir: buka, tutup, rekonsiliasi selisih + SoD approver | @backend-engineer | ✅ Done | Commit `f45ffa1`, `ShiftFlowTest` 10/10 passed |
| G3-10 | Seeder akun owner idempoten tanpa tinker | @backend-engineer | ✅ Done | `OwnerAccountSeeder` passed |
| G3-4 | Piutang: pembayaran sebagian, aging, write-off, routes & feature test | @backend-engineer + @reviewer | 🔍 Review | `@reviewer` PASS statis (Pint, PHPStan 0 err, `aislop_scan` 97/100, `ReceivableFlowTest.php` 613 baris); menunggu eksekusi runtime PG18 saat Docker aktif |
| G3-5 | Void/refund berbasis reversal + window 15m & threshold D-019 | @backend-engineer | 🔄 Running | — |
| G3-11 | Perluas rumus expected_cash shift dengan pengeluaran kas | @backend-engineer | ⏳ Queued | Menunggu G3-5 selesai agar tidak bentrok `Modules/Sales` |
| G3-6 | Produk digital: master harga tier, pending state, margin | @backend-engineer | ⏳ Queued | — |
| G3-7 | POS UI: cart, bayar tunai/sebagian, struk, keyboard-first | @frontend-engineer | 🔄 Running | — |
| G3-8 | Import Excel produk + saldo awal | @fullstack-engineer | ⏳ Queued | — |
| G3-9 | PWA service worker: aset statis saja + purge saat logout | @frontend-engineer | ⏳ Queued | `sw.js` & `purge.ts` ada, perlu live browser test |
| Q-1 | Verifikasi DJP & JDIH: tarif PPN + UU PDP | @doc-writer | ⏳ Queued | Masih `[PERLU RISET]` |
| Q-2 | Pilot 14 hari di 1 konter nyata (dogfood Rp0) | Owner / QA | ⏳ Queued | Gate penutup |

## Blokir & Catatan Operasional
- **Docker Desktop**: Docker di mesin Windows ini memiliki perilaku idle timeout / sleep jika tidak ada aktivitas. Jika container `konter-postgres` / `konter-redis` mati, buka Docker Desktop dari shortcut Windows atau restart WSL dengan `wsl --shutdown` lalu start Docker Desktop.
- **Kondisi Kode Terkini**:
  - `Pint`: PASS (0 issue).
  - `PHPStan (Larastan)`: Level 6, PASS (0 error).
  - `Frontend`: 9 rute D-014 terpasang, `tsc --noEmit` PASS, `next build` PASS.
- **Pekerjaan Aktif**: Menyelesaikan modul Piutang (G3-4) — registrasi route di `routes/api.php` dan penulisan test `ReceivableFlowTest.php`.

## Ringkasan
Gate 1: ✅ Done · Gate 2: ✅ Done · Gate 3: 4/10 fitur selesai (G3-1, G3-2, G3-3, G3-10) · Lane aktif: G3-4 (Piutang)
