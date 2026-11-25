# 06 — UI/UX & Design System Critique (KONTER OS)

Sumber yang dikritik: `docs/00_DISCOVERY/vision-input.md`
Khususnya Section 7 (UI/UX Direction), Section 4 (8 Modul), Section 6 (Workflow), Section 11 (Edge Cases), Section 12 (KPI).
Status dokumen ini: SPEC. Bukan moodboard. Semua angka token siap dipakai. Tanpa implementasi kode.

Aturan pembacaan:
- `[PERLU VERIFIKASI]` = angka atau asumsi yang belum diuji, wajib divalidasi di prototipe atau dengan kasir nyata.
- Semua rasio kontras dihitung dengan rumus WCAG 2.x relative luminance pada latar yang disebutkan.
- Ikon selalu disebut by name (Lucide atau Heroicons). Tidak ada emoji sebagai ikon di seluruh spesifikasi ini.

---

## 1. Verdict ringkas (skor 4/10)

1. Section 7 hanya memberi 4 baris arah + 10 item navigasi + 10 standar desain, sehingga seluruh keputusan yang menentukan apakah kasir cepat dan uang tidak hilang justru belum ada.
2. Instruksi "desktop-first untuk kasir & administrasi" benar untuk POS, tetapi salah untuk owner, karena owner memakai HP dan dokumen ini memperlakukan HP sebagai respons turunan, bukan permukaan utama.
3. Navigasi 10 item tumpang tindih tiga kali (Products vs Inventory, Purchases vs Finance, Transactions vs Reports) dan itu melanggar satu prinsip IA: satu sumber data, banyak tampilan, bukan banyak menu.
4. Celah paling mahal ada di pembayaran sebagian: dokumen menyebut piutang sebagai fitur tetapi tidak pernah mensyaratkan peringatan utang lama muncul di POS sebelum kasir menutup transaksi baru.
5. Nada arsitektur jaringan (Next.js, RBAC, audit trail, DECIMAL, stock movement) sudah senior, jadi 4/10 bukan karena teknologinya lemah, melainkan karena lapisan UI/UX masih 0 persen dan itulah lapisan yang dilihat kasir 8 jam sehari.

---

## 2. Temuan UI/UX kritis

Skala severity: CRITICAL (menyebabkan uang atau data hilang), HIGH (menyebabkan salah input atau kerja ulang), MEDIUM (menyebabkan friksi atau inkonsistensi), LOW (kosmetik).

| # | Severity | Temuan | Bukti (bagian vision-input) | Dampak ke kasir / owner | Perbaikan |
|---|---|---|---|---|---|
| 1 | CRITICAL | Pembayaran sebagian tidak punya syarat UI untuk memunculkan utang lama sebelum transaksi baru ditutup | §4.05, §6 Workflow A, §11 | Kasir menutup transaksi baru, piutang lama tidak tertagih, uang masuk tidak tercatat penuh. Ini skenario "uang hilang" nomor satu di dokumen sendiri | Wajib tempel pelanggan + banner piutang + panel bayar menampilkan Total, Dibayar, Sisa. Lihat §5 |
| 2 | CRITICAL | Tidak ada state offline atau partial, padahal dokumen mengakui koneksi bisa lambat | §7 "responsive untuk smartphone" | Kasir menekan Bayar, koneksi putus, status transaksi tidak jelas, risiko transaksi ganda atau stok tidak berkurang | State offline eksplisit: banner, antrean aksi, label "data terakhir disinkron 10:12", tombol Bayar menampilkan status sub-status. Lihat §7 |
| 3 | HIGH | Navigasi 10 item tumpang tindih: Products vs Inventory, Purchases vs Finance, Transactions vs Reports | §7 Navigasi, §4 | Owner bingung "harga produk diubah di mana", kasir membuka dua menu untuk satu tugas, kabar stok tidak satu tempat | Turunkan ke 7 item utama + submenu. Lihat §3 |
| 4 | HIGH | "Desktop-first" diberlakukan merata, termasuk permukaan owner | §7 Standar desain | Owner membuka laporan di HP, dapat tabel terpotong, scroll horizontal, angka tidak terbaca | Pisahkan: POS desktop-first, Ringkasan/Laporan/Piutang/Approval mobile-first. Lihat §8 |
| 5 | HIGH | Tidak ada spesifikasi keyboard POS, hanya frasa "akses cepat keyboard" | §7 | Target KPI 15 detik per transaksi tidak bisa dinilai, tidak bisa diuji, tidak bisa diperbaiki | Peta shortcut + aturan fokus + hitungan keystroke. Lihat §4 |
| 6 | HIGH | Tidak ada aturan kolom mana yang hanya boleh dilihat owner (harga modal, margin, nilai stok) | §3 RBAC, §4.03 | Staf atau pelanggan yang melihat layar bisa membaca harga modal dan margin; ini kebocoran bisnis, bukan sekadar kosmetik | Matriks kolom per peran + larangan render data tak berizin ke DOM. Lihat §6 |
| 7 | HIGH | Tidak ada spesifikasi struk: lebar kertas, informasi wajib, dan aturan cetak ulang | §4.02, §7 | Struk tidak konsisten antar printer, cetak ulang tanpa jejak memungkinkan manipulasi bukti pembayaran | Spesifikasi 58mm/80mm + audit cetak ulang. Lihat §11 |
| 8 | HIGH | Tidak ada aturan format uang dan angka | §7 (hanya "tabel: filter, sorting, pagination") | Angka rupiah rata kiri, satu kolom beda desimal, salah baca nominal, salah hitung kembalian | Token numerik: tabular-nums, rata kanan, format Rp, tanpa desimal. Lihat §10 |
| 9 | HIGH | Tidak ada aturan konfirmasi tindakan destruktif (void, refund, hapus) selain kata "konfirmasi" | §7, §11 | Void tidak beralasan, tanpa jejak, tanpa otorisasi; refund mengurangi kas tanpa penjelasan | Pola konfirmasi bertingkat: undo untuk reversibel, dialog + alasan + otorisasi untuk finansial. Lihat §7.7 |
| 10 | MEDIUM | State kosong tidak dibedakan antara pemakaian pertama dan hasil filter kosong | §7 "Empty/loading/error/success state dirancang" | Kasir menambah produk baru, muncul teks "tidak ada hasil", dikira sistem rusak | Tiga state kosong berbeda: first-use, cleared, no-results. Lihat §7 |
| 11 | MEDIUM | Barcode disebut sebagai fitur tetapi tidak diperlakukan sebagai input keyboard (scan wedge) | §4.02, §7 | Scan masuk ke input yang salah, fokus pindah, satu scan jadi dua baris | Barcode diposisikan sebagai sumber keystroke ke input pencarian. Lihat §4 |
| 12 | MEDIUM | Tidak ada spesifikasi densitas tabel dan kolom wajib per tabel | §7 | Tabel produk 150 baris di layar laptop hanya terlihat 8 baris, kasir terus scroll | Densitas 36px/44px, sticky header, kolom prioritas. Lihat §6 |
| 13 | MEDIUM | Tidak ada syarat aksesibilitas padahal toko berlampu terang dan ada layar kecil | §7 | Kontras rendah bikin angka tidak terbaca di bawah cahaya toko; kasir salah baca total | Token kontras terukur + alat verifikasi axe-core. Lihat §9 |
| 14 | LOW | "Tidak terlalu banyak card" benar, tetapi tidak ada alternatif struktur yang ditunjuk | §7 | Desain jatuh kembali ke grid card generik karena satu-satunya larangan tanpa pengganti | Struktur baris data + hairlane border + tabel. Lihat §6, §10 |

---

## 3. IA final + alasan perubahan

### 3.1 Verdict atas 3 tumpang tindih yang diminta dikritik

| Konflik | Verdict | Alasan | Keputusan |
|---|---|---|---|
| Products vs Inventory | Salah pisah. Produk adalah identitas barang (SKU, barcode, nama, kategori, harga). Stok adalah keadaan barang (on-hand, mutasi, opname, low-stock). Keduanya satu entitas dengan dua tampilan | Kasir mencari "harga produk" dan "stok produk" pada saat yang sama; memisahkannya memaksa dua menu untuk satu niat | Gabung jadi **Produk & Stok**, dengan tab: Daftar Produk, Kategori, Mutasi Stok, Opname, Alert Stok. Harga modal tetap di dalam Produk, tetapi kolomnya dikendalikan RBAC |
| Purchases vs Finance | Salah pisah pada level menu, benar pada level konsep. Pembelian adalah peristiwa stok masuk. Utang supplier adalah akibat keuangan | Alur dokumen sendiri (§6 Workflow B) berakhir di "update laporan pembelian" dan "catat utang supplier", artinya satu transaksi menyentuh dua domai | Pembelian masuk ke **Produk & Stok > Pembelian** (PO, penerimaan, supplier). Utang supplier dan pembayarannya tampil di **Keuangan > Utang Supplier**. Satu sumber data, dua tampilan |
| Transactions vs Reports | Bukan konflik, tetapi label tidak membedakan jenis data. Transaksi adalah log baris per baris (operasional, bisa dicari, bisa di-void). Laporan adalah agregat terhitung (analitik, bisa diekspor) | Menaruh "laporan penjualan" di dua tempat membuat owner ragu mana yang benar saat angkanya beda tipis karena waktu potong data | **Transaksi** = catatan (search, void, refund, cetak ulang nota). **Laporan** = perhitungan (harian, bulanan, profit, export). Keduanya tidak boleh berbagi satu menu |

Prinsip yang dipakai: **satu entitas data, banyak tampilan menurut niat, bukan satu menu per tabel database.** Navigasi akar organisasi bukanlah org chart internal dan bukan pula daftar tabel PostgreSQL pada Section 8.

### 3.2 Navigasi final (7 item utama + 1 utility)

