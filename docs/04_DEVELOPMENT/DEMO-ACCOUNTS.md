# Akun & Data Demo — KONTER OS

> **Hanya untuk mencoba fitur di mesin lokal.** Tenant demo terpisah dari tenant pilot,
> dan seeder menolak berjalan saat `APP_ENV=production`. Jangan pakai kredensial di
> bawah pada deployment nyata.

---

## 1. Cara mengisi data demo

Dari root proyek:

```powershell
# Sekali jalan (paling praktis): nyalakan semua + isi data demo
powershell -ExecutionPolicy Bypass -File scripts\start-dev.ps1 -WithDemo

# Atau kalau server sudah berjalan, isi datanya saja
cd backend
php artisan db:seed --class=DemoDataSeeder --force
```

Seeder **idempoten**: akun & katalog di-upsert, alur transaksi dilewati kalau sudah ada,
cache stok yang tidak bisa dijelaskan movement dikoreksi, dan rekonsiliasi kas demo
bersifat konvergen (berhenti sendiri begitu saldo sudah sesuai target).

---

## 2. Akun

| Peran | Email | Kata sandi | Dipakai untuk mencoba |
|---|---|---|---|
| Owner | `owner@demo.konter.local` | `KonterDemo#2026` | Semua menu: dashboard laba, keuangan/COA, jurnal, laporan, pengaturan toko & pengguna, write-off piutang, approval selisih kas di atas Rp10.000 |
| Manager | `manager@demo.konter.local` | `KonterDemo#2026` | Approval void/reversal ≤ Rp500.000, approval selisih kas, pengeluaran kas, laporan harian. **Tidak** bisa write-off piutang (khusus owner) |
| Kasir | `kasir@demo.konter.local` | `KonterDemo#2026` | POS: jual barang/jasa/digital, bayar tunai/QRIS/piutang sebagian, buka & tutup shift, cetak struk |
| Staff | `staff@demo.konter.local` | `KonterDemo#2026` | Melihat katalog & transaksi; aksi yang butuh izin lebih akan ditolak (contoh nyata pembatasan peran) |

Kata sandi default berasal dari `config/konter.php` → `demo.password`
(env `KONTER_DEMO_PASSWORD`). Minimal 12 karakter; seeder menolak nilai lebih pendek.

---

## 3. Isi data demo (terverifikasi 2026-12-02)

Tenant: **Konter Demo** (`01900000-0000-7000-8000-00000000d001`), 2 cabang
(`PUSAT`, `CABANG2`), 27 akun COA standar.

| Objek | Jumlah | Catatan |
|---|---|---|
| Pengguna | 4 | owner, manager, kasir, staff |
| Produk | 6 | 4 barang (aksesoris), 2 jasa (pasang anti gores, servis ringan) |
| Stok | 4 baris + movement pembuka | Setiap saldo awal punya `stock_movements` sendiri (INV-4) |
| Produk digital | 3 | Pulsa Telkomsel 10K & 25K, paket data 10 GB |
| Pelanggan | 3 | Nomor HP terenkripsi (`phone_enc`) + hash untuk pencarian |
| Transaksi | 4 | Tunai, QRIS, penjualan sebagian (piutang), dan 1 pembelian pulsa |
| Jurnal | 17 entri, semuanya balance | Termasuk jurnal saldo awal & koreksi (lihat §6) |
| Piutang terbuka | 1 | Sisa Rp10.000 setelah cicilan Rp10.000 |
| Pengeluaran | 1 | Rp25.000 (bensin kurir), terikat shift → mengurangi kas laci |
| Shift | 1 tertutup + 1 terbuka | Shift tertutup: kas fisik = kas seharusnya (variance Rp0) |

Saldo akun utama (buku = fisik laci, terverifikasi lewat query):

```text
Kas Laci (1101)        = Rp200.000   (= uang awal shift yang sedang terbuka)
E-Wallet / QRIS (1111) = Rp30.000    (= seluruh penerimaan QRIS)
Piutang Usaha (1200)   = Rp10.000
Persediaan (1300)      = Rp1.257.000
Modal Owner (3100)     = Rp200.000 (kredit)
Prive / Draw (3200)    = Rp162.000
Trial balance          = 0.00
```

Angka dashboard saat login owner/manager (bukti uji HTTP nyata):

```text
revenue = 227000.00   profit = 98750.00   piutang = 10000.00   transaksi = 4
```

Kasir langsung punya shift terbuka dengan float `200000.00`, sehingga POS bisa
langsung dipakai tanpa membuka shift manual.

---

## 4. Skenario cek cepat

1. **Login owner** → `/dashboard` menampilkan pendapatan, laba, piutang, stok menipis.
2. **`/finance`** → kartu kas (Bank Rp0, Kas Laci Rp200.000, QRIS Rp30.000), COA
   diringkas 8 dari 27 akun (tombol "Tampilkan semua"), saldo dibaca sesuai sisi
   normal akun (Db/Kr), dan tab **Jurnal Umum** menampilkan 6 entri terbaru.
3. **`/reports`** → laporan harian: total penjualan, rincian per metode bayar, pengeluaran.
4. **`/customers`** → pelanggan demo dengan piutang berjalan; owner bisa write-off, manager tidak.
5. **Login kasir** → `/pos`: tambah barang, bayar sebagian (pilih pelanggan), cetak struk.
6. **Login kasir** → tutup shift dengan uang fisik berbeda → wajib isi alasan;
   selisih > Rp10.000 menuntut approver manager yang **bukan** kasir penutup.

---

## 5. Verifikasi akun lewat HTTP

```powershell
powershell -ExecutionPolicy Bypass -File scripts\verify-demo-accounts.ps1
```

Skrip melakukan alur nyata: ambil cookie CSRF → login tiap akun → `/auth/me` →
`/dashboard/summary` (owner/manager) → `/shifts/current` (kasir), lalu mencetak status
HTTP dan angkanya. Butuh server backend berjalan dengan `SANCTUM_STATEFUL_DOMAINS` yang
memuat origin pengujian (launcher resmi sudah mengaturnya).

Hasil terakhir: **keempat akun login 200**, `/auth/me` 200 dengan peran benar,
dashboard owner/manager 200, kasir melihat shift terbuka.

---

## 6. Catatan jujur

- **Jurnal koreksi pada tenant demo.** Tenant demo pernah dibuat sebelum dua bug
  akuntansi diperbaiki (pembayaran QRIS diklasifikasikan ke Kas Laci, dan cicilan
  piutang tidak terikat shift). Karena catatan finansial append-only, perbaikannya
  berupa jurnal koreksi, bukan penghapusan — itulah yang membuat jumlah entri 17,
  bukan 12. Tenant pilot/baru tidak memiliki koreksi ini karena kodenya sudah benar.
- **Reset data demo tidak bisa `DELETE`.** Untuk mulai bersih: buat database baru,
  lalu `php artisan migrate --force` + `php artisan db:seed --force` +
  `php artisan db:seed --class=DemoDataSeeder --force`.
- **Seeder tidak menebak laci.** Kalau satu cabang punya lebih dari satu kas laci,
  pengeluaran/cicilan tunai tidak ditempelkan ke shift mana pun
  (`cash_shift_id = null`) dan rekonsiliasi shift tidak terpengaruh — lebih baik
  terpisah daripada salah orang.
- **Angka demo bukan proyeksi bisnis.** Isinya hanya untuk menguji alur.