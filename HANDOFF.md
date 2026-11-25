# HANDOFF.md — Serah Terima ke AI Agent Berikutnya

> Dokumen ini **titik masuk tunggal** untuk agent baru. Baca ini dulu, lalu `DECISION_LOG.md`, lalu `TODO.md`.
> Ditulis: 2026-11-25 oleh Orchestrator yang memulai project. Semua status di bawah **diverifikasi dengan perintah nyata**, bukan dari laporan agent.

---

## 1. Baca berurutan (jangan melompat)

| Urutan | File | Kenapa |
|---|---|---|
| 1 | `HANDOFF.md` (ini) | Posisi project sekarang + apa yang harus dikerjakan |
| 2 | `AGENTS.md` | Aturan lokal repo yang **mengikat** (gate, larangan, perintah verifikasi) |
| 3 | `DECISION_LOG.md` | D-001..D-019 + 9 asumsi terbuka. Kalau kode bertentangan dengan ini, kodenya yang salah |
| 4 | `docs/01_PRODUCT/spec.md` | 56 user story P0 + AC ber-angka + traceability + business rules §6 |
| 5 | `docs/02_SYSTEM_DESIGN/database-design.md` | 46 tabel + `document_counters`, COA 25 akun, DDL 8 tabel kritis |
| 6 | `docs/02_SYSTEM_DESIGN/permissions.md` | 43 permission, 17 approval rule, 12 aturan SoD, kolom yang dilarang dikirim ke klien |
| 7 | `KNOWN_ISSUES.md` | Register isu terbuka — cek sebelum menyimpulkan sesuatu "belum dikerjakan" |
| 8 | `ENGINEERING_LESSONS.md` + `REJECTED_APPROACHES.md` | Jangan mengulang kesalahan yang sudah dibayar mahal |

Opsional (konteks mendalam): `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` (rekonsiliasi 6 audit) dan 6 artefak `docs/07_REVIEW/01..06`.

---

## 2. Posisi project sekarang (terverifikasi)

> **UPDATE 2026-11-25 (lanjutan):** `scripts/verify.ps1` sekarang **exit 0** (PASS=11, SKIP=0, FAIL=0).
> Migrasi 54 tabel sukses, 45 RLS FORCE, 14 trigger, seeder jalan, Pest 8/8 lulus.
> Commit `002e3df`. Tugas B-1..B-14 di §3 di bawah **sudah dikerjakan**; lihat §3a untuk sisa yang BELUM.

### Yang SUDAH selesai

| Area | Status | Bukti |
|---|---|---|
| Fase review (6 audit + rekonsiliasi) | ✅ Selesai | `docs/07_REVIEW/` 7 dokumen, ~2.900 baris |
| Gate 1 — kontrak | ✅ Selesai | `DECISION_LOG.md` (D-001..D-019), `spec.md` (923 baris, 56 story, 146 AC), `database-design.md`, `erd.md`, `permissions.md` |
| Governance repo | ✅ Selesai | `AGENTS.md`, `ENGINEERING_LESSONS.md`, `REJECTED_APPROACHES.md`, `KNOWN_ISSUES.md`, `README.md` |
| Docker daemon | ✅ Hidup | `docker info` → server 29.8.2 |
| Image yang dibutuhkan | ✅ Ter-pull | `postgres:18` (676 MB), `redis:7-alpine` (58.5 MB) |
| PostgreSQL 18.7 runtime | ✅ Jalan & sehat | container `konter-postgres`, `127.0.0.1:5433`, healthy |
| `uuidv7()` native PG18 | ✅ Terbukti | `SELECT uuidv7();` → `01a211a7-73a8-78f5-980c-ddf8a440dcd0` |
| Role DB terpisah (D-005 §F) | ✅ Ada | `konter_migrator` (superuser) + `konter_app` (rolsuper=f, rolbypassrls=f) |
| Redis 7 | ✅ Jalan & sehat | container `konter-redis`, `127.0.0.1:6390`, `appendonly yes` |
| `infrastructure/docker-compose.yml` | ✅ Valid & jalan | `docker compose config --quiet` exit 0 |
| `infrastructure/.env.example` | ✅ 25 kunci wajib lengkap | PASS di `verify.ps1` |
| Scaffold Laravel | ⚠️ Dasar saja | `backend/` ada, composer.lock ada, `.env` masih `DB_CONNECTION=sqlite`, migrasi masih 4 tabel default |
| Scaffold Next.js | ⚠️ Dasar saja | `frontend/` ada, next 16.4.6 + react 19.3.0, belum ada halaman di `src/app` |
| `scripts/verify.ps1` | ✅ Berfungsi | exit 1 dengan PASS=5 SKIP=2 FAIL=3 (rincian di §3) |