| # | Label navigasi (sentence case) | Isi / submenu | Peran utama | Rute |
|---|---|---|---|---|
| 1 | Ringkasan | KPI hari ini, profit vs omzet, kas, stok menipis, piutang jatuh tempo, grafik penjualan, daftar tugas | Owner | `/dashboard` |
| 2 | Kasir | POS: pencarian, scan, keranjang, bayar, pembayaran sebagian, struk, parkir transaksi | Kasir, Owner | `/pos` |
| 3 | Transaksi | Daftar nota, detail, void, refund, retur, cetak ulang, riwayat pembayaran piutang | Kasir, Owner | `/transactions` |
| 4 | Produk & Stok | Produk, kategori, harga jual, harga modal (RBAC), barcode, mutasi stok, opname, alert stok, pembelian, supplier | Owner, Staff | `/products` |
| 5 | Pelanggan | Database pelanggan, riwayat beli, piutang per pelanggan, cicilan, jatuh tempo, pengingat | Owner, Kasir | `/customers` |
| 6 | Keuangan | Kas dan saldo, pengeluaran, ledger, buku kas, utang supplier, umur piutang, rekonsiliasi kas, profit | Owner | `/finance` |
| 7 | Laporan | Penjualan, profit, produk terlaris, stok, pengeluaran, piutang, export PDF/Excel, audit trail | Owner | `/reports` |
| U | Pengaturan (utility) | Profil toko, cabang, shift, user dan peran, pajak dan diskon, printer, backup, activity log | Owner | `/settings` |

Aturan yang mengikat struktur ini:
- **Pengaturan bukan item utama.** Ia utility di area akun (kanan atas desktop, drawer pada mobile). Ia tidak pernah ikut bersaing perhatian dengan Kasir.
- **Piutang punya dua pintu masuk, satu data.** Pintu per pelanggan di Pelanggan, pintu umur piutang perusahaan di Keuangan. Keduanya membaca tabel receivable yang sama. Ini bukan duplikasi menu, ini dua lensa.
- **Pembelian tidak punya menu utama sendiri.** Ia submenu di Produk & Stok karena hasil kerjanya adalah stok. Konsekuensi keuangannya muncul di Keuangan.
- **Hanya 4 item teratas yang boleh muncul untuk peran kasir.** Keuangan, Laporan, Pengaturan disembunyikan total dari sidebar kasir, bukan disabled.
- Kedalaman maksimum 3 level (`/products/purchases/receive`). Di atas itu, pecah jadi tab dalam halaman, bukan level baru.

### 3.3 Peta navigasi owner (HP) vs kasir (desktop)

| Konteks | Perangkat | Item terlihat | Pola navigasi | Alasan |
|---|---|---|---|---|
| Kasir | Desktop / laptop 1366-1920px | Kasir, Transaksi, Produk & Stok (lihat), Pelanggan | Sidebar tetap 240px, selalu terlihat, Kasir sebagai item teratas dan default landing | Strip kasir: utama 36-40px, tidak boleh memakan lebar keranjang; sidebar terlihat agar tidak tersembunyi di balik hamburger |
| Staff gudang | Desktop / tablet 768px | Produk & Stok, Transaksi (lihat) | Sidebar rail 64px ikon + label tooltip, atau rail penuh di tablet | Fokus kerja tunggal: stok masuk dan opname |
| Owner | HP 375-430px | Bottom nav 5: Ringkasan, Keuangan, Piutang (di dalam Pelanggan), Laporan, Menu | Bottom nav tetap (bukan hamburger), sisanya di drawer lewat "Menu" | Owner memeriksa, menyetujui, dan memutuskan; ia tidak mengetik nota di HP |
| Owner | Desktop 1440px | Semua 7 + Pengaturan | Sidebar 240px dengan grup: Operasional (Kasir, Transaksi), Katalog (Produk & Stok, Pelanggan), Bisnis (Keuangan, Laporan) | Pengelompokan tugas, bukan daftar flat 10 item |
| Owner | Tablet 768px | Semua 7 + Pengaturan | Sidebar rail 64px, konten 2 kolom | Titik tengah yang tidak dipaksa jadi HP dan tidak dipaksa jadi desktop |

Wayfinding wajib: item aktif ditandai teks gelap + indikator 3px di tepi + `aria-current="page"`. Judul halaman `<h1>` selalu sama persis dengan label menu yang membuka halaman itu. Breadcrumb muncul pada kedalaman 2 dan lebih. Tidak ada halaman yang tidak bisa menjawab "saya di mana, apa isi halaman ini, ke mana berikutnya".

---

## 4. POS keyboard-first

### 4.1 Prinsip

1. **Satu pemilik fokus.** POS tidak boleh punya dua kawasan yang bersaing menerima ketikan. Fokus rumah (home focus) adalah input pencarian/scan.
2. **Kembali ke fokus rumah setelah setiap mutasi keranjang.** Tambah item, ubah qty, hapus baris, tutup dialog, semua berakhir dengan fokus kembali ke input pencarian. Kasir bisa scan berikutnya tanpa melihat layar.
3. **Scan barcode adalah keyboard, bukan kamera.** Barcode reader USB bertindak sebagai wedge: mengetik deretan karakter lalu mengirim Enter. POS memperlakukan ini sebagai isi input pencarian. Aturan: Enter pada input pencarian menambah hasil teratas, mengosongkan input, fokus tetap.
4. **Enter tidak pernah memicu default browser.** Semua form POS memakai handler eksplisit. Tidak ada navigasi halaman tak sengaja.
5. **Mouse selalu opsional, tidak pernah wajib.** Setiap aksi di alur tanpa mouse punya jalur keyboard penuh. Tombol di layar tetap ada untuk pelatihan.
6. **Toast tidak boleh mencuri fokus.** Notifikasi dibacakan lewat `aria-live="polite"`, fokus tetap di tempat kasir bekerja.
7. **Pengurangan tanpa animasi.** Frekuensi tinggi (100+ kali per shift). Transisi hanya pada panel buka-tutup, durasi 150-200ms, `ease-out`, dan dimatikan oleh `prefers-reduced-motion`.

### 4.2 Alur tanpa mouse (happy path, 1 barang, tunai pas)

| Langkah | Aksi kasir | Respons sistem | Fokus setelahnya |
|---|---|---|---|
| 1 | Halaman Kasir dibuka | Input pencarian/scan otomatis fokus, kursor siap | Input pencarian |
| 2 | Scan barcode (reader mengetik + Enter) | Baris masuk keranjang, total diperbarui, badge angka tidak beranimasi, input dibersihkan | Input pencarian |
| 3 | Tekan F9 | Panel bayar terbuka, item pertama di fokus | Input jumlah tunai (terisi otomatis = total) |
| 4 | Enter (tunai pas) | Panel menampilkan kembalian Rp0 dengan label tegas | Tombol "Bayar & simpan" |
| 5 | Enter | Transaksi tersimpan, struk tercetak, panel tertutup, keranjang bersih | Input pencarian |

Hitungan: scan + 3 keystroke. Perkiraan waktu 4-6 detik. Target KPI 15 detik terlampaui 2-3 kali lipat dengan margin. `[PERLU VERIFIKASI]` waktu nyata diukur pada Tugas Uji 1.

Alur pencarian manual (barang tanpa barcode): ketik 3-4 huruf nama, tombol bawah 1-3 kali, Enter, F9, ketik nominal, Enter, Enter. Sekitar 9-11 keystroke, tetap di bawah 15 detik.

### 4.3 Tabel shortcut (12 utama, tidak lebih)

Prinsip: 12 tombol wajib hafal, sisanya ditemukan lewat `F1` dan `Ctrl+K`. Lebih dari 12 shortcut tidak akan dihafal kasir dan menjadi noise.

| Tombol | Aksi | Konteks | Catatan konflik |
|---|---|---|---|
| `F1` | Buka peta shortcut / bantuan kontekstual | Global POS | Ganti perilaku default browser |
| `F2` | Fokus ke input pencarian/scan | Global POS | Jalur pulih saat fokus tersesat |
| `F3` | Tempel / ganti pelanggan | Global POS | Memicu permintaan ringkasan piutang |
| `F4` | Diskon baris atau nota | Keranjang | Panel kecil, bukan modal layar penuh |
| `F5` | Parkir transaksi (simpan sementara) | Keranjang tidak kosong | Mengosongkan keranjang setelah konfirmasi ringan |
| `F6` | Daftar transaksi diparkir | Global POS | Memilih memulihkan keranjang |
| `F7` | Batalkan transaksi berjalan | Keranjang tidak kosong | Hanya membatalkan keranjang, bukan nota tersimpan |
| `F8` | Panel metode bayar (tunai, non-tunai, sebagian) | Keranjang tidak kosong | Pemicu utama pembayaran sebagian |
| `F9` | Buka / lanjut ke pembayaran | Keranjang tidak kosong | Tombol tercepat yang paling sering dipakai |
| `F10` | Cetak ulang struk terakhir | Global POS | Wajib izin `transaction.receipt.reprint` |
| `Enter` | Tambah hasil teratas / konfirmasi langkah berikut | Sesuai panel | Satu arti per konteks, diumumkan di panel |
| `Esc` | Tutup panel / bersihkan input | Panel atau input | Tidak pernah membatalkan transaksi tanpa konfirmasi |

Navigasi dan edit keranjang (tanpa tombol fungsi):

| Tombol | Aksi |
|---|---|
| `ArrowUp` / `ArrowDown` | Pindah baris keranjang yang aktif |
| `+` / `-` atau `ArrowRight` / `ArrowLeft` | Ubah qty baris aktif (langsung, tanpa dialog) |
| `Shift+Delete` | Void baris aktif (konfirmasi ringan + alasan opsional) |
| `Ctrl+Z` | Batalkan mutasi keranjang terakhir (undo, bukan void nota) |
| `Alt+1` sampai `Alt+9` | Lompat ke kategori cepat (pulsa, paket data, aksesoris, kartu perdana, jasa, token listrik, voucher, lainnya) |
| `Ctrl+K` | Command palette: lompat ke halaman, cari pelanggan, cari nota |
| `Ctrl+Enter` | Bayar & simpan (jalur cepat dari panel bayar) |

