# Akun Demo — KONTER OS

Folder ini khusus untuk **akun demo** yang dipakai mencoba aplikasi.

| Berkas | Isi |
|---|---|
| `README.md` (berkas ini) | Kredensial, cara mengaktifkan, dan skenario uji per peran |
| [`DATA-DEMO.md`](DATA-DEMO.md) | Rincian data demo (katalog, transaksi, saldo akun) + catatan jujur |

> **Hanya untuk mesin lokal.** Seeder demo menolak berjalan saat `APP_ENV=production`,
> dan tenant demo terpisah dari tenant pilot. Jangan pakai kredensial ini di deployment nyata.

---

## 1. Mengaktifkan data demo

```powershell
# Nyalakan semuanya + isi data demo (Docker, migrasi, seeder, server, port dicari otomatis)
powershell -ExecutionPolicy Bypass -File scripts\start-dev.ps1 -WithDemo

# Atau kalau server sudah jalan, isi datanya saja
cd backend
php artisan db:seed --class=DemoDataSeeder --force
```

Seeder **idempoten**: aman dijalankan berulang. Akun dan katalog di-upsert, alur
transaksi dilewati bila sudah ada, dan saldo kas demo direkonsiliasi secara konvergen
(berhenti sendiri begitu sesuai target).

---

## 2. Kredensial

| Peran | Email | Kata sandi |
|---|---|---|
| Owner | `owner@demo.konter.local` | `KonterDemo#2026` |
| Manager | `manager@demo.konter.local` | `KonterDemo#2026` |
| Kasir | `kasir@demo.konter.local` | `KonterDemo#2026` |
| Staff | `staff@demo.konter.local` | `KonterDemo#2026` |

Sumber nilai: `backend/config/konter.php` → `demo.password`, dapat diganti lewat env
`KONTER_DEMO_PASSWORD`. Minimal 12 karakter; seeder menolak nilai lebih pendek.

---

## 2b. Catatan shift (penting untuk mencoba POS)

Aturan yang ditegakkan sistem: **satu laci fisik hanya boleh punya satu shift terbuka**, dan
shift hanya bisa ditutup oleh orang yang membukanya.

- Data demo meninggalkan **satu shift terbuka atas nama Owner**. Jadi login sebagai
  **owner** → `/pos` langsung siap dipakai (tidak perlu buka shift lagi).
- Kalau login sebagai **kasir** saat shift owner masih terbuka, POS menampilkan
  "Laci ini sedang dipakai shift oleh <nama>" dan tombol bayar nonaktif — ini **bukan bug**,
  memang aturannya. Untuk mencoba POS sebagai kasir: login owner → tutup shift → login kasir →
  buka shift sendiri.
- Kalau mencoba membuka shift saat laci sudah dipakai, sistem menjawab **409** dengan pesan
  "…sedang dipakai shift oleh <nama> sejak <jam>. Tutup dulu shift itu." (bukan error 500).

---

## 3. Yang bisa diuji per peran

| Peran | Bisa | Sengaja TIDAK bisa (uji pembatasan peran) |
|---|---|---|
| **Owner** | Semua menu: dashboard laba, keuangan/COA, jurnal, laporan, pengaturan toko & pengguna, write-off piutang, setujui selisih kas > Rp10.000 | — |
| **Manager** | Approval void/reversal ≤ Rp500.000, approval selisih kas, catat pengeluaran kas, laporan harian | Write-off piutang (khusus owner) |
| **Kasir** | POS: jual barang/jasa/digital, bayar tunai/QRIS/piutang sebagian, buka & tutup shift, cetak struk | Pengaturan toko, jurnal keuangan, write-off |
| **Staff** | Lihat katalog & transaksi | Aksi yang butuh izin lebih akan ditolak API (bukan disembunyikan di CSS) |

---

## 4. Skenario cek cepat

1. **Login owner** → `/dashboard` menampilkan pendapatan, laba, piutang, stok menipis.
2. **`/finance`** → kartu kas (Kas Laci Rp200.000, QRIS Rp30.000), COA diringkas 8 dari
   27 akun (tombol "Tampilkan semua"), saldo dibaca sesuai sisi normal (Db/Kr), tab
   **Jurnal Umum** menampilkan entri terbaru.
3. **`/reports`** → laporan harian: total penjualan, rincian metode bayar, pengeluaran.
4. **`/customers`** → pelanggan demo dengan piutang berjalan; owner bisa write-off, manager tidak.
5. **Login kasir** → `/pos`: tambah barang, bayar sebagian (pilih pelanggan), cetak struk.
6. **Login kasir** → tutup shift dengan uang fisik berbeda → wajib isi alasan; selisih
   > Rp10.000 menuntut approver manager yang **bukan** kasir penutup.

---

## 5. Verifikasi akun (bukti, bukan klaim)

```powershell
# Butuh server backend berjalan; sesuaikan port bila launcher memilih port lain
powershell -ExecutionPolicy Bypass -File scripts\verify-demo-accounts.ps1 `
    -Backend http://127.0.0.1:4242 -Frontend http://127.0.0.1:4244
```

Hasil terakhir: **4/4 akun login 200**, `/auth/me` 200 dengan peran benar, dashboard
owner/manager 200 dengan angka demo, kasir melihat shift terbuka.

Angka dashboard yang harus muncul (tenant demo):

```text
revenue = 227000.00   profit = 98750.00   piutang = 10000.00   transaksi = 4
```