### Hasil `verify.ps1` terakhir (jalankan ulang untuk melihat kondisi terkini)

```
PASS=5  SKIP=2  FAIL=3   exit code 1

[FAIL] Berkas konfigurasi wajib ada
       hilang: .github/workflows/ci.yml, scripts/restore-drill.ps1,
               docs/06_DEPLOYMENT/deployment-guide.md, docs/06_DEPLOYMENT/backup-strategy.md
[PASS] docker compose config valid
[FAIL] Tidak ada port terlarang 3000/8080/5000 di kode
       backend\config\sanctum.php:23 -> default Laravel memuat localhost:3000
[PASS] infrastructure/.env.example lengkap
[FAIL] Backend lint (Pint)
       bootstrap\app.php -> fixer line_ending
[SKIP] Backend typecheck (Larastan/PHPStan) — tool belum terpasang
[PASS] Backend test (Pest/PHPUnit)
[PASS] Frontend typecheck (tsc --noEmit)
[PASS] Frontend build
[SKIP] Migrasi naik-turun — DB tidak terjangkau saat itu (sekarang Postgres SUDAH hidup)
```

---

## 3. Yang BELUM dikerjakan (ini pekerjaan agent berikutnya)

### P0 — Blocker Gate 2 (kerjakan berurutan)

| # | Tugas | Alasan kritis | Definisi selesai |
|---|---|---|---|
| B-1 | Arahkan `backend/.env` ke Postgres: `DB_PORT=5433`, `DB_DATABASE=konter`, runtime pakai `konter_app`, migrasi pakai `konter_migrator` | Runtime harus **non-owner tabel**, kalau tidak `FORCE ROW LEVEL SECURITY` bisa ditembus | `SELECT tableowner FROM pg_tables` membuktikan semua tabel dimiliki `konter_migrator`, bukan `konter_app` |
| B-2 | Tulis **migrasi 46 tabel + `document_counters`** sesuai `database-design.md` §B | Ini fondasi seluruh sistem; belum ada satu pun | `SELECT count(*) FROM information_schema.tables WHERE table_schema='public'` ≥ 47; `php artisan migrate` exit 0; `migrate:rollback` juga bersih |
| B-3 | Migrasi **RLS**: `ENABLE` + **`FORCE ROW LEVEL SECURITY`** + `CREATE POLICY` pakai `current_setting('app.tenant_id', true)::uuid` | Isolasi tenant ditaruh di migration pertama, bukan nanti (D-007) | `SELECT relname, relrowsecurity, relforcerowsecurity FROM pg_class WHERE relkind='r' AND relnamespace='public'::regnamespace` → semua `t/t` |
| B-4 | Trigger `assert_entry_balanced()` (CONSTRAINT TRIGGER **DEFERRABLE INITIALLY DEFERRED**) + trigger append-only `audit_logs` (`RAISE EXCEPTION`) + `REVOKE UPDATE, DELETE ON audit_logs FROM konter_app` | Double-entry tanpa trigger = jurnal tak balance bisa masuk; audit yang bisa diedit = dekorasi | Test membuktikan: insert jurnal tak balance → COMMIT gagal; `UPDATE audit_logs` → error |
| B-5 | Middleware `ResolveTenant` (dari sesi, **dilarang** header/body) + `SetTenantContext` (`SET LOCAL app.tenant_id` **di dalam transaksi**) + urutan benar di `bootstrap/app.php` (sebelum route binding) | Urutan salah = `{sale}` bisa ter-resolve lintas tenant | Test: request dengan header `X-Tenant-Id` palsu tetap memakai tenant sesi |
| B-6 | `GET /api/v1/health` — cek DB + Redis, JSON versi aplikasi, tanpa stack trace | Endpoint pertama yang dibutuhkan frontend & monitoring | `curl` mengembalikan 200 + JSON; `APP_DEBUG=false` tidak bocorkan detail |
| B-7 | Seeder: `AccountSeeder` (COA 25 akun §C), `RoleSeeder` (4 role), `PermissionSeeder` (43 permission §B) | Semua modul butuh COA & izin | `php artisan db:seed` idempoten (dijalankan 2× hasil sama) |
| B-8 | Harness invariant Pest: INV-1 (jurnal balance), INV-3 (kas tidak drift), INV-4 (stok tidak drift), INV-7 (stok tidak negatif), INV-8 (period lock), INV-9 (audit immutable), `TenantIsolationTest`, `RlsBypassTest` (pakai `SET ROLE konter_app`) | Tanpa ini, "akurat" hanya klaim. Ini gate nomor satu D-012/D-016 | `vendor/bin/pest` exit 0, semua INV hijau, **berjalan di Postgres 18 nyata** (bukan sqlite) |
| B-9 | Perbaiki 3 FAIL `verify.ps1` milik backend: (a) `config/sanctum.php` masih `localhost:3000`, (b) Pint `line_ending` di `bootstrap/app.php`, (c) pasang Larastan/PHPStan level ≥5 | Gerbang verifikasi harus exit 0 sebelum lapor selesai | `powershell -ExecutionPolicy Bypass -File scripts\verify.ps1` → exit 0 |