Shortcut yang sengaja TIDAK dipakai: `F11` dan `F12` (bentrok fullscreen dan devtools browser), `Ctrl+P` (bentrok print dialog; cetak dijalankan dari alur bayar), dan huruf tunggal tanpa modifier untuk aksi destruktif (mencegah keystroke tak sengaja menghapus data).

### 4.4 Aturan fokus (spesifikasi)

| Aturan | Ketentuan |
|---|---|
| Fokus rumah | Input pencarian/scan. `autofocus` saat halaman Kasir siap. |
| Kembalinya fokus | Setelah add, edit qty, void, tutup panel, tutup dialog, tutup toast, fokus kembali ke fokus rumah kecuali dialog meminta input lanjutan. |
| Fokus di dialog | Terperangkap di dalam dialog, `Esc` menutup, fokus kembali ke elemen pemicu saat ditutup. |
| Fokus terlihat | `:focus-visible` dengan outline 2px, offset 2px, warna `--border-focus` (kontras 5.75:1 pada surface-0). Ring tidak pernah dihapus. |
| Fokus dan async | Tambah item yang gagal tidak memindahkan fokus. Fokus hanya berubah setelah keberhasilan, dan tetap kembali ke fokus rumah. |
| Urutan tab | Pencarian, daftar keranjang, aksi baris, panel total, tombol bayar. Urutan logis dari atas ke bawah, tanpa jebakan tab. |
| Skip link | Tautan "Lompat ke keranjang" di awal halaman untuk pengguna keyboard dan screen reader. |
| Anti-double-submit | Tombol Bayar menjadi `aria-busy="true"` dan non-aktif selama permintaan berlangsung, dengan lebar tetap. Mencegah transaksi ganda (Section 11). |

---

## 5. Alur pembayaran sebagian & peringatan utang

Ini bagian yang paling sering membuat uang hilang. Rancangan di bawah menyasar tepat masalah itu.

### 5.1 Aturan mengikat

1. **Pembayaran sebagian mensyaratkan pelanggan tertempel.** Utang tanpa identitas tidak bisa ditagih. Jika kasir memilih pembayaran sebagian tanpa pelanggan, sistem memblokir dengan pesan: "Pembayaran sebagian butuh pelanggan. Tempel pelanggan sekarang (F3)."
2. **Peringatan utang muncul sebelum bayar, bukan sesudah.** Saat pelanggan ditempel pada POS, sistem mengambil ringkasan piutang terbuka pelanggan itu dan menampilkannya sebagai banner di area keranjang, sebelum kasir menutup transaksi.
3. **Sisa tidak pernah disembunyikan.** Struk, daftar transaksi, dan dashboard semuanya menampilkan "Sisa piutang" sebagai kolom, bukan catatan kaki.
4. **Piutang adalah neraca, bukan kas.** Pembayaran sebagian menambah pendapatan tertagih penuh, tetapi kas hanya bertambah sebesar uang yang benar-benar diterima. UI harus memisahkan dua angka ini di panel keuangan.
5. **Pelunasan mengalokasi ke nota tertua lebih dulu (FIFO), dengan override manual.** Setiap pembayaran menghasilkan penerimaan struk dan entri kas sendiri.

### 5.2 Banner peringatan utang di POS

Konten banner saat pelanggan ditempel (contoh format, bukan implementasi):

```
Pelanggan: Siti Aminah
Piutang terbuka: Rp350.000 dari 2 nota
Jatuh tempo: 1 nota lewat 3 hari, 1 nota jatuh tempo hari ini
[Bayar piutang]   [Lanjut transaksi]
```

Aturan visual:
- Warna banner mengikuti umur piutang. Umur 0-30 hari: info (biru `#1F5FA8`, kontras 5.59:1 pada latar `#E7F0FA`). Umur 31-60 hari: warning (amber `#8A5300`, 5.66:1 pada `#FDF1DC`). Umur lebih dari 60 hari: danger (merah `#B3261E`, 5.58:1 pada `#FBE9E8`).
- Warna tidak pernah menjadi satu-satunya pembawa arti. Setiap tingkat disertai ikon Lucide (`Info`, `TriangleAlert`, `CircleAlert`) dan teks umur hari.
- Banner tidak modal dan tidak memblokir. Kasir boleh melanjutkan. Sistem tidak boleh membiarkan kasir menutup transaksi baru seolah pelanggan bersih tanpa kasir melihat peringatan (banner yang tidak pernah bisa ditutup tanpa aksi, bukan toast yang lewat).

### 5.3 Panel bayar pada pembayaran sebagian

| Baris | Isi | Aturan |
|---|---|---|
| Total belanja | Jumlah nota ini | Rata kanan, tabular-nums, tebal |
| Utang lama | Sisa piutang terbuka pelanggan | Muncul hanya jika ada, dalam warna danger bila lewat jatuh tempo |
| Dibayar sekarang | Input jumlah | Fokus otomatis, terisi = total (bisa diturunkan) |
| Sisa jadi piutang | Total belanja + utang lama, dikurangi dibayar | Dihitung langsung saat mengetik, rata kanan, label tegas |
| Metode | Tunai, non-tunai, campuran | Segmented control, satu selalu terpilih |
| Jatuh tempo sisa | Tanggal | Default Hari ini + 14 hari, bisa diubah |

Aturan validasi: Dibayar tidak boleh melebihi total belanja (kelebihan uang pada pembayaran sebagian adalah salah input, bukan kembalian). Dibayar minimal Rp0 dan maksimal total. Jika Dibayar sama dengan total, panel berubah menjadi lunas dan field jatuh tempo hilang.

### 5.4 Status yang harus dibedakan (mencegah salah hitung)

Penting: status transaksi dan status pembayaran adalah dua hal berbeda (Section 8 prinsip 7). UI harus menampilkan keduanya, bukan menggabungkannya.

| Kolom tampilan | Arti | Contoh nilai |
|---|---|---|
| Status | Keadaan transaksi | Selesai, Dibatalkan, Refund sebagian |
| Pembayaran | Keadaan uang nota | Lunas, Sebagian, Belum bayar |
| Sisa piutang | Uang yang belum diterima | Rp175.000 |
| Umur piutang | Sudah berapa lama mengendap | 12 hari |

### 5.5 Riwayat pembayaran piutang (halaman Pelanggan dan Transaksi)

Daftar pembayaran menampilkan: Tanggal, Nomor penerimaan, Nomor nota yang dilunasi, Jumlah, Metode, Kasir, Shift, Sisa setelah pembayaran. Setiap baris punya aksi "Cetak tanda terima". Tidak ada aksi "hapus". Koreksi dilakukan dengan entri pembalik, bukan penghapusan (Section 11: perubahan histori tidak boleh diam-diam).

### 5.6 Apa yang dicegah, secara konkret

| Skenario cacat | Mekanisme pencegahan |
|---|---|
| Kasir menutup transaksi baru, lupa piutang lama pelanggan | Banner piutang saat pelanggan ditempel, wajib terlihat sebelum panel bayar |
| Kasir mencatat pendapatan penuh sebagai kas padahal baru sebagian dibayar | Pemisahan tegas di ringkasan: "Tertagih" (accrual) vs "Kas diterima", dengan definisi di tooltip |
| Pembayaran sebagian tanpa identitas | Blokir: pelanggan wajib ada |
| Cicilan masuk ke nota yang salah | FIFO default (nota tertua), override manual berjejak audit |
| Utang lunas tetapi masih tampil terbuka | Status pembayaran dihitung dari jumlah pembayaran terkait, bukan flag manual |

---

## 6. Pola tabel & RBAC kolom

### 6.1 Densitas dan kerangka

| Parameter | Nilai | Alasan |
|---|---|---|
| Tinggi baris padat | 36px | Desktop kasir, memuat lebih banyak baris per layar |
| Tinggi baris nyaman | 44px | Perangkat sentuh, memenuhi target sentuh |
| Tinggi header | 40px, `position: sticky; top: 0` | Kolom tetap terbaca saat scroll |
| Padding sel | 8px horizontal, 8px vertikal (padat) / 12px (nyaman) | Ritme 8pt |
| Kolom identitas | Kolom pertama `position: sticky; left: 0` pada tabel lebar | Baris tetap punya nama saat scroll horizontal di desktop, tapi di HP tidak ada scroll horizontal sama sekali |
| Lebar tabel | `width: 100%`, `table-layout: fixed` | Mencegah kolom melompat antar render |
| Pagination | 25 / 50 / 100, menampilkan "1-25 dari 340" | Pengguna butuh posisi stabil dan nomor halaman, bukan infinite scroll |
| Sort | Tombol di `<th>`, `aria-sort="ascending|descending|none"` | Aksesibel dan jelas |
| Filter | Chip filter aktif + "Bersihkan semua", facet hanya menampilkan nilai yang mengembalikan hasil | Menghindari filter yang menghasilkan nol baris |

Tidak ada tabel yang mengizinkan scroll horizontal di lebar 375px. Jika kolom tidak muat, gunakan mode kartu prioritas (lihat §8.3).

### 6.2 Kolom wajib per tabel + pengendali RBAC

Harga modal, margin, nilai stok, dan profit adalah data sensitif. Aturannya: **kolom sensitif tidak dikirim ke klien untuk peran yang tidak berizin.** Menyembunyikan dengan CSS adalah kebocoran, bukan pengamanan.

Tabel Produk (kolom dan perataan)

