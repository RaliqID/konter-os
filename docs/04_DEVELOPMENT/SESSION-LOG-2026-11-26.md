# SESSION LOG — 2026-11-26 (kerja malam, Orchestrator)

> Catatan kerja semalam. Dibaca paling akhir, setelah `HANDOFF.md` dan `plan.json`.
> Semua angka di sini **terukur**, bukan dari laporan lane.

---

## 1. Ringkasan eksekusi

| # | Pekerjaan | Status | Bukti terukur |
|---|---|---|---|
| 1 | Perbaiki Redis (`DENIED protected mode`) | Selesai | `requirepass` aktif, `PING`→`PONG`, protected-mode tetap `yes`, container healthy |
| 2 | `verify.ps1` hijau | Selesai | **exit 0**, `PASS=11 SKIP=0 FAIL=0` |
| 3 | N-1 Harness invariant jadi test Pest | Selesai | `FinancialInvariantsTest` 10 test; INV-1/3/4/6/7/8/9 terbukti |
| 4 | N-2 TenantIsolationTest matriks route | Selesai | Route ber-parameter tanpa entri matriks → test gagal (fail-closed) |
| 5 | N-3 RlsBypassTest `SET ROLE konter_app` | Selesai | 5 test: baca & insert lintas tenant ditolak |
| 6 | N-9 Auth SPA end-to-end | Selesai | `AuthFlowTest` 7 test (tanpa token bearer, pesan seragam, rate limit 5/menit) |
| 7 | N-5 Dokumentasi pengecualian RLS | Selesai | `database-design.md` §F.0 (tenants, permissions, 7 tabel infra) |
| 8 | N-6 Artefak tool dibersihkan | Selesai | `.playwright-mcp/` dihapus + `.gitignore:52` |
| 9 | N-7 Frontend env + rewrite same-origin | Selesai | `BACKEND_ORIGIN`; `/api/v1/health` via frontend → **200** |
| 10 | G3-1 Tenant scope fail-closed + model domain | Selesai | `TenantScopeFailClosedTest` 7 test |
| 11 | G3-10 Seeder akun owner tanpa tinker | Selesai | password dari `config/konter.php`; tolak < 12 char; idempoten; role owner lintas cabang |
| 12 | Fondasi dokumen & audit | Selesai | `DocumentNumberService` (counter + cut-off 03:00), `AuditLogger` (hash chain) |

**Baseline akhir sesi ini:** `php artisan test` **40/40 lulus** (90 assertions) · `pint` bersih · `phpstan level 6` 0 error · `verify.ps1` exit 0 · commit `c5f060e`.

---

## 2. Bug yang ditemukan & diperbaiki (jangan diulang)

| Gejala | Akar masalah sebenarnya | Perbaikan |
|---|---|---|
| `postgres:18` start-loop, container `Restarting` | Image PG18 mengubah layout: mount harus `/var/lib/postgresql`, bukan `/var/lib/postgresql/data` | volume diperbaiki + komentar rujukan `docker-library/postgres#1259` |
| Semua Pest gagal `Predis\Connection\ConnectionException` padahal Redis "healthy" | `--protected-mode yes` tanpa password; klien dari host Windows dianggap eksternal → `DENIED` | `--requirepass` + `REDIS_PASSWORD`; protected-mode **tetap on** |
| `verify.ps1` lapor `DB tidak terjangkau` | Docker Desktop mati sendiri setelah ~15 menit idle | selalu cek `docker ps` sebelum menyalahkan kode |
| `verify.ps1` FAIL "port terlarang" di `tests/` | Literal `5000.00` di fixture harga dianggap port | ganti nilai fixture (`7500.00`); skrip pemindai memang menyapu seluruh kode |
| `Error: A facade root has not been set` saat boot | `RateLimiter::for()` di `bootstrap/app.php` dievaluasi sebelum facade punya root | pindahkan ke `AppServiceProvider::boot()` |
| `Call to a member function toArray() on array` | `roleCodes()` mengembalikan array, bukan Collection | pakai langsung |
| Test invariant tidak bisa diulang | Test yang `commit()` (untuk menguji trigger DEFERRED) tidak bisa rollback; `journal_lines` append-only menolak DELETE | kode akun & `entry_no` dibuat unik per percobaan; tanpa cleanup |
| `invalid input syntax for type uuid: "1"` | Model uji tanpa `$incrementing = false` → id di-cast ke 1 | helper test mematikan incrementing |

