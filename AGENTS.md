# AGENTS.md — KONTER OS (Aturan Lokal Repositori)

> Dokumen ini mengikat setiap AI agent dan manusia yang bekerja di repo ini.
> Sumber kebenaran keputusan: `DECISION_LOG.md`. Sumber kebenaran pekerjaan aktif: `TODO.md`.
> Bila isi dokumen ini bertentangan dengan `DECISION_LOG.md`, yang menang adalah `DECISION_LOG.md`.
> Status berkas: Gate 1 (kontrak). Belum ada kode, CI, maupun `scripts/verify.ps1` di repo.

---

## 1. Objektif proyek

KONTER OS dibangun dengan **satu tujuan utama: dogfood** — produk dipakai nyata di **1 konter** sebagai driver keputusan, sementara arsitektur disiapkan agar siap multi-tenant (`tenant_id` sejak awal). Segmen target = konter HP kecil **1–2 pegawai**: aksesoris + pulsa/paket data + servis ringan. Kriteria sukses = konter pilot berjalan **14 hari dengan rekonsiliasi kas Rp0** dan owner mau lanjut. Fitur di luar itu (multi-cabang, AI, loyalty) ditunda meskipun menarik. Rujukan: `DECISION_LOG.md` D-001.

---

## 2. Matriks tanggung jawab teknologi

Satu teknologi, satu pemilik. Perubahan lintas batas wajib melewati pemilik domainnya.
Rujukan stack: `DECISION_LOG.md` D-002 (Laravel + Next.js + TypeScript + PostgreSQL + Redis, Docker).

| Lapisan | Teknologi | Tanggung jawab | Yang dilarang di lapisan ini | Lane (standar global) |
|---|---|---|---|---|
| Frontend | Next.js + TypeScript (PWA installable, responsive-first) | UI, 4 state (loading/empty/error/success), routing `/dashboard`, `/pos`, `/transactions`, `/products`, `/customers`, `/finance`, `/reports`, `/settings` | Aritmetika uang dengan `Number` polos; memfilter kolom sensitif lewat CSS | `@designer` · `@fixer` |
| Backend / API | Laravel (Sanctum SPA cookie mode) | Kontrak API, validasi, Policy (tenant + role + aksi), posting jurnal atomik, idempotency | Bearer token di localStorage; keputusan bisnis tanpa AC; menghitung ulang tarif pajak dari aturan hari ini | `@fixer` · `@oracle` (desain) |
| Database | PostgreSQL | Skema, migrasi, RLS FORCE, constraint (`numeric`, `CHECK`, `UNIQUE`), index, period lock | `float`/`double` untuk uang; `UPDATE`/`DELETE` catatan finansial & audit; menaruh enforcement idempotency di aplikasi | `@oracle` |
| Cache & Queue | Redis (`appendonly yes`) | Cache baca, queue job kritikal idempotent, sesi/limiter; `retry_after > timeout` | Menyimpan data keuangan di cache service worker | `@devops` · `@fixer` |
| Storage objek | Object storage WORM (offsite, beda akun/penyedia) | Anchor harian `audit_logs`, dump & WAL/PITR, struk/gambar (lifecycle) | Kunci enkripsi di bucket yang sama; dump harian di disk VPS yang sama | `@devops` |
| Print / struk | MVP = share/PDF + layout 58/80mm | Aturan cetak ulang berjejak audit sejak awal | Driver ESC/POS & struk pajak di MVP (Tier 2) | `@designer` · `@fixer` |
| Infrastructure & rilis | Docker Compose, `scripts/verify.ps1`, CI < 10 menit | Gate mekanis, expand/contract migration, restore drill bulanan, alert | `latest` di produksi; rilis di jam buka | `@devops` |

Rujukan kolom "yang dilarang": `DECISION_LOG.md` D-002, D-006, D-008, D-015 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §7.

---

## 3. Batasan lokal (mengikat)

### 3.1 Gate eksekusi

| Gate | Isi | Larangan |
|---|---|---|
| **Gate 1 — Kontrak** | Kunci D1–D15 → `DECISION_LOG.md`; tulis `SPEC.md` v1 (user story P0 + AC Given/When/Then + traceability 100%); permission matrix + SoD; desain ledger + COA + period lock | **Koding DILARANG dimulai sebelum `SPEC.md` + `DECISION_LOG.md` disetujui** (D-016) |
| **Gate 2 — Fondasi** | Skema + migrasi (`tenant_id`/`branch_id`/RLS FORCE), `journal_lines`, `stock_movements`, `audit_logs` append-only; harness INV-1..INV-10 + security gate di CI; CI minimal sejak commit pertama; backup + PITR + restore drill pertama | Fitur keuangan masuk sebelum harness invariant hijau |
| **Gate 3 — Vertical slice** | Auth + katalog + POS + stok + ledger + struk atomik; shift + EOD + rekonsiliasi kas; import Excel + saldo awal; pilot 14 hari dengan exit gate terukur | Kode sebelum AC bernomor verifikasi |