| Kolom | Rata | Terlihat oleh | Catatan |
|---|---|---|---|
| Checkbox pilih | kiri | Owner, Staff | Bulk action |
| Nama produk | kiri | Semua | Kolom identitas, sticky |
| SKU | kiri | Semua | Mono |
| Barcode | kiri | Semua | Mono |
| Kategori | kiri | Semua | Chip teks, bukan warna saja |
| Stok | kanan | Semua | Tabular, satuan unit di header |
| Satuan | kiri | Semua | pcs, unit, paket |
| Harga jual | kanan | Semua | Tabular, Rp |
| Harga modal | kanan | **Owner saja** | Tidak dirender untuk kasir dan staff |
| Margin | kanan | **Owner saja** | Tidak dirender untuk kasir dan staff |
| Nilai stok (stok x modal) | kanan | **Owner saja** | Tidak dirender untuk kasir dan staff |
| Status | kiri | Semua | Aktif, Nonaktif, Habis |
| Aksi | kanan | Sesuai peran | Menu baris, item destruktif di dalam menu |

Tabel Transaksi

| Kolom | Rata | Terlihat oleh |
|---|---|---|
| Nomor nota | kiri | Semua |
| Waktu | kiri | Semua |
| Kasir | kiri | Owner, Staff |
| Pelanggan | kiri | Semua (Umum bila tanpa pelanggan) |
| Jumlah item | kanan | Semua |
| Total | kanan | Semua |
| Dibayar | kanan | Semua |
| Sisa piutang | kanan | Semua |
| Profit nota | kanan | **Owner saja** |
| Metode | kiri | Semua |
| Status | kiri | Semua |
| Pembayaran | kiri | Semua |
| Aksi | kanan | Void dan refund hanya Owner, atau Kasir dengan izin + PIN |

Tabel Mutasi Stok

| Kolom | Rata | Terlihat oleh |
|---|---|---|
| Waktu | kiri | Semua |
| Produk | kiri | Semua |
| Tipe mutasi | kiri | Semua (Masuk, Keluar, Penyesuaian, Opname) |
| Qty | kanan | Semua |
| Saldo setelah | kanan | Semua |
| Referensi | kiri | Semua (nomor nota, nomor PO) |
| Nilai modal pergerakan | kanan | **Owner saja** |
| User | kiri | Owner hanya |

Tabel Piutang

| Kolom | Rata | Terlihat oleh |
|---|---|---|
| Pelanggan | kiri | Semua |
| Nomor nota | kiri | Semua |
| Tanggal | kiri | Semua |
| Jatuh tempo | kiri | Semua |
| Total nota | kanan | Semua |
| Dibayar | kanan | Semua |
| Sisa | kanan | Semua |
| Umur (hari) | kanan | Semua, diwarnai per tingkat |
| Telepon | kiri | Kasir, Owner (untuk menagih) |
| Aksi (catat pembayaran) | kanan | Kasir, Owner |

### 6.3 Bulk action

- Checkbox header dengan keadaan `indeterminate` saat sebagian terpilih.
- Bilah aksi kontekstual muncul saat ada pilihan: "3 dipilih: Aktifkan, Nonaktifkan, Ubah kategori, Ekspor". Teks jumlah pilihan diumumkan lewat `aria-live="polite"`.
- Pilihan tidak bertahan antar halaman kecuali ada label eksplisit "3 dipilih dari seluruh 340 baris".
- Aksi destruktif pada bulk (nonaktifkan, hapus) selalu lewat dialog dengan jumlah yang disebutkan dan menampilkan contoh nama.

### 6.4 State tabel

Setiap tabel punya: baris skeleton (bukan spinner tengah yang menggeser tata letak), empty (first-use vs filter kosong, berbeda), error (+ Retry), dan partial (sebagian baris gagal dimuat, ditandai di baris yang gagal dengan tombol muat ulang baris).

---

## 7. Matriks state per layar inti

Kode state: `L` loading, `E1` empty first-use, `E2` empty hasil filter, `ER` error, `P` partial/offline, `S` success, `K` konfirmasi destruktif.

### 7.1 Dashboard / Ringkasan

| State | Perilaku |
|---|---|
| L | Skeleton kartu KPI (angka besar + label), skeleton grafik dengan tinggi tetap, skeleton daftar piutang. Menahan tata letak agar CLS nol. Bukan spinner tengah halaman. |
| E1 | First-use, belum ada transaksi sama sekali: "Belum ada penjualan hari ini." Aksi tunggal "Buka Kasir". Sekunder "Lihat contoh laporan" (data contoh jelas berlabel contoh, tidak masuk analitik). |
| E2 | Tidak berlaku di dashboard (tidak ada filter yang bisa mengosongkan seluruh halaman). Filter periode yang mengosongkan satu kartu memakai pesan kartu kosong terlokalisasi. |
| ER | Kartu gagal menampilkan pesan di dalam kartu: "Tidak bisa memuat penjualan. Periksa koneksi. [Coba lagi]". Satu kartu gagal tidak menghancurkan halaman. |
| P | Banner tipis di atas: "Data terakhir disinkron 10:12. Sebagian angka mungkin belum terbaru." Angka tetap tampil dengan label waktu. Offline: banner kuning, aksi tulis dinonaktifkan dengan alasan. |
| S | KPI utama paling menonjol: Hari ini, omzet, profit (bukan omzet saja), jumlah transaksi, saldo kas, piutang jatuh tempo. Angka besar tabular-nums. |
| K | Tidak ada aksi destruktif di dashboard. |

### 7.2 Kasir / POS

| State | Perilaku |
|---|---|
| L | Keranjang kosong dengan skeleton baris produk terlaris. Input pencarian siap fokus sejak awal, tidak menunggu data. Jangan blokir input. |
| E1 | "Keranjang kosong. Scan barcode atau ketik nama produk." Menampilkan 8 produk terlaris atau terakhir dijual sebagai pintu masuk cepat. |
| E2 | Pencarian tanpa hasil: "Tidak ada produk untuk 'kas'. Cek ejaan, atau [Tambah produk baru]" (jika berizin) dan "Cari di semua kategori". Bukan halaman mati. |
| ER | Gagal menyimpan transaksi: panel bayar tetap terbuka, isi tidak hilang, pesan "Transaksi belum tersimpan. [Coba lagi]". Stok tidak berkurang. Tidak ada transaksi setengah jadi. |
| P | Offline saat bayar: tombol Bayar menampilkan "Menunggu koneksi", transaksi masuk antrean lokal, status baris "Menunggu sinkron". Struk diberikan dengan penanda "Belum tersinkron". Saat kembali online, antrean diproses dan status diperbarui. |
| S | Setelah simpan: panel ringkas "Nota INV-20261125-0007 tersimpan. Kembalian Rp25.000." Aksi "Cetak struk" (F10), "Transaksi baru" (fokus kembali ke pencarian). |
| K | Void baris dari keranjang (reversibel sebelum simpan): konfirmasi ringan + undo 10 detik. Batal seluruh keranjang (F7): dialog dengan ringkasan jumlah item dan total, karena membuang banyak kerja. |

### 7.3 Produk & Stok

| State | Perilaku |
|---|---|
| L | Skeleton baris tabel sesuai lebar kolom (nama, SKU, stok, harga). Header tabel tetap terlihat. |
| E1 | "Belum ada produk. Tambahkan produk pertama, atau impor dari Excel." Aksi tunggal "Tambah produk". Sekunder "Unduh template impor". |
| E2 | "Tidak ada produk untuk filter: Kategori Aksesoris, Stok habis." Aksi "Bersihkan filter". Menyebut filter mana yang mengosongkan. |
| ER | "Tidak bisa memuat daftar produk. [Coba lagi]". Filter dan nilai pencarian tetap tersimpan. |
| P | Sebagian baris gagal dimuat: baris yang gagal diganti placeholder dengan tombol "Muat ulang baris". Sisa tabel tetap dipakai. Harga modal yang tidak berizin tidak dirender sama sekali. |
| S | Tabel penuh dengan sticky header, kolom uang rata kanan tabular, chip status, aksi baris di menu `MoreHorizontal`. |
| K | Nonaktifkan produk: dialog ringan. Hapus produk yang punya riwayat transaksi: dilarang, hanya nonaktifkan. Hapus permanen hanya untuk produk tanpa pergerakan, dialog ketik nama produk untuk konfirmasi. |

### 7.4 Transaksi

| State | Perilaku |
|---|---|
| L | Skeleton baris nota. Filter periode terlihat tapi non-aktif sampai data tiba. |
| E1 | "Belum ada transaksi. Nota akan muncul di sini setelah penjualan pertama." Aksi "Buka Kasir". |
| E2 | "Tidak ada nota pada 25 Nov 2026 dengan status Dibatalkan." Aksi "Bersihkan filter". |
| ER | "Tidak bisa memuat transaksi. [Coba lagi]". |
| P | Nama kasir atau profit gagal dimuat untuk sebagian baris: kolom itu ditandai "tidak termuat", baris lain tetap tampil. |
| S | Daftar nota dengan total dan sisa piutang rata kanan, status dan pembayaran terpisah, aksi detail, cetak ulang, void, refund. |
| K | Void nota terkonfirmasi: dialog wajib, pilih alasan (Salah input, Pelanggan batal, Barang tidak sesuai, Lainnya) + catatan bebas, wajib otorisasi PIN owner atau supervisor, menampilkan pratinjau dampak (stok dikembalikan berapa, kas berkurang berapa). Refund: alur serupa + pilih metode pengembalian. Cetak ulang: dialog dengan alasan, hasil cetak bertanda "SALINAN". |

### 7.5 Keuangan

