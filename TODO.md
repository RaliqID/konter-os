# TODO â€” KONTER OS: Gate 2 Fondasi & Verifikasi Â· update terakhir: 2026-11-25T15:05+07:00 oleh orchestrator

## Goal
Menyelesaikan seluruh blocker P0 & P1 Gate 2 (`B-1..B-14`) di `C:\Users\raso8\projects\konter-os` hingga `scripts/verify.ps1` exit code 0 (nol FAIL, nol SKIP krusial), harness invariant PostgreSQL 18 hijau, shell frontend 8 rute D-014 ter-build bersih, dan restore drill terukur.

## Task Board
| ID | Task | Owner Agent | Status | Bukti / Verifikasi |
|----|------|------------|--------|--------------------|
| T0â€“T11b | Gate 1 Kontrak, Review, Governance, SPEC, DB Design, Permissions | orchestrator + tim Gate 1 | âœ… Done | Commit `0a02414` + `0bf05fe` (`docs/01_PRODUCT/spec.md`, `database-design.md`, `permissions.md`, `DECISION_LOG.md`) |
| B-15 | Commit baseline git | orchestrator | âœ… Done | `0a02414` (129 file), `0bf05fe` (`HANDOFF.md` + `plan.json`) |
| B-1..B-7, B-9 | Backend Gate 2: `.env` PG18/Redis, fix `sanctum.php` & Pint, pasang Larastan+Pest, migrasi 47 tabel, RLS FORCE, trigger balance & audit append-only, middleware tenant, `/api/v1/health`, seeder idempoten | @backend-engineer | ðŸ”„ Running | â€” |
| B-8 | Harness invariant Pest di PG18 nyata (`INV-1,3,4,7,8,9`, `TenantIsolationTest`, `RlsBypassTest`) | @fixer | â³ Queued (setelah B-1..B-7) | â€” |
| B-14 | Frontend Gate 2: fix `tsconfig` BigInt TS2737, wire `AppShell` & 8 rute D-014, 4 state, `money.ts` test, SW statis aman + logout purge, 375px & anti-emoji | @frontend-engineer | ðŸ” Review | `money.test.ts` 10/10 PASS, `tsc --noEmit` exit 0, `eslint` exit 0, `next build` exit 0 (8 rute D-014) |
| B-12..B-13 | Docs deployment & backup (`deployment-guide.md`, `backup-strategy.md`) | @doc-writer | âœ… Done (minor) | `@reviewer` PASS (`deployment-guide.md` + `backup-strategy.md`, `aislop_scan` 99/100, 0 emoji); minor note L194/L283 sedang dirapikan |
| B-10..B-11 | CI `.github/workflows/ci.yml`, `scripts/restore-drill.ps1`, perbaiki `--env-file` di `scripts/verify.ps1` | @devops -> @fixer | â™»ï¸ Retry | `@reviewer` REJECT `ci.yml:162-176` (kurang `DB_APP_USERNAME`/`DB_APP_PASSWORD` untuk `pgsql_app`); di-dispatch ke `@fixer` |
| GATE-2-QA | Verifikasi independen: `scripts/verify.ps1` exit 0, `restore-drill.ps1` RTO terukur, audit `@reviewer` + `@security-reviewer` + `@qa-verifier` | @reviewer + @security-reviewer + @qa-verifier | â³ Queued (setelah lane implementasi) | â€” |
| B-16 | Gate 3 Vertical Slice: POS â†’ stok â†’ double-entry ledger â†’ struk atomik + idempoten + shift/EOD | @backend-engineer + @frontend-engineer | â³ Queued (setelah Gate 2 hijau) | â€” |

## Blokir & Risiko
- Baseline `scripts/verify.ps1` saat mulai (2026-11-25 15:03): exit 1 (`PASS=3 SKIP=1 FAIL=6`) karena 4 file docs/CI/drill hilang, `sanctum.php:23` memuat `3000`, Pint `bootstrap/app.php`, `tsconfig` TS2737 di `money.ts`, dan `verify.ps1` line 367 memanggil `docker compose exec` tanpa fallback `--env-file`.
- Tarif PPN & kewajiban teknis UU PDP masih `[PERLU RISET]` (`KI-01`) â€” wajib cek DJP + JDIH sebelum modul pajak (Gate 3).
- Validasi pasar (D-004) & asumsi `A-1..A-9` masih terbuka; dilarang dikutip sebagai fakta.

## Status akhir sesi (2026-11-25, Orchestrator)

Terukur dengan perintah nyata, bukan dari laporan lane:

| Item | Hasil |
|---|---|
| `scripts/verify.ps1` | **exit 0** — PASS=11 SKIP=0 FAIL=0 |
| `php artisan test` (Pest) | **8/8 passed**, 35 assertions |
| Tabel di `public` | **54** |
| Tabel dengan `FORCE ROW LEVEL SECURITY` | **45** (9 pengecualian by design: tenants, permissions, cache/jobs/migrations) |
| Trigger | **14** (jurnal balance DEFERRABLE, append-only, period lock) |
| Seeder | accounts=25, roles=4, permissions=43, tenants=1 |
| INV-1 (jurnal tak balance) | **terbukti**: COMMIT gagal `unbalanced: debit=1000.00 credit=900.00`, tanpa jejak |
| Redis | `requirepass` aktif, protected-mode tetap `yes`, healthy |
| Frontend | 9 route, `tsc --noEmit` + `next build` PASS |
| Commit | `002e3df` (Gate 2) |

**Gate 2: SELESAI.** Gate 3 (vertical slice POS -> stok -> double-entry ledger -> struk) **belum dimulai**.
Sisa pekerjaan terurut: `HANDOFF.md` 3a (N-1..N-9) dan `plan.json`.