Rujukan: `DECISION_LOG.md` D-016 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §6.

### 3.2 Aturan uang & data

1. **Dilarang `float`/`double` untuk uang** di mana pun, termasuk kolom cache dan payload JSON. Uang `numeric(19,2)`, unit cost `numeric(19,4)`, qty `numeric(18,3)`; uang lintas API = **string** (D-006). `MoneyTypeTest` masuk gate rilis.
2. **Dilarang `UPDATE`/`DELETE` pada catatan finansial & audit.** Koreksi = baris reversal baru; `audit_logs` append-only + hash chain + anchor harian ke object storage WORM (D-008).
3. Setiap aksi yang menyentuh uang/stok wajib menghasilkan baris audit (actor, waktu, before/after, alasan bila void/diskon/adjust).
4. Setiap endpoint memvalidasi **tenant + role + aksi (Policy)**, bukan hanya "authenticated". Kolom sensitif (harga modal, margin, profit) difilter di API, bukan disembunyikan di CSS.
5. `tenant_id` (bukan `store_id`) di **setiap** tabel + RLS `FORCE` sejak migration pertama (D-007).
6. Tarif pajak disimpan **per transaksi sebagai snapshot**; identitas pelanggan dipseudonimkan, catatan finansial tidak dihapus (D-013).

Rujukan: `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §7 aturan 1–10.

### 3.3 Infrastruktur & lingkungan

1. **Proyek wajib berada di `C:\Users\raso8\projects\konter-os`.** Dilarang membuat proyek di root `C:\Users\raso8\`.
2. **Dilarang hardcode port 3000/8080/5000.** Server lokal membaca `PORT` dari env, menangkap `EADDRINUSE`, auto-naik (`PORT+1`, default 4242+). Frontend memakai `/api/...` atau `window.location.origin`; port produksi hanya ditentukan di layer compose/Caddy.
3. Data keuangan **dilarang** masuk cache service worker; logout wajib purge cache + IndexedDB (aturan §7 #10).
4. Backup dianggap **tidak ada** sampai restore drill pertamanya lulus; drill bulanan dengan RTO terukur (D-012).

Rujukan: `docs/07_REVIEW/04-ops-critique.md` §5.6 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §7 · standar global `C:\Users\raso8\.config\opencode\AGENTS.md` §8.

---

## 4. Perintah verifikasi

| Perintah | Kewajiban | Status saat ini |
|---|---|---|
| `powershell -ExecutionPolicy Bypass -File scripts\verify.ps1` | **WAJIB exit 0** sebelum menyatakan pekerjaan selesai; isi minimal: lint, typecheck, unit test, migrasi naik-turun pada DB sementara, build frontend, cek tidak ada port hardcode, cek `.env.example` lengkap | **Belum ada** — skrip belum dibuat (Gate 2) |
| CI (< 10 menit, blokir merge) | Lint (Pint/ESLint+Prettier), typecheck (PHPStan/Larastan ≥5, `tsc --noEmit`), unit, integration Postgres, migration check, build, secret scan | **Belum ada** (Gate 2) |

Definisi selesai (DoD) global: AC Given/When/Then lolos · happy path + ≥1 error path diuji nyata · data termutasi diverifikasi lewat query/screenshot · audit log tercatat bila menyentuh uang/stok · 4 state UI ada · review independen (bukan self-review) lulus · ADR diperbarui bila ada keputusan. Rujukan: `DECISION_LOG.md` D-016.

---

## 5. Rujukan wajib

| Kebutuhan | Berkas |
|---|---|
| Keputusan mengikat + asumsi terbuka | `DECISION_LOG.md` (D-001..D-016, A-1..A-9) |
| Papan kerja aktif + status lane | `TODO.md` |
| Rekonsiliasi kritik, gap review, urutan gate, aturan mengikat | `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` |
| Pelajaran kegagalan permanen | `ENGINEERING_LESSONS.md` |
| Pendekatan yang sudah ditolak | `REJECTED_APPROACHES.md` |
| Register isu terbuka | `KNOWN_ISSUES.md` |
| Standar global (routing lane, format laporan, verifikasi) | `C:\Users\raso8\.config\opencode\AGENTS.md` |