| State | Perilaku |
|---|---|
| L | Skeleton kartu saldo kas, kartu arus kas, skeleton baris ledger, skeleton grafik. |
| E1 | "Belum ada catatan keuangan. Mulai dengan mencatat saldo kas awal." Aksi "Catat saldo awal". |
| E2 | Periode tanpa pergerakan: "Tidak ada pergerakan kas pada rentang ini." Aksi "Perluas rentang". |
| ER | "Tidak bisa memuat buku kas. [Coba lagi]". Tidak menampilkan saldo lama sebagai saldo baru. |
| P | Saldo kas menampilkan label "Per 25 Nov 2026, 10:12, belum termasuk 2 transaksi menunggu sinkron". Selisih rekonsiliasi ditampilkan sebagai angka terpisah, tidak disembunyikan. |
| S | Ringkasan: tertagih, kas diterima, pengeluaran, utang supplier, saldo kas, selisih rekonsiliasi. Definisi tiap angka ada di tooltip agar "omzet bukan keuntungan" tidak tertukar (Section 2). |
| K | Tutup shift atau rekonsiliasi kas: dialog yang menampilkan saldo sistem, input saldo fisik, dan selisih. Selisih wajib diberi catatan. Tidak bisa ditutup tanpa mengisi. |

### 7.6 Piutang (Pelanggan)

| State | Perilaku |
|---|---|
| L | Skeleton baris piutang dan skeleton kartu total. |
| E1 | "Belum ada piutang. Piutang muncul otomatis saat penjualan dibayar sebagian." Aksi "Buka Kasir". |
| E2 | "Tidak ada piutang dengan umur lebih dari 60 hari." Aksi "Bersihkan filter". |
| ER | "Tidak bisa memuat daftar piutang. [Coba lagi]". |
| P | "3 piutang menunggu sinkron" ditampilkan saat offline, tidak dihitung dalam total sampai tersinkron. |
| S | Baris per nota dengan sisa, umur hari berwarna per tingkat, tombol "Catat pembayaran" dan "Hubungi" (tautan telepon atau WhatsApp). |
| K | Catat pembayaran: konfirmasi ringan yang menampilkan jumlah, nota yang dilunasi (FIFO default), dan sisa setelahnya. Hapus piutang: dilarang. Koreksi lewat pembalik. |

### 7.7 Pola konfirmasi destruktif (menggantikan alert browser)

Aturan pemilihan pola berdasarkan reversibilitas dan bobot finansial.

| Tingkat | Kapan | Pola | Contoh |
|---|---|---|---|
| T0 | Reversibel, dampak kecil | Langsung lakukan + toast undo 10 detik | Hapus baris keranjang sebelum simpan, hapus filter |
| T1 | Reversibel, dampak sedang | Dialog ringan satu langkah | Nonaktifkan produk, parkir keranjang |
| T2 | Irreversibel atau finansial | Dialog wajib: judul menyebut objek, ringkasan dampak, pilih alasan, catatan, tombol destruktif berwarna danger dengan label kata kerja spesifik ("Batalkan nota", bukan "OK") | Void nota tersimpan, refund |
| T3 | Sangat berisiko | Dialog + otorisasi ulang (PIN owner) + konfirmasi ketik nama atau nomor nota | Hapus produk permanen, tutup shift dengan selisih besar, pulihkan backup |

Larangan: `window.alert`, `window.confirm`, `window.prompt`. Tombol destruktif tidak pernah menjadi tombol default saat dialog membuka fokus. Fokus awal di dialog diletakkan pada aksi aman (Batal), dan tombol destruktif diberi `aria-describedby` yang menjelaskan akibat.

---

## 8. Responsive rules 375 / 768 / 1440 (+ mana mobile-first)

### 8.1 Verdict atas "desktop-first"

Dokumen mengatakan desktop-first untuk semuanya. Itu setengah benar. Aturannya harus dipisah per permukaan:

| Permukaan | Orientasi desain | Alasan |
|---|---|---|
| Kasir / POS | **Desktop-first** (didesain di 1440, lalu disederhanakan untuk tablet) | Kasir memakai PC atau laptop di depan pelanggan. Keranjang dan panel bayar butuh ruang. Ini satu-satunya permukaan yang pantas desktop-first |
| Ringkasan, Laporan, Piutang, Approval | **Mobile-first** (didesain di 375, lalu diperkaya di 1440) | Owner memakai HP, kadang sambil berdiri di toko |
| Produk & Stok, Keuangan | **Tablet-first** (768), naik ke 1440, turun ke 375 sebagai baca-saja | Pengelolaan stok sering di tablet, tapi tetap harus bisa dilihat owner di HP |
| Setup, impor, rekonsiliasi, editor diskon | Desktop-first | Tugas administratif volume besar memang di desktop |

### 8.2 Apa yang WAJIB jalan di 375px

| Prioritas | Fitur | Ketentuan di 375px |
|---|---|---|
| Harus (P0) | Ringkasan KPI | 1 kolom, KPI utama paling atas, angka ≥28px tabular |
| Harus (P0) | Laporan harian dan bulanan | 1 kolom, grafik diganti ringkasan angka + sparkline, tombol ekspor |
| Harus (P0) | Piutang dan umur piutang | Daftar kartu, filter umur sebagai segmented control, tombol catat pembayaran |
| Harus (P0) | Approval (void, refund, diskon di luar batas) | Daftar item dengan detail di bottom sheet, tombol setujui atau tolak |
| Harus (P0) | Cek stok | Pencarian, hasil sebagai kartu, tanpa tabel |
| Harus (P0) | Riwayat transaksi | Daftar kartu ringkas, detail di bottom sheet |
| Sebaiknya (P1) | Kasir mode HP | Hanya untuk pemakaian darurat, keranjang disederhanakan, tombol Bayar menempel bawah |
| Tidak untuk 375 | Setup, impor massal, editor diskon rumit, rekonsiliasi | Tampilkan pesan "Lakukan di layar lebih besar" dengan alasan, bukan tata letak rusak |
| Tidak sama sekali | Tabel lebar dengan scroll horizontal | Dilarang |

### 8.3 Pola tabel besar di HP (kolom prioritas, bukan scroll horizontal)

Aturan: pada lebar kurang dari 768px, tabel berubah menjadi daftar kartu. Pilih maksimum 3 kolom prioritas per konteks.

| Tabel | 3 kolom prioritas di HP | Di dalam bottom sheet (sisanya) |
|---|---|---|
| Produk | Nama, Harga jual, Stok | SKU, barcode, kategori, satuan, status, harga modal (owner) |
| Transaksi | Waktu, Pelanggan atau Umum, Total | Nomor nota, kasir, metode, status, pembayaran, sisa, profit (owner) |
| Piutang | Pelanggan, Sisa, Umur hari | Jatuh tempo, nomor nota, total, dibayar, riwayat pembayaran |
| Mutasi stok | Waktu, Produk, Qty | Tipe, saldo, referensi, nilai modal (owner) |

Ketentuan kartu: tiap kartu adalah satu target tap utuh berukuran minimal 44px tinggi, judul kiri, angka uang kanan, status sebagai chip teks. Kartu tidak memakai chevron dekoratif; kehadiran baris detail ditandai dengan area kartu yang bisa ditekan dan label tersembunyi untuk screen reader.

### 8.4 Aturan anti-overflow

| Larangan | Aturan pengganti |
|---|---|
| Lebar tetap lebih besar dari 375px (`w-[520px]`) | Lebar dalam persen atau `max-width` dengan `width: 100%` |
| Scroll horizontal pada halaman apa pun | Semua kontainer `overflow-x: clip`, grid/flex dengan `min-width: 0`, tabel menjadi kartu di bawah 768px |
| Form dua kolom di HP | Selalu satu kolom; kecuali satu baris logis (Kota / Kode pos) |
| Gambar atau tabel lebar tanpa pembatas | `max-width: 100%`, `height: auto` |
| Teks panjang memaksa lebar | `overflow-wrap: anywhere` pada nama barang dan catatan |
| Tombol penting tersembunyi di bawah keyboard | Bar aksi bawah `position: sticky`, memperhitungkan `safe-area-inset-bottom` |

### 8.5 Target sentuh

Minimum 44 x 44 px untuk semua kontrol interaktif di perangkat sentuh (WCAG 2.2 tingkat minimum 24px, target kami 44px). Ikon 20px atau 24px di dalam hit area berpadding. Jarak antar target minimal 8px. Di mode padat desktop, tinggi visual boleh 32px, tetapi hit area tetap dipadatkan sepanjang tidak mengurangi keterbacaan cursor.

### 8.6 Titik putus

| Nama | Lebar | Perubahan |
|---|---|---|
| `xs` | 375px | 1 kolom, bottom nav 5 item, tabel jadi kartu, sidebar disembunyikan |
| `sm` | 480px | KPI boleh 2 kolom |
| `md` | 768px | Sidebar rail 64px atau sidebar penuh, grid 2 kolom, tabel kembali sebagai tabel ringkas |
| `lg` | 1024px | Sidebar 240px penuh, 2-3 kolom |
| `xl` | 1440px | Kontainer maksimum 1320px + gutter 24px, KPI 4-5 kolom, panel keranjang POS + panel bayar berdampingan |

---

## 9. Aksesibilitas & kriteria kontras (+ cara verifikasi)

### 9.1 Kontras (angka terukur)

Semua rasio dihitung terhadap latar yang disebut. Latar utama adalah surface-0 `#F7F8F7` dan kartu `#FFFFFF`.

