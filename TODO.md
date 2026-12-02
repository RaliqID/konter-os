# TODO — KONTER OS · MISI: Perbaikan bug nyata yang dilaporkan pengguna · update terakhir: 2026-12-02 oleh orchestrator

## Goal
Aplikasi benar-benar bisa dipakai pada alur utama: (a) klik "Buka Shift" di `/pos` tidak pernah
mengembalikan 500/SQL mentah — bila laci sedang dipakai shift lain jawabannya pesan jelas (409);
(b) UI POS tidak berbohong soal status shift; (c) `scripts/start-dev.ps1` selalu berhasil start
walau ada proses `next dev` lama. Semua diverifikasi dengan REPRODUKSI, bukan klaim.

## Konteks temuan (bukti dari layar pengguna, 2026-12-02)
- **BUG-1 (kritis)**: `POST /api/v1/shifts` dari `/pos` -> HTTP 500
  `SQLSTATE[23505] unique violation uq_cash_shifts_one_open_per_cash_account`.
  Akar: `ShiftService::openShift` hanya menolak shift milik user yang sama, tidak menolak
  laci yang sudah terpakai; `ShiftController::open` hanya menangkap `ShiftRejectedException`.
- **BUG-1b**: `GET /shifts/current` hanya mencari shift milik user -> UI menampilkan
  "Shift kasir belum dibuka" padahal laci dipakai shift milik user lain.
- **BUG-2**: `scripts/start-dev.ps1` -> `[GAGAL] Launcher berhenti dengan kode 1` karena
  "Another next dev server is already running" diperlakukan sebagai crash.
- **QA gap**: `scripts/qa-e2e.mjs` tidak pernah menguji aksi buka shift; klaim "19/19 PASS"
  benar tetapi tidak menutup alur ini. Harness wajib ditambah skenario ini.

## Kontrak API dibekukan (semua lane mengikuti)
```
GET  /api/v1/shifts/current -> 200 data=null bila laci default user tidak punya shift terbuka;
      bila ada (pembukanya siapa pun) data memuat field lama + opened_by:{id,name} + is_mine:bool
POST /api/v1/shifts         -> 201 sukses; 409 {message,field} bila laci terpakai / user sudah punya shift;
      422 tetap untuk validasi request
POST /api/v1/shifts/{id}/close -> 409 {message,field} untuk ShiftRejectedException; 422 untuk validasi
```

## Task Board

| ID | Task | Owner Agent | Status | Bukti / Verifikasi |
|----|------|-------------|--------|--------------------|
| B-1 | `openShift` tolak laci terpakai (pre-check lockForUpdate + tangkap 23505 sebagai race-safety) | @fixer (backend) | 🔍 Review | diff terverifikasi; `pint`/`phpstan` bersih |
| B-2 | `ShiftController::open/close` -> 409 `{message,field}`; `current` -> laci default + `opened_by` + `is_mine` | @fixer (backend) | ✅ Done | resolusi `current` deterministik 4-aturan; diff diverifikasi; `pint`/`phpstan` bersih |
| B-3 | Pest regresi: laci terpakai -> 409 tanpa baris baru; `current` is_mine false/true | @fixer (backend) | ✅ Done | `php artisan test` 105/105 (716 assert) **2x berturut-turut**; `--filter=ShiftFlowTest` 15/15 |
| B-4 | Seeder demo: shift terbuka demo milik OWNER (bukan kasir) | @fixer (backend) | ✅ Done | `DemoDataSeeder.php` `opened_by` -> owner; E2E membuktikan shift demo milik owner |
| F-1 | POS `/pos`: status laci jujur (dipakai siapa) + tak render SQL mentah + modal tampilkan pesan 409 | @designer (frontend) | ✅ Done | `tsc`/`lint`/`build` exit 0; screenshot 3 state 1440 & 375 (stub `page.route`); file: `pos-workspace.tsx`, `pos-cart-panel.tsx`, `pos-types.ts`, `pos-parsers.ts` |
| D-1 | `start-dev.ps1` tahan `next dev` lama / port terpakai; tidak exit 1 | @devops | ✅ Done | 2x run exit 0 ("SIAP DIGUNAKAN"), run-2 reuse PID sama, `/api/v1/health` ok |
| Q-1 | Harness QA: skenario buka shift (positive + laci terpakai) | orchestrator | ✅ Done | `scripts/e2e-shift.ps1` — 10/10 PASS, dijalankan 2x |
| V-1 | Verifikasi E2E reproduksi alur nyata | orchestrator | ✅ Done | `e2e-shift.ps1` 10/10; 409 (dulu 500), `current` jujur (dulu null), open 201 |
| DOC-1 | Pindahkan dokumen akun demo ke folder khusus + perbaiki SEMUA tautan (setengah jalan) | orchestrator | ✅ Done | `docs/08_AKUN_DEMO/{README,DATA-DEMO}.md`; grep `DEMO-ACCOUNTS` = 0 sisa di README/plan.json/session-log |
| GATE | `pint` + `phpstan` + `php artisan test` + `tsc` + `lint` + `build` + `verify.ps1` + QA browser | orchestrator | ✅ Done | `verify.ps1` exit 0 (PASS 11) · Pest 105/105 (2x) · QA browser 26/26 · E2E shift 10/10 (2x) |
| PUSH | Commit + push ke `RaliqID/konter-os` | orchestrator | 🔄 Running | menunggu eksekusi setelah gate hijau |

## Blokir & Risiko
- **Catatan runtime (2026-12-02)**: dispatch subagent pertama GAGAL — model fallback ke GPT dan
  kena `subscription_sharing_usage_limit_exceeded`. Perbaikan: setiap dispatch diberi `model`
  eksplisit `9router/Dev-Stack`. Jangan dispatch tanpa model eksplisit di mesin ini.
- BUG-1 dan BUG-1b berasal dari desain "shift = milik user" yang bertabrakan dengan constraint
  "satu laci satu shift terbuka". Perbaikan di misi ini menjaga semantik lama (satu operator per
  laci) + pesan jujur; redesign "shift milik laci" TIDAK dilakukan di sini.
- Angka demo (kas laci Rp200.000) bergantung pada shift terbuka; jangan ubah rekonsiliasi.
- Docker Desktop di mesin ini bisa mati sendiri — cek `docker ps` sebelum menyimpulkan app rusak.
- Commit/push adalah aksi ireversibel: menunggu persetujuan eksplisit pengguna.

## Ringkasan
Progress 10/11 · Lane selesai: backend (409 + `current` deterministik), frontend (status laci jujur + blokir jual),
launcher (idempoten, 2x exit 0) · Blocked: 0 · Sisa: push (disetujui pengguna).
Bukti kunci: **409** di laci terpakai (dulu 500 + SQL), **`current` is_mine** (dulu null),
**QA 26/26** dengan aksi buka shift nyata, `verify.ps1` exit 0.
