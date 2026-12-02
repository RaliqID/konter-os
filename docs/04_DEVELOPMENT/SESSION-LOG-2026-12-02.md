# SESSION LOG — 2026-12-02 (perbaikan bug yang dilaporkan pengguna: buka shift 500 + launcher)

> Sesi ini lahir dari koreksi pengguna: laporan "semua hijau" **salah**, karena alur utama
> (buka shift di `/pos`) pecah dan QA tidak pernah mengujinya. Dokumen ini mencatat bukti
> nyata sebelum dan sesudah perbaikan.
> Baseline akhir: **Pest 105/105 (2x)** · **E2E shift HTTP 10/10 (2x)** · **QA browser 26/26** ·
> Pint & PHPStan level 6 bersih · `tsc`/`lint`/`build` frontend exit 0 · `verify.ps1` exit 0 (PASS 11).

---

## 1. Yang dilaporkan pengguna (bukti mentah)

**a. `/pos` → klik "Buka Shift"**
```
Gagal membuka shift
SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint
"uq_cash_shifts_one_open_per_cash_account" ...
SQL: insert into "cash_shifts" (...) values (...)
```

**b. Terminal launcher**
```
⚠ Another next dev server is already running.
  - Local: http://127.0.0.1:4244   - PID: 6156
[KONTER OS] Menghentikan server KONTER OS...
Server frontend berhenti mendadak (exit ).
[GAGAL] Launcher berhenti dengan kode 1.
```

---

## 2. Akar masalah (dibaca dari kode, bukan dugaan)

| # | Gejala | Akar |
|---|---|---|
| 1 | Buka shift → 500 + SQL mentah | `ShiftService::openShift` hanya menolak **user** yang sudah punya shift terbuka; tidak ada cek **laci sudah terpakai**. Constraint DB lalu meledak sebagai `QueryException`, dan `ShiftController::open` hanya menangkap `ShiftRejectedException` |
| 2 | UI bilang "belum dibuka" padahal laci dipakai | `ShiftController::current` hanya mencari shift dengan `opened_by = user saat ini` |
| 3 | Launcher exit 1 | Skrip menganggap proses frontend yang "berhenti" (padahal Next hanya menolak spawn kedua karena sudah ada dev server proyek ini) sebagai crash |
| 4 | "Hijau" tapi rusak | `scripts/qa-e2e.mjs` hanya **membaca** `/shifts/current` dan merender halaman; tidak pernah **menjalankan** aksi buka shift |

---

## 3. Perbaikan

**Backend (`ShiftService`, `ShiftController`, `DemoDataSeeder`)**
- Pre-check laci: shift `open` pada `cash_account_id` yang sama → `lockForUpdate()`; bila ada,
  `ShiftRejectedException` dengan pesan konkret (nama laci + nama pembuka + jam).
- Pengaman race: `INSERT cash_shifts` dibungkus `try/catch QueryException`; hanya SQLSTATE `23505`
  + nama constraint `uq_cash_shifts_one_open_per_cash_account` yang dikonversi ke exception domain.
  Error lain di-`throw` apa adanya.
- `open`/`close`: `ShiftRejectedException` → **409 `{message, field}`** (sebelumnya 422/500).
  Validasi request tetap 422.
- `current`: resolusi deterministik — (1) shift milik user; (2) selain itu, laci tunggal cabang;
  (3) selain itu, satu-satunya shift terbuka di cabang; (4) selain itu `null`. Menambah
  `opened_by {id,name}` + `is_mine`.
- Seeder demo: shift terbuka demo dimiliki **owner** (akun demo utama), bukan kasir.

**Frontend (`pos-workspace`, `pos-cart-panel`, `pos-types`, `pos-parsers`)**
- Status laci 3 arah: tidak ada shift / shift milik sendiri / shift milik orang lain.
- Saat laci dipakai orang lain: banner jelas + tombol bayar nonaktif (desktop & mobile).
- Error buka shift: 409/422/403 → `message` server ditampilkan apa adanya; status lain →
  "Gagal membuka shift. Coba lagi." (tidak pernah menampilkan SQL).