| Pasangan | Rasio | Status |
|---|---|---|
| Teks utama `#101614` pada surface-0 | 17.20:1 | AAA |
| Teks utama pada putih | 18.31:1 | AAA |
| Teks sekunder `#3F4A45` pada surface-0 | 8.66:1 | AAA |
| Teks muted `#5F6B66` pada surface-0 | 5.22:1 | AA |
| Teks navigasi nonaktif `#8A948F` pada surface-0 | 2.94:1 | Hanya untuk keadaan nonaktif, tidak untuk informasi |
| Brand `#0E6E64` pada putih | 6.12:1 | AA (teks dan tautan) |
| Teks putih pada tombol brand | 6.12:1 | AA |
| Brand hover `#0A544C` pada putih | 8.80:1 | AAA |
| Success `#146B3D` pada `#E6F4EC` | 5.79:1 | AA |
| Warning `#8A5300` pada `#FDF1DC` | 5.66:1 | AA |
| Danger `#B3261E` pada `#FBE9E8` | 5.58:1 | AA |
| Info `#1F5FA8` pada `#E7F0FA` | 5.59:1 | AA |
| Border kuat `#7E8C86` pada putih | 3.51:1 | Lolos non-teks 3:1 |
| Border kuat pada surface-0 | 3.30:1 | Lolos non-teks 3:1 |
| Border kuat pada surface-2 | 3.12:1 | Lolos non-teks 3:1 |
| Ring fokus `#0E6E64` pada surface-0 | 5.75:1 | Lolos non-teks 3:1 |
| Angka negatif piutang `#A3211B` pada putih | 7.53:1 | AA |
| Angka tabular `#1F2A26` pada surface-0 | 13.92:1 | AAA |
| Border dekoratif `#E2E6E3` pada putih | 1.26:1 | Dekoratif hanya, tidak pernah membawa arti atau batas yang harus dikenali |
| Border dekoratif `#E2E6E3` pada surface-0 | 1.18:1 | Idem, garis hiasan saja |
| Teks sekunder `#5F6B66` pada latar terpilih `#E1F0EC` | 4.73:1 | AA untuk teks di baris terpilih |

Catatan pemakaian di toko berlampu terang: token `text-muted` (5.22:1) adalah batas bawah yang diizinkan untuk teks informatif. Jangan pakai `text-disabled` untuk menyampaikan informasi apa pun, karena itu hanya untuk keadaan nonaktif.

### 9.2 Fokus terlihat

- Ring fokus: outline 2px solid `--border-focus` dengan offset 2px.
- Pada latar berisi brand teal, ring luar putih 2px plus ring dalam teal, agar tetap terlihat.
- Ring tidak pernah dihapus dan tidak pernah diganti `outline: none` tanpa pengganti.
- `:focus-visible` dipakai, bukan `:focus`, agar klik mouse tidak memunculkan ring.

### 9.3 Label, error, dan pengumuman

- Setiap input punya `<label for>` permanen. Placeholder hanya petunjuk format, tidak pernah menjadi label.
- Error: `aria-invalid="true"`, `aria-describedby` menunjuk id pesan error dan helper, pesan error `role="alert"`, fokus dipindah ke ringkasan error saat submit gagal.
- Error tidak pernah hanya warna: selalu ikon Lucide (`TriangleAlert`) + teks.
- Perubahan jumlah keranjang dan jumlah hasil pencarian diumumkan lewat `aria-live="polite"`.
- Validasi tidak memakai `:invalid` telanjang (yang menyala saat halaman dimuat). Validasi terjadi saat blur.

### 9.4 Ikon (tanpa emoji)

Semua ikon dari Lucide atau Heroicons, ukuran 16, 20, atau 24px, `stroke-width` 1.75px untuk keseimbangan di 20px. Daftar nama ikon yang disetujui:

`Search`, `ScanBarcode`, `Plus`, `Minus`, `Trash2`, `Printer`, `Banknote`, `CreditCard`, `Wallet`, `Users`, `Package`, `Boxes`, `Receipt`, `ChartNoAxesColumn`, `TriangleAlert`, `CircleAlert`, `CircleCheck`, `CircleX`, `Info`, `Settings`, `ChevronDown`, `ChevronRight`, `ArrowUpDown`, `Filter`, `Download`, `Upload`, `MoreHorizontal`, `ShieldCheck`, `Clock`, `CalendarDays`, `Phone`, `MessageCircle`, `LogOut`, `PanelLeft`.

Aturan: ikon tunggal sebagai tombol wajib punya `aria-label`. Ikon dekoratif memakai `aria-hidden="true"`. Ikon status selalu berpasangan dengan teks.

### 9.5 Cara verifikasi

| Uji | Alat / langkah | Kriteria lulus |
|---|---|---|
| Otomatis | axe-core lewat axe DevTools atau `@axe-core/playwright` pada tiap layar inti | Nol pelanggaran severity critical dan serious |
| Keyboard | Tab dari awal halaman, catat urutan. Uji: tambah item, ubah qty, void baris, bayar, void nota | Semua aksi tercapai, urutan logis, fokus selalu terlihat, `Esc` menutup panel, tidak ada jebakan fokus |
| Screen reader | NVDA di Windows, uji Kasir dan Piutang | Jumlah keranjang, total, peringatan utang, dan pesan error terucap. Dialog membacakan judul dan menahan fokus |
| Kontras | Skrip pemeriksa rasio pada seluruh pasangan token | Semua teks ≥4.5:1, kontrol dan fokus ≥3:1 |
| Zoom dan reflow | Zoom 200 persen dan lebar 320px | Tidak ada scroll horizontal, tidak ada teks terpotong |
| High contrast | Mode kontras tinggi Windows | Semua batas dan fokus tetap terlihat |
| Gerak | `prefers-reduced-motion: reduce` | Animasi panel menjadi instan, tidak ada gerak paksa |
| Target sentuh | Ukur hit area pada 375px | Minimum 44 x 44px, jarak ≥8px |

---

## 10. Design tokens (spacing, type, color, radius, shadow, aturan uang)

Model tiga lapis: primitif (nilai mentah) menuju semantik (niat) menuju komponen. Komponen tidak pernah memakai primitif langsung.

### 10.1 Spacing (basis 8pt, langkah 4px)

| Token | px | rem | Pemakaian khas |
|---|---|---|---|
| `--space-0` | 0 | 0 | Reset |
| `--space-1` | 4 | 0.25rem | Jarak ikon ke label, padding chip |
| `--space-2` | 8 | 0.5rem | Padding sel tabel, gap antar kontrol |
| `--space-3` | 12 | 0.75rem | Padding input, gap antar kontrol |
| `--space-4` | 16 | 1rem | Padding kartu, gap antar field |
| `--space-5` | 24 | 1.5rem | Jarak antar blok, gutter kontainer mobile |
| `--space-6` | 32 | 2rem | Padding panel, jarak antar section |
| `--space-7` | 40 | 2.5rem | Padding halaman desktop |
| `--space-8` | 48 | 3rem | Jarak antar bagian besar |
| `--space-9` | 64 | 4rem | Ruang napas hero atau header halaman |

Untuk konteks padat (tabel, POS), cell kanan boleh memakai `--space-1` (4px) di dalam cell, tetapi jarak antar field tetap minimal `--space-3` (12px) agar target sentuh tidak berdempet.

### 10.2 Tipografi

Keluarga font (satu superfamily untuk koherensi dan angka tabular, menghindari Inter):

| Peran | Keluarga | Alasan |
|---|---|---|
| UI dan body | `IBM Plex Sans` | Angka tabular disiplin, x-height tinggi untuk layar toko, cakupan Latin luas untuk bahasa Indonesia, dan bukan pilihan default template |
| Heading dan label padat | `IBM Plex Sans Condensed` weight 600 | Menghemat lebar horizontal pada tabel dan header, memberi karakter teknis tanpa mengorbankan legibilitas |
| Nomor nota, SKU, barcode, struk | `IBM Plex Mono` | Lebar seragam untuk angka yang harus sejajar dan dicek manual |
| Fallback | `ui-sans-serif, system-ui, sans-serif` | Hanya fallback, bukan font utama |

Skala (line-height dalam px, letter-spacing dalam em):

| Token | Font | px | rem | Line-height | Berat | Letter-spacing | Pemakaian |
|---|---|---|---|---|---|---|---|
| `--text-2xs` | Plex Sans | 11 | 0.6875rem | 16px | 500 | 0.01 | Caption tabel, meta, satuan. Bukan untuk teks body |
| `--text-xs` | Plex Sans | 12 | 0.75rem | 16px | 500 | 0.01 | Label tabel uppercase, chip |
| `--text-sm` | Plex Sans | 13 | 0.8125rem | 20px | 400 | 0 | Sel tabel, helper |
| `--text-base` | Plex Sans | 14 | 0.875rem | 20px | 400 | 0 | UI default desktop, isi tabel utama |
| `--text-md` | Plex Sans | 16 | 1rem | 24px | 400 | 0 | Isi form dan input mobile, body panjang |
| `--text-lg` | Plex Sans | 18 | 1.125rem | 28px | 500 | -0.01 | Subjudul, judul kartu |
| `--text-xl` | Plex Sans Condensed | 22 | 1.375rem | 30px | 600 | -0.01 | Judul section |
| `--text-2xl` | Plex Sans Condensed | 28 | 1.75rem | 36px | 600 | -0.02 | Angka KPI sekunder, judul halaman |
| `--text-3xl` | Plex Sans Condensed | 36 | 2.25rem | 44px | 600 | -0.02 | Angka KPI utama |
| `--text-4xl` | Plex Sans Condensed | 48 | 3rem | 56px | 700 | -0.03 | Angka besar layar besar saja |

Aturan tipografi yang mengikat:
- Tinggi minimum input di mobile adalah 16px untuk mencegah zoom otomatis iOS.
- Angka uang dan ID memakai `font-variant-numeric: tabular-nums` plus `font-feature-settings: "tnum" 1`.
- Heading besar memakai tracking negatif, label data uppercase memakai tracking positif. Satu nilai tracking untuk semua ukuran dilarang.
- Rasio teks 14px terhadap 13px dipakai untuk hierarki halus di tabel, tetapi hierarki utama dibangun dari berat dan jarak, bukan dari lompatan ukuran liar.