---

## 3. Yang belum selesai (diwariskan, urut prioritas)

Lihat `plan.json` → `outstanding`. Ringkas:

| ID | Pekerjaan | Catatan |
|---|---|---|
| G3-2 | `POST /api/v1/sales` atomik + idempotency | **sedang dikerjakan lane backend saat log ini ditulis** — periksa hasilnya di commit terakhir |
| G3-3 | Shift kasir (buka/tutup/variance/approval) | butuh G3-2 |
| G3-4 | Piutang (partial, aging, write-off) | butuh G3-2 |
| G3-5 | Void/refund reversal + window/threshold D-019 | butuh G3-2 |
| G3-6 | Produk digital (pending ≠ sukses) | butuh G3-2 |
| G3-7 | POS UI (cart, bayar, struk share/PDF) | butuh G3-2 |
| G3-8 | Import Excel + saldo awal | butuh G3-1 |
| G3-9 | PWA service worker (cache aset saja + purge) | mandiri |
| Q-1 | Verifikasi DJP + JDIH (PPN & UU PDP) | wajib manusia/riset |
| Q-2 | Pilot 14 hari konter nyata | **wajib manusia**, tidak bisa dikerjakan agent |

---

## 4. Cara menjalankan ulang semuanya (urutan yang benar)

```powershell
# 1. Docker (di mesin ini kadang mati sendiri setelah idle)
Start-Process 'C:\Program Files\Docker\Docker\Docker Desktop.exe'
# tunggu ~6 detik, lalu:
docker ps --filter "name=konter-" --format "{{.Names}} | {{.Status}}"
# harus: konter-postgres healthy, konter-redis healthy
# kalau mati: docker compose -f infrastructure/docker-compose.yml --env-file infrastructure/.env.example up -d postgres redis

# 2. Gerbang
cd C:\Users\raso8\projects\konter-os
powershell -ExecutionPolicy Bypass -File scripts\verify.ps1   # WAJIB exit 0

# 3. Backend & frontend untuk uji manual/browser
cd backend; php artisan serve --host=127.0.0.1 --port=4242
cd ..\frontend; npm run dev -- --port 4243     # rewrite /api/* -> BACKEND_ORIGIN

# 4. Akun owner (password dari env, bukan hardcode)
$env:KONTER_OWNER_PASSWORD="<minimal 12 karakter>"
cd backend; php artisan db:seed --class=OwnerAccountSeeder --force
```

---

## 5. Catatan kejujuran untuk pemilik produk

1. **Fondasi sudah kuat, produk belum bisa dipakai jualan.** Yang ada: skema 54 tabel, RLS FORCE, double-entry dengan trigger balance, audit append-only, isolasi tenant teruji, auth SPA. Yang belum: alur jualan, shift, piutang, digital, POS UI.
2. **Validasi pasar tetap dilewati** (D-004 keputusan owner). Asumsi A-1..A-3 masih terbuka; jangan dikutip sebagai fakta.
3. **Tarif PPN & kewajiban UU PDP** masih `[PERLU RISET]` (KI-01). Jangan implementasi modul pajak sebelum diverifikasi ke DJP/JDIH.
4. **Docker Desktop di mesin ini tidak stabil** (mati sendiri setelah idle). Ini lingkungan, bukan kode — tapi membuat `verify.ps1` sempat gagal dengan error yang menyesatkan.