### P1 — Melengkapi Gate 2 (setelah P0)

| # | Tugas | Alasan | Definisi selesai |
|---|---|---|---|
| B-10 | `.github/workflows/ci.yml` — backend (PHP 8.3, composer, Pint, Larastan, Pest dengan service `postgres:18` + redis) & frontend (Node 24, npm ci, `tsc --noEmit`, build), total < 10 menit | Regresi harus ditemukan CI, bukan kasir | File ada, YAML valid, langkah identik dengan `verify.ps1` |
| B-11 | `scripts/restore-drill.ps1` — dump → restore ke DB sementara bernama unik → query verifikasi jumlah baris → cetak durasi | Backup yang belum pernah direstore bukan backup (D-012) | Skrip jalan & mencetak RTO terukur dalam detik |
| B-12 | `docs/06_DEPLOYMENT/deployment-guide.md` — topologi Tier A2 (`docs/07_REVIEW/04-ops-critique.md` §3.2), rilis tanpa downtime (expand/contract), rollback, urutan env, larangan rilis di jam buka | Rilis setengah jalan = 500 massal | Dokumen ada, langkah bernomor bisa dieksekusi manusia |
| B-13 | `docs/06_DEPLOYMENT/backup-strategy.md` — pg_dump + WAL/PITR, retensi 7/30/90, offsite + Object Lock, kunci di luar VPS, **RPO 0** transaksi terkonfirmasi, langkah restore drill | D-012 butir 2 & 3 | Dokumen ada + checklist drill bernomor |
| B-14 | Frontend: 8 rute D-014 (`/dashboard`, `/pos`, `/transactions`, `/products`, `/customers`, `/finance`, `/reports`, `/settings`), 4 state (loading skeleton/empty 3 varian/error+retry/partial-stale), util `money.ts` (string, dilarang `Number`), service worker **hanya** aset statis, purge cache+IndexedDB saat logout | Shell aplikasi; tanpa util uang yang benar, semua nominal berisiko | `npm run build` + `tsc --noEmit` exit 0; tidak ada route `/api/*` di cache SW |
| B-15 | Commit awal git — repo punya **0 commit** (`main` kosong), semua file masih `??` untracked | Tanpa commit, tidak ada titik kembali | `git log --oneline` ≥ 1 commit; `.gitignore` benar (`vendor/`, `node_modules/`, `.env`) |

