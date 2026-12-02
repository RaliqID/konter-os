# SESSION LOG — 2026-12-01/02 (lanjutan: perbaikan cacat nyata + data demo + QA browser)

> Kerja nyata, bukan ringkasan optimistis. Setiap temuan di bawah ditemukan lewat
> bukti (test, query, screenshot), bukan dugaan.
> Baseline akhir: **Pest 102/102** · `verify.ps1` **exit 0 (PASS 11)** · **QA browser 19/19** ·
> Pint & PHPStan level 6 bersih.

---

## 1. Ringkas hasil

| # | Pekerjaan | Bukti |
|---|---|---|
| 1 | Perbaiki token tema yang hilang (`text-primary-foreground`, `border-border`, `bg-card`, dst.) | Sebelumnya tombol tampil hitam di atas hitam; sekarang `desktop-finance.png` terbaca |
| 2 | `--color-muted` dipisah dari teks (badge tidak lagi kotak kosong) | Badge TIPE/BANK/TILL/EWALLET/ASSET terbaca |
| 3 | **Bug akuntansi: pembayaran QRIS/transfer masuk Kas Laci (1101)** | `PaymentRouting` baru + `test_qris_payment_lands_in_ewallet_account_not_till` |
| 4 | **Bug akuntansi: cicilan piutang tunai tidak dihitung di rekonsiliasi shift** | Migrasi `cash_shift_id` di `receivable_payments` + test baru |
| 5 | `JournalPoster::post()` jadi atomik | Trigger keseimbangan bersifat DEFERRED; tanpa transaksi, commit autocommit gagal "must have at least 2 lines" |
| 6 | Data demo lengkap (tenant terpisah) + akun siap pakai | `DemoDataSeeder`, `docs/08_AKUN_DEMO/README.md` + `DATA-DEMO.md` |
| 7 | Saldo awal kas & persediaan demo dijurnal + rekonsiliasi konvergen | `1101 = Rp200.000`, `1111 = Rp30.000`, `1300 = Rp1.257.000`, trial balance 0 |
| 8 | Harness QA browser (`scripts/qa-e2e.mjs`) | 19/19 PASS termasuk 375 px tanpa overflow & CacheStorage tanpa data API |
| 9 | `/finance` diringkas: 8 dari 27 akun + tombol tampilkan semua; jurnal 6 entri pertama | Screenshot + hitungan di UI |
| 10 | Sidebar: footer tidak lagi bertumpuk; teks bantuan tidak selalu tampil | `app-shell.tsx`, `logout-button.tsx` |

---

## 2. Cacat nyata yang ditemukan (dan cara ditemukannya)

| Gejala | Akar masalah | Ditemukan oleh |
|---|---|---|
| Tombol utama tampak blok hitam tanpa teks | Utility `text-primary-foreground`, `bg-card`, `border-border` dipakai tapi tidak pernah didefinisikan di `@theme` | Baca screenshot QA + pemetaan token otomatis |
| Badge tipe akun tampil kotak kosong | `--color-muted` dipakai sebagai latar DAN `text-muted-foreground` menunjuk warna sama | Pemetaan token: 22 file memakai `text-muted` sebagai teks |
| Kas Laci lebih besar daripada uang fisik | Penjualan selalu mendebit `1101` apa pun metode bayarnya | Query jurnal per akun setelah demo seed |
| Tutup shift akan lapor selisih palsu saat ada cicilan | `expectedCash` tidak menghitung penerimaan piutang tunai | Perhitungan target laci vs rumus shift |
| Seeder gagal "entry must have at least 2 lines" | `JournalPoster` dipanggil tanpa transaksi → autocommit → trigger DEFERRED menilai header sebelum barisnya ada | Error Postgres mentah saat seeding |
| Persediaan Rp−93.000 di demo | Saldo awal stok tidak dijurnal | Screenshot user + query COA |
| Data demo tidak idempoten | Koreksi awal memakai penanda deskripsi; satu koreksi sempat ter-posting berulang | Query `journal_entries` per deskripsi |
| Test QRIS rapuh | Mengunci ke id register kas; register sisa run lama menang urutan nama | Kegagalan test setelah run berulang |

**Catatan kejujuran:** dua kali saya sendiri memasukkan cacat saat memperbaiki
(patch guard yang tidak cocok karena Pint menormalkan nama kelas, dan koreksi
QRIS ter-posting berulang). Keduanya diperbaiki, dan mekanisme penandanya diganti
menjadi rekonsiliasi konvergen yang tidak butuh penanda.

---

## 3. Perubahan perilaku yang mengikat

1. **Uang masuk mengikuti metode pembayaran** (`PaymentRouting`): tunai → kas laci
   (mengikuti COA register kas shift), QRIS/e-wallet → `1111`, transfer → `1110`.
2. **Uang keluar/masuk laci harus terikat shift** agar rekonsiliasi bisa
   dipertanggungjawabkan: `expenses.cash_shift_id` dan `receivable_payments.cash_shift_id`.
   Kalau ambigu (lebih dari satu shift terbuka pada satu laci), nilai TIDAK ditempelkan.
3. **Satu laci satu shift terbuka** (`uq_cash_shifts_one_open_per_cash_account`).
4. **Jurnal selalu satu transaksi**; keseimbangan ditegakkan constraint trigger DEFERRED.
5. Semua halaman aplikasi mengekspor `export const instant = false` karena membaca sesi
   di server (opt-out resmi Next.js 16 atas validasi instant navigation).

---

## 4. Sisa pekerjaan (jujur)

| ID | Pekerjaan | Catatan |
|---|---|---|
| G3-9 | PWA: ikon PNG 192/512 | Service worker, manifest, dan purge sudah ada dan terbukti; ikon masih SVG |
| Q-1 | Verifikasi DJP (PPN) & JDIH (UU PDP) | Wajib manusia, sumber primer |
| Q-2 | Pilot 14 hari di konter nyata | Wajib manusia; ini kriteria sukses produk |
| — | Data uji menumpuk di DB dev | DB keuangan append-only; CI pakai DB sekali pakai |

---

## 5. Cara menjalankan ulang

```powershell
# Semua sekaligus (Docker, migrasi, demo, backend + frontend dengan port bebas)
powershell -ExecutionPolicy Bypass -File scripts\start-dev.ps1 -WithDemo

# Gerbang mekanis
powershell -ExecutionPolicy Bypass -File scripts\verify.ps1

# Verifikasi akun demo lewat HTTP nyata (butuh server berjalan)
powershell -ExecutionPolicy Bypass -File scripts\verify-demo-accounts.ps1

# QA browser (butuh playwright-core; NODE_PATH ke instalasi yang ada)
node scripts\qa-e2e.mjs --base=http://127.0.0.1:4244 --email=owner@demo.konter.local --password="KonterDemo#2026"
```

**Jebakan yang terbukti hari ini:** Docker Desktop bisa mati sendiri — selalu cek
`docker ps` sebelum menyimpulkan aplikasi rusak. Port 4243 dipakai proyek lain di
mesin ini, jadi jangan hardcode port; pakai launcher yang mencari port bebas.