### 10.3 Warna

Lapisan primitif (ramp netral hangat dengan hex dan OKLCH):

| Token primitif | Hex | OKLCH |
|---|---|---|
| `--ink-900` | `#101614` | `oklch(0.193 0.010 173.0)` |
| `--ink-700` | `#3F4A45` | `oklch(0.398 0.016 166.4)` |
| `--ink-600` | `#5F6B66` | `oklch(0.516 0.017 168.7)` |
| `--ink-400` | `#8A948F` | `oklch(0.657 0.014 164.6)` |
| `--ink-100` | `#E9ECEA` | `oklch(0.940 0.004 157.2)` |
| `--ink-50` | `#F0F2F1` | `oklch(0.959 0.003 165.1)` |
| `--paper-0` | `#F7F8F7` | `oklch(0.978 0.002 145.6)` |
| `--white` | `#FFFFFF` | `oklch(1.000 0.000 89.9)` |
| `--line-subtle` | `#E2E6E3` | `oklch(0.921 0.006 153.8)` |
| `--line-default` | `#CDD4D0` | `oklch(0.863 0.009 161.3)` |
| `--line-strong` | `#7E8C86` | `oklch(0.627 0.019 168.1)` |
| `--teal-700` | `#0E6E64` | `oklch(0.485 0.083 183.7)` |
| `--teal-800` | `#0A544C` | `oklch(0.402 0.068 183.5)` |
| `--teal-50` | `#E1F0EC` | `oklch(0.943 0.017 178.3)` |
| `--green-700` | `#146B3D` | `oklch(0.467 0.108 154.3)` |
| `--green-50` | `#E6F4EC` | `oklch(0.955 0.018 161.1)` |
| `--amber-700` | `#8A5300` | `oklch(0.494 0.109 66.9)` |
| `--amber-50` | `#FDF1DC` | `oklch(0.962 0.031 81.8)` |
| `--red-700` | `#B3261E` | `oklch(0.501 0.178 28.7)` |
| `--red-50` | `#FBE9E8` | `oklch(0.948 0.020 21.4)` |
| `--blue-700` | `#1F5FA8` | `oklch(0.485 0.133 254.6)` |
| `--blue-50` | `#E7F0FA` | `oklch(0.951 0.017 250.8)` |
| `--rust-700` | `#A3211B` | `oklch(0.467 0.167 28.4)` |

Pilihan brand: aksen utama adalah teal gelap `--teal-700`. Alasan yang bisa diuji: hijau dan merah dikunci untuk sukses dan bahaya, kuning untuk peringatan, biru untuk info, sehingga aksen brand tidak boleh salah satu dari itu. Teal memberi karakter "stempel nota terverifikasi", berbeda dari biru admin template, dan tetap dapat dicetak pada struk hitam putih. Gradasi ungu-biru dilarang keras.

Lapisan semantik:

| Token semantik | Nilai primitif | Peran |
|---|---|---|
| `--surface-0` | `--paper-0` | Latar aplikasi |
| `--surface-1` | `--white` | Kartu, panel, tabel |
| `--surface-2` | `--ink-50` | Baris selang-seling, header tabel, hover |
| `--surface-3` | `--ink-100` | Latar tertekan, header sticky saat scroll |
| `--surface-selected` | `--teal-50` | Baris terpilih di tabel |
| `--border-subtle` | `--line-subtle` | Garis pemisah dekoratif |
| `--border-default` | `--line-default` | Batas kontrol input |
| `--border-strong` | `--line-strong` | Batas yang harus terlihat, garis kolom sticky |
| `--border-focus` | `--teal-700` | Ring fokus |
| `--text-primary` | `--ink-900` | Teks utama, angka uang |
| `--text-secondary` | `--ink-700` | Teks pendukung |
| `--text-muted` | `--ink-600` | Label tabel, meta |
| `--text-disabled` | `--ink-400` | Hanya keadaan nonaktif |
| `--text-on-brand` | `--white` | Teks di atas tombol brand |
| `--action-default` | `--teal-700` | Tombol primer, tautan |
| `--action-hover` | `--teal-800` | Tombol primer saat hover atau active |
| `--success-fg` | `--green-700` | Teks sukses, tren naik |
| `--success-bg` | `--green-50` | Latar chip sukses |
| `--warning-fg` | `--amber-700` | Teks peringatan, piutang 31-60 hari |
| `--warning-bg` | `--amber-50` | Latar chip peringatan |
| `--danger-fg` | `--red-700` | Teks bahaya, tombol destruktif, piutang lebih 60 hari |
| `--danger-bg` | `--red-50` | Latar chip bahaya |
| `--info-fg` | `--blue-700` | Teks info, piutang 0-30 hari |
| `--info-bg` | `--blue-50` | Latar chip info |
| `--money-negative` | `--rust-700` | Angka uang negatif, pengeluaran |

Aturan pemakaian warna:
- Warna selalu berpasangan dengan ikon atau teks. Tidak pernah warna saja.
- Merah bukan "naik" dan hijau bukan "turun" pada grafik arus kas; konvensi merah sama dengan pengeluaran atau bahaya, hijau sama dengan pemasukan atau sukses.
- Untuk data kategori pada grafik, pakai palet aman buta warna Okabe-Ito: `#000000 #E69F00 #56B4E9 #009E73 #F0E442 #0072B2 #D55E00 #CC79A7`, maksimum 7 seri.
- Tema gelap bukan prioritas fase ini, tetapi disiapkan sebagai mode: token semantik yang dibalik, bukan palet baru. Toko terang memakai tema terang sebagai default.

### 10.4 Radius

| Token | px | Pemakaian |
|---|---|---|
| `--radius-xs` | 4 | Chip, badge |
| `--radius-sm` | 6 | Tombol, input, select |
| `--radius-md` | 8 | Kartu, panel, tabel container |
| `--radius-lg` | 10 | Dialog, bottom sheet |
| `--radius-full` | 9999 | Hanya pil counter notifikasi dan avatar. Dilarang untuk kartu |

Aturan: `rounded-2xl` dan `rounded-3xl` dilarang pada kartu dan panel. Maksimum 3 nilai radius aktif per layar.

### 10.5 Shadow

Elevasi dibangun dari permukaan dan garis, bukan dari bayangan tebal. Bayangan hanya sebagai penanda lapisan.

| Token | Nilai | Pemakaian |
|---|---|---|
| `--shadow-e0` | none | Permukaan datar, tabel, baris |
| `--shadow-e1` | `0 1px 2px rgb(16 22 20 / 0.06)` | Kartu di latar paper, tombol terangkat tipis |
| `--shadow-e2` | `0 1px 2px rgb(16 22 20 / 0.05), 0 4px 8px -2px rgb(16 22 20 / 0.08)` | Dropdown, popover, panel bayar |
| `--shadow-e3` | `0 2px 4px rgb(16 22 20 / 0.06), 0 12px 24px -6px rgb(16 22 20 / 0.12)` | Dialog, bottom sheet |
| `--shadow-sticky` | `0 1px 0 var(--border-subtle)` | Header tabel sticky |

Dilarang bayangan hitam besar (`shadow-2xl`) sebagai default, dan dilarang `backdrop-blur` pada kartu, tabel, atau sidebar.

### 10.6 Aturan angka dan uang (mengikat)

| Aturan | Ketentuan |
|---|---|
| Format mata uang | `Rp1.234.567`. Simbol `Rp` menempel angka, tanpa spasi, titik sebagai pemisah ribuan, koma untuk desimal bila ada |
| Desimal | Rupiah ditampilkan tanpa desimal. Tidak ada Rp1.500,00 pada nota. Pembulatan dilakukan pada satu titik saja dan diberi tahu bila relevan |
| Rata kolom | Semua kolom uang dan kuantitas rata kanan. Header kolom juga rata kanan |
| Angka tabular | `font-variant-numeric: tabular-nums` pada semua angka uang, qty, stok, dan ID agar digit sejajar antar baris |
| Negatif | Pakai tanda minus di depan: `-Rp50.000`, dengan warna `--money-negative` dan header kolom yang jelas. Jangan pakai tanda kurung sebagai satu-satunya penanda |
| Angka nol | Tampilkan `Rp0` untuk nilai nol yang bermakna. Untuk nilai yang tidak ada, tampilkan tanda pisah tipis dan `aria-label` "tidak ada nilai" |
| Singkatan | Hanya di sumbu grafik dan tile ringkas: `Rp1,2 jt` atau `Rp1,2 M`. Tabel dan tooltip selalu angka penuh. Sumbu grafik menyatakan satuan di judul |
| Sort dan filter | Diurutkan sebagai angka, bukan string |
| Input uang | `type="text" inputmode="numeric"`, bukan `type="number"`. Menghindari spinner, scroll yang mengubah nilai, dan hilangnya angka nol di depan |
| Jumlah | Qty memakai stepper atau tombol plus minus; tidak memakai `type="number"` bebas kecuali benar-benar kuantitas dengan stepper |
| Presisi internal | Uang disimpan sebagai DECIMAL (Section 8 prinsip 2). UI tidak pernah menampilkan lebih banyak desimal daripada yang disimpan |
| Kembalian | Selalu ditampilkan saat tunai, dengan label tegas dan kontras tinggi. `Rp0` ditampilkan, bukan disembunyikan |

---

## 11. Struk 58/80mm

### 11.1 Lebar dan karakter

| Parameter | 58mm | 80mm |
|---|---|---|
| Lebar kertas | 58mm | 80mm |
| Lebar cetak berguna | 48mm | 72mm |
| Lebar karakter (font mono 9-10 cpi) | 32 karakter | 42-48 karakter |
| Panjang nama produk maksimum per baris | 18 karakter sebelum dikembalikan ke baris harga | 28 karakter |
| Tipografi | Monospace 9-10 cpi, bobot normal, tinggi 24 dot | Monospace 9-10 cpi, 24-30 dot |
| Margin | 2-3mm tiap sisi | 3-4mm tiap sisi |
| Logo | Opsional, bitmap hitam putih, lebar maksimum 384 dot | Opsional, lebar maksimum 512 dot |