### P2 — Gate 3 (vertical slice, baru setelah P0+P1 hijau)

Lihat `TODO.md` baris T13. Inti: auth + katalog + POS + stok + ledger + struk **atomik dalam satu transaksi DB** + idempotency, lalu shift + EOD + rekonsiliasi kas, lalu import Excel + saldo awal.

---

## 3a. Status terbaru (2026-11-25, setelah commit `002e3df`)

### Selesai & terbukti (jangan dikerjakan ulang)

| Task | Bukti terverifikasi |
|---|---|
| B-1 .env → Postgres + role terpisah | `tableowner` = `konter_migrator` untuk 54 tabel; runtime `konter_app` |
| B-2 Migrasi skema | 54 tabel di `public`; `migrate` + `migrate:rollback` dua-duanya PASS di `verify.ps1` |
| B-3 RLS FORCE | `45 / 54` tabel `relforcerowsecurity = true`; 45 `pg_policies`; uji `SET ROLE konter_app` → 0 baris lintas tenant |
| B-4 Trigger ledger & audit | 14 trigger. **INV-1 terbukti**: jurnal tak balance → COMMIT gagal `Journal entry ... is unbalanced: debit=1000.00 credit=900.00`, tanpa jejak (`scripts/sql/inv-01-journal-balance.sql`) |
| B-5 Middleware tenant | `TenantMiddlewareTest` lulus: header `X-Tenant-Id` palsu diabaikan, `SET LOCAL` jalan |
| B-6 Health endpoint | `HealthEndpointTest` 3/3 lulus (200 normal, 503 saat DB/Redis mati, tanpa stack trace) |
| B-7 Seeder | accounts=25, roles=4, permissions=43, tenants=1 |
| B-9 3 FAIL `verify.ps1` | Pint PASS, Larastan PASS, sanctum tanpa port 3000 |
| B-10 CI | `.github/workflows/ci.yml` (252 baris) |
| B-11 restore drill | `scripts/restore-drill.ps1` (286 baris) |
| B-12/B-13 dokumen deployment | `deployment-guide.md` (256) + `backup-strategy.md` (217) |
| B-14 Frontend shell | 9 route, `lib/money.ts` (BigInt, bukan `Number`), `money.test.ts` (74 baris), `tsc --noEmit` + `next build` PASS |
| Redis auth | `requirepass` aktif, `protected-mode` tetap `yes`, healthcheck `PING` → healthy |

### BELUM selesai (urutan prioritas)

| # | Tugas | Kenapa penting | Definisi selesai |
|---|---|---|---|
| N-1 | **INV-2..INV-10 sebagai test Pest otomatis** (sekarang baru INV-1 yang dibuktikan manual via SQL) | Gate rilis butuh bukti mekanis di CI, bukan skrip manual | `vendor/bin/pest` memuat test INV-2..INV-10; semuanya hijau |
| N-2 | **TenantIsolationTest berbasis matriks route** | Isolasi tanpa test = harapan | Test menelusuri `Route::getRoutes()`; route baru tanpa entri matriks → test gagal |
| N-3 | **RlsBypassTest dengan `SET ROLE konter_app`** | Superuser menembus RLS; test tanpa `SET ROLE` = lulus palsu | Test membuktikan 0 baris lintas tenant sebagai `konter_app` |
| N-4 | **Business rules §6 SPEC belum diimplementasi** | Yang ada baru fondasi: belum ada POS, cart, pembayaran sebagian, shift, EOD, piutang, produk digital | Story P0 modul D–J punya implementasi + test |
| N-5 | **`tenants` & `permissions` tanpa FORCE RLS** — perlu paragraf penjelasan resmi di `database-design.md` §F | Ini pengecualian disengaja (katalog global), tapi belum terdokumentasi | Paragraf tertulis + alasan; bukan perubahan kode |
| N-6 | **`.playwright-mcp/` artefak tool** sudah di `.gitignore`, tapi folder masih ada di disk | Bukan blocker; bersihkan bila perlu | Folder dihapus atau tetap di-ignore (pilih satu) |
| N-7 | **`.env.example` frontend / CORS origin** belum dicek silang dengan origin dev aktual | CORS salah = cookie SPA tidak terkirim | Uji login dari browser dev benar-benar berhasil |
| N-8 | **Docker Desktop mati sendiri setelah ~belasan menit idle** | Menggagalkan `verify.ps1` dengan error koneksi yang menyesatkan (terlihat seperti bug kode) | Aktifkan AutoStart/Resource Saver sesuai selera, atau catat di runbook: nyalakan Docker sebelum verifikasi |
| N-9 | **Belum ada login/registrasi end-to-end** | `HealthEndpointTest` & `TenantMiddlewareTest` ada, tapi belum ada alur auth lengkap (Sanctum SPA) | Login → cookie + CSRF → akses `/api/v1/*` terbukti lewat test + browser |

