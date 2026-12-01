# TODO — KONTER OS: Status Proyek & Task Board · update terakhir: 2026-12-01T07:49+07:00 oleh orchestrator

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
| G3-4 | Piutang: pembayaran sebagian, aging, write-off, routes & feature test | @backend-engineer | ✅ Done | Commit `6c2d570`, `ReceivableFlowTest` passed |
| G3-5 | Void/refund berbasis reversal + window 15m & threshold D-019 | @backend-engineer | ✅ Done | Commit `6c2d570`, `VoidRefundFlowTest` passed |
| G3-7 | POS UI: cart, bayar tunai/sebagian, struk, keyboard-first | @frontend-engineer | ✅ Done | Commit `6c2d570`, Next.js build PASS (13/13 routes) |
| G3-11 | Perluas rumus expected_cash shift dengan refund/pengeluaran kas | @backend-engineer | ✅ Done | Commit `6c2d570`, `ShiftService.php:177` |
| G3-6 | Produk digital: master harga tier, pending state, callback, settlement | @backend-engineer | ✅ Done | `DigitalProductFlowTest` 9/9 passed + `MultiBranchJournalSequenceTest` passed (82/82 Pest, Pint & PHPStan 0 err) |
| G3-8 | Import Excel/CSV produk + saldo awal + UI katalog | @backend-engineer + @frontend-engineer | 🔄 Running | Frontend (`task-701`) running; Backend dispatch queued |
| G3-9 | PWA service worker: aset statis saja + purge saat logout | @qa-verifier | ⏳ Queued | `sw.js` & `purge.ts` siap, perlu live Playwright browser test |
| G3-12 | Uji paralel sejati: dua kasir menjual stok terakhir (race-condition) | @backend-engineer | 🔄 Running | Dispatch `ConcurrentStockRaceTest` |
| Q-1 | Verifikasi DJP & JDIH: tarif PPN + UU PDP | @doc-writer | ⏳ Queued | Masih `[PERLU RISET]` |
| Q-2 | Pilot 14 hari di 1 konter nyata (dogfood Rp0) | Owner / QA | ⏳ Queued | Gate penutup |

## Blokir & Catatan Operasional
- **Docker Desktop & PostgreSQL 18**: `konter-postgres` (port 5433) dan `konter-redis` (port 6390) aktif dan healthy.
- **Perbaikan Arsitektural Selesai**: `DocumentNumberService::nextSequence` kini menggunakan canonical branch per tenant sehingga multi-cabang tidak bertabrakan pada `journal_entries_tenant_id_entry_no_key`.
- **Kondisi Kode Terkini**:
  - `Pint`: PASS (0 issue).
  - `PHPStan (Larastan)`: Level 6, PASS (0 error).
  - `Pest`: 82/82 tests PASS (490 assertions).
  - `Frontend`: 13 rute Next.js terpasang, `tsc --noEmit` PASS, `next build` PASS.
- **Pekerjaan Aktif**: Implementasi G3-8 (Import Produk + Saldo Awal Backend & Frontend) dan G3-12 (Concurrent Stock Race Test).

## Ringkasan
Gate 1: ✅ Done · Gate 2: ✅ Done · Gate 3: 9/12 fitur selesai · Lane aktif: G3-8, G3-12