**Launcher (`scripts/start-dev.ps1`)**
- Deteksi proses/lock milik proyek ini; sehat → dipakai ulang, stale → dihentikan (hanya tree milik proyek).
- Spawn detached + log ke `artifacts/logs/`; port auto (backend 4242, frontend 4243+, tanpa hardcode).
- Pesan Next "Another next dev server…" diperlakukan sebagai kondisi yang ditangani.
- Konsekuensi perilaku: launcher kini start-and-exit (server hidup detached), bukan memblok foreground.

---

## 4. Bukti (output nyata)

**E2E shift lewat HTTP nyata** — `scripts/e2e-shift.ps1` (dijalankan 2x, idempoten):
```
PASS owner melihat shift pada laci (DULU: null) :: is_mine=False :: opened_by=Agus (Kasir)
PASS buka di laci terpakai -> 409 (DULU: 500) :: raw={"message":"Kas Laci Utama sedang dipakai
     shift oleh Agus (Kasir) sejak 02:13. Tutup dulu shift itu.","field":"cash_account_id"}
PASS kasir menutup shift (variance 0) :: status=200
PASS owner membuka shift baru -> 201
PASS owner melihat shift miliknya (is_mine=true)
Ringkasan E2E shift: PASS=10 FAIL=0   (dijalankan 2x -> PASS=10 FAIL=0)
```

**Backend**: `php artisan test` 105/105 (dijalankan 2x untuk membuktikan tidak flaky) · Pint passed · PHPStan 0 error.

**Frontend**: `npx tsc --noEmit` exit 0 · `npm run lint` exit 0 · `npm run build` exit 0
(14/14 static pages). Screenshot 3 keadaan laci (1440 & 375) dihasilkan lane frontend dengan
`page.route` stub; verifikasi terhadap backend nyata dilakukan lewat `e2e-shift.ps1`.

**QA browser (`scripts/qa-e2e.mjs`) — 26/26 PASS**, sekarang benar-benar MENJALANKAN aksi:
```
PASS POS setup: shift lama ditutup agar aksi buka bisa diuji :: status=200
PASS POS menawarkan 'Buka Shift' saat laci bebas :: tombol tampil
PASS AKSI buka shift lewat UI berhasil (shift aktif, tanpa SQL) :: shift aktif
PASS kasir melihat 'laci sedang dipakai' (bukan 'belum dibuka') :: banner tampil
PASS kasir: tombol Bayar nonaktif karena laci dipakai :: disabled=true title="Laci dipakai shift oleh Rina (Pemilik)."
```
Inilah yang menutup lubang L-16: aksi tulis nyata diuji, bukan sekadar membaca status.

**Launcher**: 2x run exit 0 ("KONTER OS SIAP DIGUNAKAN"); run-2 memakai ulang PID yang sama
(tidak spawn ganda); `GET /login` 200; `/api/v1/health` = `{status:ok, database:ok, redis:ok}`.

---

## 5. Catatan jujur

- **Klaim "semua hijau" sebelumnya salah.** Harness QA hanya membaca status; aksi tulis tidak diuji.
  Pelajaran: `ENGINEERING_LESSONS` L-16.
- Sebagian bukti frontend memakai **stub `page.route`**, bukan backend sungguhan. Yang membuktikan
  perilaku terhadap backend nyata adalah `e2e-shift.ps1`. Jangan campur dua jenis bukti ini.
- Sisa terbuka: alur **tutup shift belum punya UI di POS** (hanya API); verifikasi pajak/UU PDP dan
  pilot 14 hari tetap butuh manusia (Q-1, Q-2).
- Perilaku launcher berubah (start-and-exit) — disengaja agar idempoten dan bisa exit 0 dua kali.

## 6. Cara menjalankan ulang

```powershell
powershell -ExecutionPolicy Bypass -File scripts\start-dev.ps1 -WithDemo
powershell -ExecutionPolicy Bypass -File scripts\e2e-shift.ps1
powershell -ExecutionPolicy Bypass -File scripts\verify.ps1
```