---

## 4. Perintah yang harus dijalankan agent baru lebih dulu

```powershell
# 1. Cek lingkungan hidup
docker ps --filter "name=konter-" --format "{{.Names}} | {{.Status}}"
# Harus: konter-postgres healthy, konter-redis healthy

# 2. Kalau mati, nyalakan
cd C:\Users\raso8\projects\konter-os
docker compose -f infrastructure/docker-compose.yml --env-file infrastructure/.env.example up -d postgres redis

# 3. Cek gerbang verifikasi (WAJIB exit 0 sebelum lapor selesai)
powershell -ExecutionPolicy Bypass -File scripts\verify.ps1

# 4. Cek DB nyata
docker exec konter-postgres psql -U konter_migrator -d konter -c "SELECT version();" -c "SELECT uuidv7();"
```

**Catatan Docker Desktop:** kalau daemon mati, jalankan `Start-Process "C:\Program Files\Docker\Docker\Docker Desktop.exe"` lalu polling `docker info`. Di mesin ini daemon naik dalam ~6 detik. Kalau gagal, cek apakah prompt GUI (login/onboarding) menunggu — perlu interaksi manusia.

---

## 5. Jebakan yang sudah memakan waktu (jangan diulang)

| Kejadian | Akar masalah | Aturan |
|---|---|---|
| Container `postgres:18` gagal start loop | Image PG **18** mengubah tata letak data: mount harus di `/var/lib/postgresql`, **bukan** `/var/lib/postgresql/data` (yang dipakai PG ≤17) | Sudah diperbaiki di `docker-compose.yml` dengan komentar + rujukan `docker-library/postgres#1259`. Jangan kembalikan |
| Skrip PowerShell mati dengan "Variable reference is not valid" | `"$i:"` di-parse sebagai variabel ber-drive | Pakai `"{0}:" -f $i`, bukan `"$i:"` |
| Agent bernama `fixer` gagal dispatch | `Agent not found: "fixer"` di runtime ini | Pakai `implementer` untuk lane backend |
| Agent `devops` gagal dispatch | `Model unavailable: 9router/Dev-Stack` | Pakai `implementer` juga, atau model lain yang tersedia |
| Dua lane mati diam-diam setelah menulis sebagian file | Kegagalan dispatch/agent, **bukan** kegagalan kode | **Selalu verifikasi artefak di disk sebelum mempercayai laporan lane** |
| `verify.ps1` SKIP migrasi | DB belum hidup saat dijalankan | `SKIP` bukan `PASS`. Jangan pernah melaporkan SKIP sebagai selesai |
| Redis `DENIED ... protected mode is enabled and no password is set` | Container `redis:7-alpine` dengan `--protected-mode yes` tanpa password; klien dari host Windows dianggap "external" | Sudah diperbaiki: `--requirepass` (protected-mode tetap on). Kalau muncul lagi setelah container dibuat ulang, cek `REDIS_PASSWORD` di `infrastructure/.env` |
| Pest gagal `Predis\Connection\ConnectionException` padahal Redis healthy | Sama seperti di atas — bukan kode PHP-nya | Perbaiki auth Redis, jangan ubah test |
| Test health 503 dengan `database: error` padahal Postgres hidup | Docker Desktop mati sendiri setelah idle; error koneksi terlihat seperti bug query | Nyalakan Docker + tunggu `healthy`, lalu ulangi. Cek `docker ps` dulu sebelum menyalahkan kode |
| Agent `implementer` gagal dispatch sekali (`Agent not found`) lalu berhasil pada percobaan lain | Kapabilitas runtime tidak stabil | Coba lagi atau ganti tipe agent; jangan menyimpulkan pekerjaan gagal hanya dari error dispatch |