Aturan cetak 58mm: baris produk memakai dua baris. Baris pertama nama produk (pemotongan dengan elipsis bila panjang), baris kedua `qty x harga satuan` rata kiri dan total baris rata kanan. Untuk nota dengan lebih dari 5 baris barang, gunakan font 9 cpi agar tidak melewati tinggi kertas gulung.

### 11.2 Informasi wajib pada struk

| Blok | Isi | Aturan |
|---|---|---|
| Header toko | Nama toko, alamat singkat, telepon | Dari profil toko, dapat dikosongkan alamat bila terlalu panjang |
| Judul dokumen | "NOTA PENJUALAN" atau "NOTA PESANAN" | Jelas, tidak disingkat |
| Nomor nota | `INV-20261125-0007` | Unik, tetap, tidak berubah saat cetak ulang |
| Waktu | Tanggal dan jam lengkap dengan zona waktu lokal | Server time, bukan waktu perangkat |
| Kasir dan shift | Nama kasir, kode shift | Diperlukan untuk rekonsiliasi |
| Baris barang | Nama, qty, harga satuan, total baris | Harga mengikuti snapshot saat transaksi; bila ada diskon baris, tampilkan potongan |
| Ringkasan | Subtotal, diskon, total, pembayaran diterima, kembalian, metode bayar | Rata kanan, tabular-nums |
| Piutang | Sisa piutang nota ini, jatuh tempo, dan saldo utang lama bila ada | Wajib bila pembayaran sebagian |
| Riwayat singkat pelunasan | Bila nota sudah pernah dibayar sebagian, tampilkan baris pembayaran sebelumnya | Mencegah salah klaim sudah lunas |
| Footer | Ucapan terima kasih, kebijakan retur, catatan garansi, kontak | Tetap ringkas |
| Penanda cetak ulang | "SALINAN cetakan ke-2, 25 Nov 2026 11:04, oleh Andi" | Hanya muncul pada cetak ulang |
| Penanda batal | "DIBATALKAN" sebagai garis besar di atas bila nota sudah di-void | Nota batal tidak pernah dicetak sebagai nota sah tanpa penanda |

### 11.3 Aturan cetak ulang berjejak audit

1. Setiap pencetakan menulis satu entri audit dengan: `event=receipt.print`, id transaksi, id user, id shift, nomor salinan, id printer, waktu. Cetakan pertama `copy_no=1`.
2. Cetak ulang memerlukan izin `transaction.receipt.reprint`. Kasir tanpa izin tidak melihat tombolnya.
3. Cetak ulang membuka dialog yang meminta alasan (Pelanggan minta salinan, Printer macet, Koreksi, Lainnya) dan mencatat alasan itu ke audit.
4. Nomor nota tidak pernah berubah antar salinan. Yang berubah hanya penanda salinan dan waktu cetak.
5. Nota yang sudah di-void hanya bisa dicetak sebagai dokumen bertanda "DIBATALKAN". Sistem tidak pernah mengizinkan cetak nota bersih dari transaksi yang tidak sah.
6. Tidak ada tombol cetak ulang tanpa jejak. Tombol "Cetak" selalu memanggil alur yang sama, baik untuk cetak pertama maupun cetak ulang.
7. HTML untuk struk adalah dokumen terpisah dengan aturan `@page` yang menetapkan lebar 58mm atau 80mm dan margin 0, memakai `IBM Plex Mono`, hitam di atas putih, tanpa warna yang membawa makna. Integrasi ESC/POS mentah menyusul di fase perangkat; spesifikasi awal memakai cetak browser ke driver printer.

---

## 12. 5 tugas uji prototipe + kriteria lulus

Tugas dijalankan pada kasir dan owner nyata, memakai prototipe interaktif (bukan mockup statis). Setiap tugas dijalankan minimal 3 orang, satu di antaranya belum pernah memakai sistem kasir digital. Lingkungan uji: meja kasir nyata, cahaya toko terang, koneksi dibatasi (uji tanpa throttle dan dengan throttle lambat 3G), perangkat kasir 1366px, perangkat owner 375px.

| # | Tugas | Skenario | Kriteria lulus |
|---|---|---|---|
| 1 | Jual 3 barang campuran dengan cepat | Scan 1 barang ber-barcode, cari 1 barang tanpa barcode, ubah qty barang ketiga menjadi 2, terapkan diskon, bayar tunai, cetak struk. Tanpa mouse sama sekali | Transaksi selesai ≤15 detik sejak scan pertama (target internal lebih ketat, ≤10 detik, `[PERLU VERIFIKASI]`). Nol penggunaan mouse. Kembalian benar. Struk tercetak dengan data lengkap. Nol console error |
| 2 | Pelanggan punya utang lama beli lagi dengan pembayaran sebagian | Pelanggan ditempel, transaksi baru dibuat, pelanggan membayar sebagian | Banner utang lama muncul sebelum panel bayar dibuka. Kasir dapat menyebut sisa piutang setelah transaksi. Sisa tercatat benar, struk menampilkan sisa dan jatuh tempo. Kasir, tanpa diarahkan, menyadari utang lama ada |
| 3 | Pulih dari input salah | Scan barcode yang tidak terdaftar, cari manual, tambahkan, lalu void satu baris yang salah masuk | Pesan "produk tidak ditemukan" jelas dan menawarkan tambah produk atau cari di semua kategori. Fokus kembali ke input pencarian setelah tiap aksi. Void baris punya undo. Nol data hilang, nol baris ganda |
| 4 | Owner memeriksa piutang dari HP | Di 375px, owner membuka piutang jatuh tempo, memilih satu pelanggan, dan mencatat pembayaran cicilan | Mencapai daftar piutang dalam ≤3 tap dari layar awal. Nol scroll horizontal di seluruh alur. Angka sisa terbaca tanpa zoom. Sukses ditandai jelas dan sisa terbaru tampil. Semua target tap ≥44px |
| 5 | Void nota yang sudah dibayar | Kasir mencoba membatalkan nota tersimpan, sistem menuntut otorisasi, owner menyetujui | Dialog wajib dengan alasan, pratinjau dampak (stok dan kas), dan otorisasi PIN owner. Kasir tidak bisa melewati. Stok kembali, entri kas terbalik, nota ditandai batal dengan jejak audit. Cetak ulang hanya sebagai "DIBATALKAN" |

Tambahan wajib pada setiap tugas: jalankan sekali dengan koneksi lambat. Kriteria lulus: status transaksi tidak pernah ambigu, aksi tulis masuk antrean atau gagal dengan pesan jelas dan tombol coba lagi, dan tidak ada transaksi ganda akibat klik atau tekan berulang.

Kriteria lulus tingkat program (dari KPI dokumen): waktu transaksi sederhana ≤15 detik, kesalahan perhitungan nol, transaksi tercatat 100 persen pada skenario uji, dan rekonsiliasi dapat ditelusuri sampai asal pencatatannya.

---

## 13. 10 langkah desain berikutnya (urut)

1. **Kunci IA 7 item + tabel izin navigasi per peran.** Validasi dengan card sort dan tree test ke 3-5 kasir dan owner sebelum satu layar dirancang. Output: sitemap final dan tabel rute.
2. **Bekukan design tokens versi 1.** Spacing, tipografi, warna, radius, shadow, dan aturan uang dari §10 ditulis sebagai sumber tunggal (DTCG JSON), lalu dibangkitkan ke CSS dan Tailwind. Tidak ada nilai hex di komponen.
3. **Bangun pustaka komponen dasar beserta state lengkap.** Tombol, input, select, checkbox, chip, tabel, dialog, bottom sheet, toast, skeleton, tiap satu dengan seluruh state termasuk loading, invalid, disabled, dan focus-visible.
4. **Desain dan uji prototipe POS keyboard-first.** Implementasi peta shortcut dan aturan fokus, ukur keystroke dan waktu pada Tugas Uji 1 dan 3.
5. **Desain alur pembayaran sebagian dan pelunasan piutang sampai tuntas.** Banner utang, panel bayar, riwayat pembayaran, alokasi FIFO, dan tanda terima. Ini pengunci masalah uang hilang.
6. **Desain matriks tabel beserta RBAC kolom dan aturan render sisi server.** Pastikan kolom harga modal, margin, dan profit tidak pernah dikirim ke peran yang tidak berizin.
7. **Desain dan uji permukaan owner di 375px.** Ringkasan, laporan, piutang, approval. Uji Tugas Uji 4.
8. **Desain konfirmasi destruktif dan jejak audit.** Void, refund, hapus, tutup shift dengan selisih. Uji Tugas Uji 5.
9. **Desain struk 58mm dan 80mm beserta alur cetak ulang berjejak, lalu uji cetak pada printer nyata.** Verifikasi lebar karakter, pemotongan nama, dan keterbacaan.
10. **Audit aksesibilitas dan kontras menyeluruh dengan axe-core plus uji keyboard manual, diikuti visual regression check pada 375, 768, dan 1440.** Tutup semua temuan critical dan serious sebelum masuk implementasi modul.

---

## Catatan penutup

Dokumen ini menyasar tiga hal yang menentukan apakah KONTER OS dipakai atau ditinggalkan: kecepatan transaksi, kesalahan yang bisa dicegah, dan konsistensi data padat. Setiap keputusan visual di atas punya alasan yang bisa diuji, bukan alasan rasa. Angka kontras sudah dihitung, token sudah bernilai eksak, dan matriks state mengisi 6 layar inti secara lengkap.
