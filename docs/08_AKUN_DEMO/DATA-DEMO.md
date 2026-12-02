# Isi Data Demo — KONTER OS

Rincian data yang dibuat `DemoDataSeeder` beserta bukti angkanya.
Kredensial akun ada di [`README.md`](README.md).

---

## 1. Ringkasan objek

Tenant: **Konter Demo** (`01900000-0000-7000-8000-00000000d001`) — terpisah dari tenant
pilot, 2 cabang (`PUSAT`, `CABANG2`), 27 akun COA standar.

| Objek | Jumlah | Catatan |
|---|---|---|
| Pengguna | 4 | owner, manager, kasir, staff |
| Produk | 6 | 4 barang (aksesoris) + 2 jasa (pasang anti gores, servis ringan) |
| Stok | 4 baris + movement pembuka | Setiap saldo awal punya `stock_movements` sendiri (invariant INV-4) |
| Produk digital | 3 | Pulsa Telkomsel 10K & 25K, paket data 10 GB |
| Pelanggan | 3 | Nomor HP terenkripsi (`phone_enc`) + hash untuk pencarian |
| Transaksi | 4 | Tunai, QRIS, penjualan sebagian (piutang), dan 1 pembelian pulsa |
| Piutang terbuka | 1 | Sisa Rp10.000 setelah cicilan Rp10.000 |
| Pengeluaran | 1 | Rp25.000 (bensin kurir), terikat shift sehingga mengurangi kas laci |
| Shift | 1 tertutup + 1 terbuka | Shift tertutup: kas fisik = kas seharusnya (variance Rp0). Shift terbuka dimiliki **owner** agar akun demo utama bisa langsung memakai POS |

Semua transaksi dibuat lewat **service asli** (`SalesService`, `ShiftService`,
`ReceivableService`, `DigitalService`, `ExpenseService`), bukan INSERT manual. Karena itu
jurnal double-entry, mutasi stok, audit log, dan rekonsiliasi shift benar-benar terbentuk
seperti pemakaian nyata.

---

## 2. Saldo akun (buku = fisik laci)

Diverifikasi lewat query langsung ke `account_balances`:

```text
Kas Laci (1101)        = Rp200.000     (= uang awal shift yang sedang terbuka)
E-Wallet / QRIS (1111) = Rp30.000      (= seluruh penerimaan QRIS)
Piutang Usaha (1200)   = Rp10.000
Persediaan (1300)      = Rp1.257.000
Modal Owner (3100)     = Rp200.000 (sisi kredit)
Prive / Draw (3200)    = Rp162.000
Trial balance          = 0.00
```

Penjelasan singkat: uang awal shift Rp200.000 disetor owner sebagai modal; setelah shift
ditutup, sisa setelah uang awal shift berikutnya ditarik owner (Prive) — bukan angka hilang.

---

## 3. Perilaku yang bisa diamati dari data ini

1. **QRIS tidak masuk laci.** Penerimaan QRIS tercatat di E-Wallet (1111), bukan Kas Laci
   (1101). Kalau keduanya tercampur, saldo laci di buku akan lebih besar daripada uang fisik.
2. **Cicilan piutang tunai menambah isi laci.** Pelunasan piutang tunai terikat shift
   (`receivable_payments.cash_shift_id`) dan ikut dihitung saat tutup shift.
3. **Pengeluaran kas mengurangi expected cash.** Pengeluaran dari laci terikat shift
   (`expenses.cash_shift_id`).
4. **Satu laci satu shift terbuka.** Ditegakkan index unik parsial; membuka shift kedua pada
   laci yang sama ditolak.
5. **Saldo awal dijurnal.** Kas dan persediaan awal punya jurnal penyeimbang, sehingga
   neraca saldo tetap balance.
6. **Satu laci satu shift terbuka, dan pembukaan kedua ditolak dengan pesan jelas.** Ini
   dibuktikan lewat `scripts/e2e-shift.ps1`: membuka shift di laci yang sedang dipakai
   mengembalikan 409 berisi nama laci + nama pembuka + jam (bukan error SQL/500).

---

## 4. Catatan jujur

- **Ada jurnal koreksi pada tenant demo.** Tenant ini dibuat sebelum dua bug akuntansi
  diperbaiki: pembayaran QRIS diklasifikasikan ke Kas Laci, dan cicilan piutang belum
  terikat shift. Karena catatan finansial bersifat append-only, perbaikannya berupa jurnal
  koreksi, bukan penghapusan. Tenant pilot/baru tidak memiliki koreksi ini karena kodenya
  sudah benar.
- **Reset tidak bisa `DELETE`.** Untuk mulai bersih: buat database baru, lalu
  `php artisan migrate --force` + `php artisan db:seed --force` +
  `php artisan db:seed --class=DemoDataSeeder --force`.
- **Seeder tidak menebak laci.** Bila satu cabang punya lebih dari satu kas laci,
  pengeluaran/cicilan tunai tidak ditempelkan ke shift mana pun (`cash_shift_id = null`)
  dan rekonsiliasi shift tidak terpengaruh — lebih baik terpisah daripada salah orang.
- **Angka demo bukan proyeksi bisnis.** Isinya hanya untuk menguji alur aplikasi.