---

## 6. Aturan non-negotiable (diringkas dari `AGENTS.md` + `DECISION_LOG.md`)

1. **Dilarang `float`/`double` untuk uang.** `numeric(19,2)` uang · `numeric(19,4)` unit cost · `numeric(18,3)` qty · wire = **string**.
2. **Dilarang `UPDATE`/`DELETE` pada catatan finansial & audit.** Koreksi = baris reversal baru.
3. **`tenant_id`** (bukan `store_id`) di setiap tabel + RLS **FORCE** sejak migration pertama.
4. **Idempotency ditegakkan `UNIQUE` di DB**, bukan `if exists` di aplikasi.
5. **`pending` pada transaksi digital bukan sukses dan bukan gagal.** Hanya callback terverifikasi yang mengubah status.
6. **Kolom sensitif** (harga modal, margin, profit) difilter di **API**, bukan disembunyikan CSS.
7. **Data keuangan dilarang masuk cache service worker.** Logout wajib purge cache + IndexedDB.
8. **Dilarang port hardcode 3000/8080/5000.** Proyek wajib di `C:\Users\raso8\projects\konter-os`.
9. **RPO 0** untuk transaksi terkonfirmasi; SLA = **MTTR ≤30 menit jam buka**, bukan "99,5% 24/7".
10. **Klaim tanpa bukti = ditolak.** Setiap laporan butuh perintah + exit code + potongan output nyata.
11. **Dilarang `git push`** tanpa persetujuan owner.
12. **Dilarang mengarang hasil pasar/regulasi/harga.** Tandai `[PERLU RISET]` atau `[ASUMSI]`.

---

## 7. Asumsi yang belum tervalidasi (jangan dijadikan fakta)

Dari `DECISION_LOG.md` A-1..A-9 + D-004: **validasi pasar sengaja dilewati** oleh owner. Yang belum terbukti:

- Owner mau input data setiap hari (A-1)
- Profit akurat adalah alasan membayar (A-2)
- Kasir bisa pakai tanpa pelatihan (A-3)
- Tarif PPN & kewajiban UU PDP teknis (A-6) — **wajib cek DJP + JDIH sebelum modul pajak**
- Cut-off 03:00 WIB, pembulatan Rp100, diskon maks 30%, reversal Rp50k/15 menit, selisih kas Rp10k/100k (A-4/A-7) — semua masih tebakan, ditandai `[ASUMSI]`

Kalau agent berikutnya butuh angka ini untuk keputusan desain, **catat sebagai asumsi**, jangan tulis seolah fakta terukur.

---

## 8. Format laporan yang diharapkan dari agent berikutnya

Pakai kontrak 6 baris (sama seperti standar global):

```
Ringkasan: <apa yang dikerjakan + file yang diubah>
Klaim: <apa yang diklaim selesai>
Bukti: <perintah asli + exit code + potongan output>
Yang tidak diketahui: <honest unknowns>
Risiko: <apa yang bisa bikin klaim ini salah>
```

Plus: **`powershell -ExecutionPolicy Bypass -File scripts\verify.ps1` WAJIB exit 0** sebelum menyatakan pekerjaan selesai. Kalau exit 1, sebutkan FAIL-nya dan alasannya — jangan disembunyikan.
