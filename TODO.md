# TODO — KONTER OS: Gate 2 Fondasi & Verifikasi · update terakhir: 2026-11-25T15:05+07:00 oleh orchestrator

## Goal
Menyelesaikan seluruh blocker P0 & P1 Gate 2 (`B-1..B-14`) di `C:\Users\raso8\projects\konter-os` hingga `scripts/verify.ps1` exit code 0 (nol FAIL, nol SKIP krusial), harness invariant PostgreSQL 18 hijau, shell frontend 8 rute D-014 ter-build bersih, dan restore drill terukur.

## Task Board
| ID | Task | Owner Agent | Status | Bukti / Verifikasi |
|----|------|------------|--------|--------------------|
| T0–T11b | Gate 1 Kontrak, Review, Governance, SPEC, DB Design, Permissions | orchestrator + tim Gate 1 | ✅ Done | Commit `0a02414` + `0bf05fe` (`docs/01_PRODUCT/spec.md`, `database-design.md`, `permissions.md`, `DECISION_LOG.md`) |
| B-15 | Commit baseline git | orchestrator | ✅ Done | `0a02414` (129 file), `0bf05fe` (`HANDOFF.md` + `plan.json`) |
| B-1..B-7, B-9 | Backend Gate 2: `.env` PG18/Redis, fix `sanctum.php` & Pint, pasang Larastan+Pest, migrasi 47 tabel, RLS FORCE, trigger balance & audit append-only, middleware tenant, `/api/v1/health`, seeder idempoten | @backend-engineer | 🔄 Running | — |
| B-8 | Harness invariant Pest di PG18 nyata (`INV-1,3,4,7,8,9`, `TenantIsolationTest`, `RlsBypassTest`) | @fixer | ⏳ Queued (setelah B-1..B-7) | — |
| B-14 | Frontend Gate 2: fix `tsconfig` BigInt TS2737, wire `AppShell` & 8 rute D-014, 4 state, `money.ts` test, SW statis aman + logout purge, 375px & anti-emoji | @frontend-engineer | 🔍 Review | `money.test.ts` 10/10 PASS, `tsc --noEmit` exit 0, `eslint` exit 0, `next build` exit 0 (8 rute D-014) |
| B-12..B-13 | Docs deployment & backup (`deployment-guide.md`, `backup-strategy.md`) | @doc-writer | ✅ Done (minor) | `@reviewer` PASS (`deployment-guide.md` + `backup-strategy.md`, `aislop_scan` 99/100, 0 emoji); minor note L194/L283 sedang dirapikan |
| B-10..B-11 | CI `.github/workflows/ci.yml`, `scripts/restore-drill.ps1`, perbaiki `--env-file` di `scripts/verify.ps1` | @devops -> @fixer | ♻️ Retry | `@reviewer` REJECT `ci.yml:162-176` (kurang `DB_APP_USERNAME`/`DB_APP_PASSWORD` untuk `pgsql_app`); di-dispatch ke `@fixer` |
| GATE-2-QA | Verifikasi independen: `scripts/verify.ps1` exit 0, `restore-drill.ps1` RTO terukur, audit `@reviewer` + `@security-reviewer` + `@qa-verifier` | @reviewer + @security-reviewer + @qa-verifier | ⏳ Queued (setelah lane implementasi) | — |
| B-16 | Gate 3 Vertical Slice: POS → stok → double-entry ledger → struk atomik + idempoten + shift/EOD | @backend-engineer + @frontend-engineer | ⏳ Queued (setelah Gate 2 hijau) | — |

## Blokir & Risiko
- Baseline `scripts/verify.ps1` saat mulai (2026-11-25 15:03): exit 1 (`PASS=3 SKIP=1 FAIL=6`) karena 4 file docs/CI/drill hilang, `sanctum.php:23` memuat `3000`, Pint `bootstrap/app.php`, `tsconfig` TS2737 di `money.ts`, dan `verify.ps1` line 367 memanggil `docker compose exec` tanpa fallback `--env-file`.
- Tarif PPN & kewajiban teknis UU PDP masih `[PERLU RISET]` (`KI-01`) — wajib cek DJP + JDIH sebelum modul pajak (Gate 3).
- Validasi pasar (D-004) & asumsi `A-1..A-9` masih terbuka; dilarang dikutip sebagai fakta.

## Ringkasan
Progress Gate 1 ✅ Done · Gate 2 aktif: 4 lane paralel berjalan (`@backend-engineer`, `@frontend-engineer`, `@doc-writer`, `@devops`) · Blocked: 0
