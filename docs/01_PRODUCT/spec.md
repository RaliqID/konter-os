# SPEC v1 — KONTER OS

> Dokumen ini adalah **kontrak kerja**. Ia mengikat desain (`@oracle`, `@designer`), koding (`@fixer`), dan verifikasi (`@qa-verifier`).
> Sumber keputusan: `DECISION_LOG.md` (D-001..D-016) — keputusan di sana mengikat; SPEC ini hanya mengimplementasikannya menjadi spesifikasi.
> Sumber analisis: `docs/07_REVIEW/01-product-critique.md`, `docs/07_REVIEW/00-RINGKASAN-KRITIK.md`, `docs/07_REVIEW/06-uiux-critique.md`.
> Versi: **v1** · Tanggal: **2026-11-25** · Penulis: `@product-manager` · Approver: owner produk (satu pemilik keputusan akhir).

---

## 0. Status & gate

| Item | Nilai |
|---|---|
| Status SPEC | `DRAFT — menunggu persetujuan owner` |
| Gate | **Gate 1** (`00-RINGKASAN-KRITIK.md` §6 langkah 1–6, `DECISION_LOG.md` D-016 butir 1) |
| Aturan gate | **Koding DILARANG dimulai** sebelum `SPEC.md` ini + `DECISION_LOG.md` disetujui eksplisit oleh Orchestrator dan owner. Dilarang auto-approve. |
| Berlaku untuk | MVP pilot 1 konter (D-001), 4 role seed (D-009), online-first (D-003), tanpa multi-cabang |
| Bahasa produk | id-ID, mata uang IDR, zona waktu Asia/Jakarta (waktu disimpan UTC) |
| Nomor versi perubahan | Setiap perubahan kebutuhan = SPEC v2 melalui change control §12 (D-016 butir 4) |

### 0.1 Keputusan yang mengikat dokumen ini (tidak boleh dibantah, hanya diimplementasikan)

| ID | Ringkas | Dipakai di bagian |
|---|---|---|
| D-001 | Dogfood 1 konter; segmen konter HP kecil 1–2 pegawai (aksesoris + pulsa/paket data + servis ringan) | §1, §3, §7 |
| D-002 | Laravel + Next.js + TypeScript + PostgreSQL + Redis; Docker; Sanctum SPA cookie | §8 |
| D-003 | Web responsive-first + PWA installable; online-first (tulis = online only) | §3, §6.15, §8 |
| D-004 | Validasi pasar dilewati; asumsi A-1..A-4 menjadi asumsi terbuka | §10 |
| D-005 | Double-entry `journal_entries` + `journal_lines`; dilarang single-entry | §6.11, §6.12 |
| D-006 | `numeric(19,2)` uang · `numeric(19,4)` unit cost · `numeric(18,3)` qty; uang lintas API = string; dilarang float | §6.12, §8 |
| D-007 | Satu DB shared schema; `tenant_id` di setiap tabel; `branch_id` di tabel operasional; RLS FORCE; 4 lapis isolasi | §6.14, §8 |
| D-008 | Idempotency key di DB; 4 sumbu status; audit append-only; lock stok `product_id ASC`; `pending` bukan sukses/gagal | §6.3–§6.7 |
| D-009 | 4 role seed (owner/manager/kasir/staff) + SoD; `product.cost_price.view` terpisah | §2, §6.3, §6.4 |
| D-010 | Shift wajib rekonsiliasi; EOD + period lock; `business_date` ≠ tanggal kalender | §6.1, §6.8 |
| D-011 | Pembulatan kembalian tunai sebagai akun tersendiri; default Rp100 | §6.2, §6.12 |
| D-012 | MTTR ≤30 menit jam buka; RPO 0 transaksi terkonfirmasi; backup 3-2-1 + restore drill bulanan | §7, §8 |
| D-013 | Pajak snapshot per transaksi; status PKP; retensi 10 tahun; pseudonimisasi; `consent_records` 3×24 jam | §6.13, §8, §11 |
| D-014 | Nav 7 item + Pengaturan utility; rute `/dashboard` `/pos` `/transactions` `/products` `/customers` `/finance` `/reports` `/settings` | §3.3 |
| D-015 | Struk MVP = share/PDF + layout 58/80mm; ESC/POS & struk pajak = Tier 2 | §3.2, §5 (US-020), §6.9 |
| D-016 | AC wajib ber-angka + cara verifikasi; DoD global; change control | §5, §7, §12 |

---

## 1. Ringkasan produk & JTBD

### 1.1 JTBD (verbatim dari `01-product-critique.md` §1 baris 22)

> "Ketika toko tutup dan saya tidak tahu untung hari ini dan kenapa uang di laci tidak cocok, saya ingin tahu angka pastinya per penjualan dan per orang yang pegang kas, supaya saya bisa mempercayai bisnis ini dan mengambil keputusan tanpa menebak."

Kompetitor non-obvious yang harus dikalahkan (bukan POS lain): buku tulis manual, WhatsApp ke supplier pulsa, screenshot mutasi bank, ingatan, dan non-consumption (membiarkan bisnis tidak terukur).

### 1.2 Apa produk ini (satu paragraf)

Sistem operasional konter HP kecil yang mencatat penjualan barang, produk digital (pulsa/paket data/token), dan jasa servis **atomik** ke satu ledger double-entry, mengatribusi uang laci per shift kasir, menutup buku harian dengan tanggal bisnis, dan menghitung profit sebagai `revenue − COGS − expense` (bukan omzet). Satu konter nyata, 1–2 pegawai, 14 hari pilot (D-001).

### 1.3 Non-goals eksplisit (level produk)

1. Bukan aplikasi konsumen. Pemakaiannya operasional toko.
2. Bukan SaaS berbayar multi-tenant pada MVP. Multi-tenant **disiapkan di skema** (D-007), bukan dijual.
3. Bukan marketplace harga pulsa, bukan penyedia layanan pulsa (H2H). Konter tetap bertransaksi lewat provider masing-masing; sistem mencatat (visi §5 Tahap 1).
4. Bukan alat pembukuan pajak formal: KONTER OS **tidak** menerbitkan faktur pajak; hanya adapter ekspor ke Coretax/e-Faktur (D-013 butir 2).
5. Bukan mesin AI/prediksi. AI, forecasting, dan loyalty tidak masuk MVP (`01-product-critique.md` §4.2).
6. Bukan sistem offline-first. Tulis = online only di MVP (D-003).

---

## 2. Aktor & role

Empat role di-seed (D-009). `auditor` ditunda. Skema menyimpan izin sebagai `resource.action` + `role_permissions`, di-scope `branch_id` via `user_role_assignments`.

### 2.1 Ringkasan per role

| Role | Kode | Sehari-hari yang dilakukan | DILARANG melakukan |
|---|---|---|---|
| **Owner** | `owner` | Buka & tutup buku, approve void/diskon/selisih kas, cek profit & kas, kelola user, kelola harga modal, putuskan kredit pelanggan, write-off piutang | — (tidak ada larangan struktural); tetap dilarang approve permintaan yang ia sendiri buat (creator ≠ approver, D-008/D-009) |
| **Manager** | `manager` | Jaga operasional saat owner tidak ada: buka/tutup shift orang lain bila diizinkan, approve void/diskon sedang, rekonsiliasi, opname, terima barang | Dilarang melihat/mengubah `product.cost_price.view` bila tidak di-assign; dilarang menutup buku harian (EOD); dilarang write-off piutang; dilarang kelola user & role; dilarang approve permintaannya sendiri |
| **Kasir** | `kasir` | Jual barang/jasa/digital, catat pembayaran & piutang, catat pengeluaran dengan bukti, buka/tutup shift sendiri, cetak struk, tanya saldo piutang pelanggan | Dilarang ubah harga jual; dilarang lihat/ubah harga modal & margin; dilarang hapus transaksi; dilarang void/refund tanpa approval; dilarang lihat laporan keuangan & Laporan menu; dilarang export data; dilarang buka/hapus shift orang lain |
| **Staff** | `staff` | Terima barang, rapikan stok, hitung opname fisik, lihat daftar produk & stok menipis, cek harga jual | Dilarang menjual di POS; dilarang catat pembayaran; dilarang catat pengeluaran; dilarang lihat keuangan; dilarang lihat harga modal; dilarang approve apa pun |

### 2.2 Aturan lintas role (mengikat)

1. **Creator ≠ approver** untuk void, reversal, refund, diskon di atas batas kasir, adjustment stok, dan selisih kas di atas threshold (D-008, D-009).
2. **Kasir hanya melihat shiftnya sendiri** untuk rekonsiliasi; daftar shift orang lain tidak dirender dan tidak dikirim API.
3. **Multi-user 1 device**: PIN 6 digit untuk berpindah user, atribusi transaksi per user, auto-lock idle 2 menit, data sementara dibersihkan saat lock & logout (`00-RINGKASAN-KRITIK.md` §4 C-04/G-10; UI kritik §4.4).
4. **Kolom sensitif** (`cost_price`, margin, nilai stok, profit nota, nilai modal pergerakan) tidak dikirim ke klien untuk role tanpa izin — difilter di API, bukan disembunyikan CSS (D-009 butir c, `00-RINGKASAN-KRITIK.md` §7 butir 9).
5. **Navigasi**: kasir & staff melihat maksimal 4 item teratas (D-014); menu lain **disembunyikan**, bukan disabled.
6. Satu owner/manager = approver tunggal cukup untuk pilot; tidak ada PO approval berlapis (`01-product-critique.md` §4.2).

---

## 3. Ruang lingkup

### 3.1 IN MVP

| # | Kapabilitas | Alasan masuk MVP | Gap/keputusan |
|---|---|---|---|
| 1 | Auth + 4 role + matriks izin + SoD + multi-user 1 device (PIN) | Tanpa otorisasi & atribusi, audit & kas tak bermakna | C-04, G-10, D-009 |
| 2 | Katalog barang/jasa/produk digital + SKU/barcode (opsional per produk) | Fondasi semua transaksi | D-006 |
| 3 | Inventory: stok masuk, keluar, adjustment, opname, low-stock, mutasi stok | Akurasi stok = klaim nilai inti | D-008 butir 4 |
| 4 | POS: cart, diskon + approval, tunai/non-tunai/sebagian, reversal ber-otorisasi, retur/refund, struk share/PDF | Core loop penjualan | C-16, G-03, G-04, G-11 |
| 5 | Shift kasir: buka (float), tutup (expected vs counted, selisih), approval selisih | Menjawab "uang siapa yang kurang" | C-05, G-01, D-010 |
| 6 | Tutup buku harian (EOD) + period lock + tanggal bisnis | Membekukan & mengaudit hari | C-06, G-02, D-010, N-1 |
| 7 | Ledger double-entry: COA, kas, pengeluaran, kas kecil, equity/loan/draw owner, profit, akun pembulatan | Profit benar & kas bisa dipertanggungjawabkan | C-07, G-09, N-2, N-6, D-005, D-011 |
| 8 | Piutang: pelanggan, pembayaran sebagian, jatuh tempo, aging list, write-off owner-only, dedup nomor HP | Piutang = kerugian langsung bila lupa | G-14, N-8 |
| 9 | Produk digital manual: provider, nominal, master harga per tier, harga modal, status pending/success/failed, referensi, saldo supplier, sengketa provider | Inti konter; tanpa ini bukan konter | C-14, G-05, G-06, G-07, N-5 |
| 10 | Pembelian & supplier: PO, penerimaan penuh/parsial, backorder, utang supplier dasar | Realita kiriman datang 2 kali | G-16 (dasar), N-4 |
| 11 | Laporan harian & bulanan (penjualan, profit, stok, piutang, kas) + export CSV/PDF | Owner butuh angka harian | C-10 |
| 12 | Audit trail append-only untuk uang & stok + cetak ulang berjejak | "Siapa ubah ini?" | G-13, D-008 butir 3, D-015 |
| 13 | Backup terjadwal + **restore drill teruji** + ekspor data penuh | Data hilang = bisnis hilang | G-12, C-15, D-012, N-10 |
| 14 | Saldo awal + import Excel produk/pelanggan/piutang + rekonsiliasi awal | Tanpa migrasi, konter existing tak bisa pindah | G-08 |
| 15 | Onboarding first-run + data contoh berlabel + empty state edukatif | Little Hire menang/kalah di menit pertama | C-19 |
| 16 | Nomor dokumen/struk per tenant+cabang+periode tanpa lompatan | Audit mempertanyakan nomor bolong | N-3 |
| 17 | Matriks perangkat keras + SLA dukungan & eskalasi | Hari pertama pilot tidak boleh dihabiskan menebak | N-7, N-9 |
| 18 | Retensi 10 tahun + consent records + hak subjek data (3×24 jam) | Kewajiban hukum + kepercayaan | D-013 |

### 3.2 OUT MVP (eksplisit)

| Fitur | Alasan ditunda | Kapan dipertimbangkan |
|---|---|---|
| Multi-cabang + transfer stok antar cabang | Kompleksitas tenancy & stok; belum ada bukti 1 konter jalan | Setelah konter pilot stabil ≥1 bulan (`01-product-critique.md` §4.2) |
| API H2H / payment gateway otomatis | Mahal, butuh kontrak provider; mode manual sudah menguji kebutuhan | Setelah ada tarikan dari user nyata |
| Offline-first write + sinkronisasi antrean lokal | Konflik sinkronisasi, 3× kompleksitas, bukan asumsi paling berisiko (D-003) | Bila pilot menunjukkan koneksi putus >3×/hari → wajib dalam 3 bulan (D-003) |
| WhatsApp notifikasi otomatis | Bukan blocker core loop; share struk manual cukup | Tier 2 |
| Advanced analytics / forecasting / AI | Premature; tidak menguji asumsi inti | Setelah data ≥3 bulan |
| Serial/IMEI tracking penuh | Hanya relevan bila konter menjual HP; target segmen D-001 = aksesoris + pulsa + servis ringan | Tier 2 (P0 bila target berubah ke jual HP) |
| Payroll/absensi, kasbon karyawan | Bukan core loop kas | Tier 2/Tier 3 |
| Loyalty, promo engine | Belum ada bukti retensi butuh ini | Tier 3 |
| Struk pajak/PPN + ESC/POS driver thermal langsung | Bergantung status PKP & ketersediaan driver printer [A-6] | Tier 2 setelah status PKP diputuskan (D-013, D-015) |
| Price floor / margin guard otomatis | Belum ada data batas margin per kategori | Tier 2 (G-15) |
| AP aging (umur utang supplier) | 1 supplier-owner relasi; pembayaran dasar cukup di MVP | Tier 2 (G-16 penuh) |
| Rekonsiliasi settlement QRIS/e-wallet | Butuh data settlement bank/e-wallet | Tier 2 (G-23) |
| Garansi servis & tracking klaim | Volume servis pilot kecil; dicatat manual di catatan nota | Tier 2 (G-17) |
| Customer deposit/DP | Alur belum dikonfirmasi konter pilot | Tier 2 (G-25) |
| Supplier portal, PO approval berlapis | 1 owner = approver tunggal cukup | Tier 3 |
| Tema gelap | Toko terang = default; token sudah disiapkan sebagai mode | Setelah MVP (UI kritik §10.3) |
| Multi-role `auditor` | Skema mendukung; pilot belum butuh | Tier 2 (D-009) |

### 3.3 Permukaan produk (mengikuti D-014)

| Rute | Label | Peran utama | Isi |
|---|---|---|---|
| `/dashboard` | Ringkasan | Owner | KPI hari ini, profit vs omzet, kas, stok menipis, piutang jatuh tempo, grafik |
| `/pos` | Kasir | Kasir, Owner | POS, pembayaran, sebagian, parkir, struk |
| `/transactions` | Transaksi | Kasir, Owner | Daftar nota, detail, reversal, refund, cetak ulang, riwayat pembayaran |
| `/products` | Produk & Stok | Owner, Staff | Produk, kategori, mutasi stok, opname, alert, pembelian, supplier |
| `/customers` | Pelanggan | Owner, Kasir | Database pelanggan, piutang per pelanggan, aging, cicilan |
| `/finance` | Keuangan | Owner | Kas & saldo, pengeluaran, ledger, buku kas, utang supplier, kas kecil, rekonsiliasi, profit |
| `/reports` | Laporan | Owner | Penjualan, profit, stok, pengeluaran, piutang, export, audit trail |
| `/settings` | Pengaturan (utility) | Owner | Profil toko, cabang, shift, user & role, pajak, printer, backup, activity log |

Aturan: kedalaman rute maksimum 3 level; Pengaturan bukan item nav utama; sidebar kasir hanya 4 item teratas (D-014).

---

## 4. User stories P0

Catatan metode:
- Seluruh story di bawah **P0** karena masuk MVP IN (§3.1). Fitur P1/P2 (Tier 2/3 di §3.2) **tidak ditulis sebagai story** pada SPEC v1 — penulisannya menuntut SPEC v2 lewat change control §12.
- Kolom "AC ringkas" = inti AC; AC lengkap ber-angka ada di §5.
- Kolom "Rujukan" = keputusan/gap yang melatarinya.

### Modul A — Akses, identitas, audit

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-001 | Sebagai pengguna terdaftar, saya ingin masuk dengan email & password dan sesi otomatis berakhir saat idle, supaya konter tidak bisa dipakai orang tak berizin di PC bersama | P0 | Sesi cookie SPA terbit ≤2 detik; lockout 5 gagal/15 menit; idle 12 jam → 401 | D-002, D-009 |
| US-002 | Sebagai kasir di PC bersama, saya ingin berpindah user dengan PIN 6 digit dan layar terkunci otomatis, supaya atribusi transaksi per orang jujur | P0 | Switch user ≤5 detik; auto-lock 2 menit; PIN salah 5× terkunci | C-04, G-10 |
| US-003 | Sebagai owner, saya ingin mengelola user, role, dan scope cabang, supaya saya bisa memberi akses minimum yang cukup | P0 | 100% sel matriks izin diuji; user beriwayat tidak bisa dihapus (409) | D-009 |
| US-004 | Sebagai owner, saya ingin izin ditegakkan di server dan kolom sensitif tidak dikirim ke klien, supaya harga modal & margin tidak bocor | P0 | 0 field `cost_price` pada respons kasir; route tanpa entri matriks → test gagal | D-007, D-009, `00-RINGKASAN-KRITIK.md` §7 |
| US-005 | Sebagai owner, saya ingin jejak audit append-only yang bisa dicari, supaya pertanyaan "siapa mengubah ini" selalu terjawab | P0 | UPDATE/DELETE audit ditolak; 100% aksi uang/stok punya baris audit; hash chain terverifikasi | G-13, D-008 |
| US-006 | Sebagai owner baru, saya ingin onboarding first-run dengan data contoh berlabel, supaya saya bisa mulai tanpa pelatihan | P0 | Wizard ≤5 langkah, selesai ≤10 menit; data contoh 0 masuk KPI | C-19, A-3 |

### Modul B — Katalog

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-007 | Sebagai owner, saya ingin mengelola produk (barang, jasa, digital), kategori, dan menonaktifkan produk, supaya katalog mencerminkan barang nyata di konter | P0 | Simpan ≤1 detik; produk beriwayat ditolak hapus (409); hapus permanen hanya tanpa pergerakan + konfirmasi ketik nama | D-006, visi §3 |
| US-008 | Sebagai kasir, saya ingin menambah produk lewat scan barcode keyboard-wedge dan SKU unik per tenant, supaya input cepat dan tidak salah barang | P0 | Scan → baris masuk ≤300 ms p95 pada 5.000 SKU; SKU duplikat → 422 | G-06, UI kritik §4.1 |
| US-009 | Sebagai owner, saya ingin harga jual dan harga modal dikelola di tempat yang jelas dengan izin terpisah, supaya kasir tidak bisa mengubah harga | P0 | Import ubah modal 150 produk tuntas; kasir 0 kolom modal dirender | D-006, D-009 |
| US-010 | Sebagai kasir, saya ingin memilih nominal produk digital dari master harga per provider dan tier, supaya tidak mengetik harga pulsa tiap transaksi | P0 | 35 baris provider×nominal; lookup ≤100 ms p95; nota pakai snapshot harga | G-06, C-14 |

### Modul C — Stok

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-011 | Sebagai staff, saya ingin mencatat stok masuk & keluar dengan riwayat mutasi pergerakan, supaya saldo stok bisa ditelusuri sampai dokumen sumbernya | P0 | Dua transaksi paralel stok terakhir → 1 sukses 1 ditolak, stok 0, 0 negatif; Σ mutasi = saldo akhir | D-008 butir 4, G-12 |
| US-012 | Sebagai kasir/staff, saya ingin mengajukan penyesuaian stok dan mendapat approval, supaya selisih stok punya penanggung jawab | P0 | Stok baru berubah setelah approve; creator ≠ approver; 1 jurnal kerugian | G-13, D-009 |
| US-013 | Sebagai staff, saya ingin melakukan opname fisik dan melihat selisih per SKU, supaya akurasi stok terbukti bukan diklaim | P0 | 30 SKU selesai ≤10 menit median; akurasi ≥98% setelah approve | C-10, G-01 |
| US-014 | Sebagai owner, saya ingin daftar stok menipis di Ringkasan, supaya barang habis tidak ditemukan saat pelanggan minta | P0 | Daftar tampil ≤1,5 detik p95; 10 SKU threshold tepat; empty state edukatif | visi §4.01 |

### Modul D — POS & transaksi

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-015 | Sebagai kasir, saya ingin menambah item lewat scan/pencarian dan memarkir transaksi tanpa mouse, supaya transaksi cepat dan tidak mengganggu antrean | P0 | Selesai ≤15 detik; parkir & pulihkan keranjang identik; 0 keystroke mouse | UI kritik §4.2 |
| US-016 | Sebagai kasir, saya ingin menerima tunai/non-tunai dengan kembalian yang dibulatkan secara terbuka, supaya kembalian tidak muncul sebagai selisih kas | P0 | Total Rp47.350 dibayar Rp50.000 → kembalian Rp2.700 + beban pembulatan Rp50; 100 kasus pembulatan half-up lulus | D-011, N-2 |
| US-017 | Sebagai kasir, saya ingin melihat utang lama pelanggan sebelum menutup transaksi baru, supaya piutang lama tidak terlupakan | P0 | Banner piutang 100% tampil sebelum tombol Bayar; sebagian tanpa pelanggan → diblokir | UI kritik §5.1–§5.3, G-14 |
| US-018 | Sebagai owner, saya ingin diskon dibatasi per role dan di atas batas butuh persetujuan + alasan, supaya margin tidak bocor lewat diskon liar | P0 | ≤5% kasir langsung; 12% butuh manager; >30% ditolak 422; creator ≠ approver | G-11, D-008 |
| US-019 | Sebagai kasir, saya ingin klik/retry ganda tidak menghasilkan transaksi ganda, supaya stok dan kas tidak dobel | P0 | 10 kiriman paralel key sama → tepat 1 nota; retry setelah timeout → hasil asli | D-008 butir 1 |
| US-020 | Sebagai kasir, saya ingin struk bisa dibagikan/dicetak PDF 58mm & 80mm dengan data lengkap, supaya pelanggan punya bukti sah | P0 | 12 blok wajib lengkap; 2 format jalan pada printer nyata; sisa piutang wajib bila sebagian | D-015, UI kritik §11.2 |
| US-021 | Sebagai owner, saya ingin setiap cetak ulang struk berjejak audit, supaya struk tidak bisa dipakai memanipulasi bukti pembayaran | P0 | Cetak ulang minta alasan + tanda "SALINAN"; audit `receipt.print` copy_no bertambah; kasir tanpa izin 403/0 tombol | D-015, UI kritik §11.3 |
| US-022 | Sebagai owner, saya ingin nomor nota unik, berurutan tanpa lompatan, per tenant+cabang+periode, supaya audit pajak tidak mempertanyakan nomor bolong | P0 | 200 nota → 0001..0200 tanpa gap; 50 kegagalan terkontrol → 0 nomor terpakai | N-3 |

### Modul E — Produk digital

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-023 | Sebagai kasir, saya ingin mencatat transaksi pulsa dengan nomor tujuan dan referensi provider, supaya transaksi digital punya identitas yang bisa dilacak | P0 | Tersimpan ≤2 detik; nomor <10 digit → 422; snapshot modal+jual tersimpan | C-14, visi §5 |
| US-024 | Sebagai owner, saya ingin status pending tidak pernah dihitung sebagai sukses atau gagal, supaya profit dan kas tidak pernah salah karena transaksi yang belum tuntas | P0 | Pending 24 jam → 0 perubahan otomatis, 0 kontribusi profit/kas; tanpa referensi tidak bisa di-sukseskan; pending >60 menit diberi flag tindak lanjut | G-07, D-008 butir 5 |
| US-025 | Sebagai owner, saya ingin saldo supplier dan mutasi depositnya tercatat, supaya modal digital tidak hilang dari pembukuan | P0 | Deposit Rp1.000.000: saldo +1.000.000, kas −1.000.000, 0 beban; sukses modal 50.000 → saldo −50.000 + COGS 50.000 | G-05, N-6 |
| US-026 | Sebagai owner, saya ingin sengketa provider tercatat sebagai akun kerugian sementara dengan bukti, supaya saya tahu berapa uang yang masih ditahan provider | P0 | Baris sengketa memuat nominal, ref provider, bukti, umur; penutupan tanpa bukti ditolak | N-5 |

### Modul F — Shift & tutup buku

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-027 | Sebagai kasir, saya ingin membuka shift dengan float awal yang berasal dari kas kecil, supaya uang laci punya asal-usul | P0 | Float Rp300.000: kas kecil −300.000, laci +300.000, 1 dokumen transfer; 2 shift aktif dilarang | G-01, N-6 |
| US-028 | Sebagai kasir, saya ingin menutup shift dengan menghitung uang fisik dan melihat selisih, supaya pertanggungjawaban tidak menebak | P0 | Tanpa isi counted tidak bisa tutup; selisih −Rp12.000 butuh alasan + approval owner | C-05, G-01, D-010 |
| US-029 | Sebagai owner, saya ingin menutup buku harian dengan tanggal bisnis yang benar termasuk transaksi lewat tengah malam, supaya laporan harian tidak salah hari | P0 | ≥13/14 hari EOD tercatat; EOD diblokir bila ada shift terbuka; transaksi 00:30 dengan cut-off 03:00 → business_date hari sebelumnya | N-1, D-010 |
| US-030 | Sebagai owner, saya ingin periode terkunci setelah tutup buku dan koreksi dilakukan lewat entri baru, supaya angka lama tidak bisa diubah diam-diam | P0 | Entri bertanggal periode terkunci → 409; reopen owner ≤3 hari + audit; entri lama 0 baris berubah | C-06, D-010 |

### Modul G — Keuangan

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-031 | Sebagai kasir, saya ingin mencatat pengeluaran operasional dengan bukti, supaya uang keluar punya dasar | P0 | Pengeluaran >Rp100.000 tanpa bukti ditolak; kas −150.000, beban +150.000, 1 jurnal | C-07, G-01 |
| US-032 | Sebagai owner, saya ingin buku kas & ledger double-entry yang selalu seimbang, supaya saldo kas bisa dipertanggungjawabkan | P0 | Σ debit = Σ kredit 100% entri; jurnal tidak seimbang gagal COMMIT; 8 jenis posting lulus | D-005, C-07 |
| US-033 | Sebagai owner, saya ingin kas kecil terpisah dari kas besar, supaya rekonsiliasi laci tidak selalu tampak selisih | P0 | Transfer 300.000 → 2 akun benar; selisih shift diatribusi ke shift & kasir; 2 saldo tampil terpisah | N-6 |
| US-034 | Sebagai owner, saya ingin membedakan modal, pinjaman pribadi, dan prive saya, supaya profit tidak terdistorsi uang pribadi | P0 | Setoran modal → 0 efek profit; loan → liabilitas pemilik; prive → draw, 0 beban | G-09, C-07 |
| US-035 | Sebagai owner, saya ingin profit = omzet − HPP − beban, bukan omzet, supaya keputusan saya berdasar laba nyata | P0 | Delta Rp0 vs recompute independen pada 20 transaksi/hari; pending 0 kontribusi; 2 angka terpisah di dashboard | visi §2, C-07 |
| US-036 | Sebagai owner, saya ingin selisih pembulatan kembalian jadi akun tersendiri, supaya alarm selisih kas tidak penuh noise | P0 | Σ selisih pembulatan hari = Σ akun Pembulatan Kas (delta 0); 0 selisih kas teratribusi ke pembulatan | D-011, N-2 |

### Modul H — Piutang & pelanggan

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-037 | Sebagai kasir, saya ingin mencatat pembayaran piutang dengan alokasi FIFO dan struk penerimaan sendiri, supaya cicilan tidak masuk ke nota yang salah | P0 | Bayar Rp250.000 atas nota 100.000+200.000 → nota lama lunas, sisa 50.000, 1 struk, 1 entri kas; 0 aksi hapus | UI kritik §5.5, G-14 |
| US-038 | Sebagai owner, saya ingin daftar umur piutang dengan jatuh tempo, supaya saya bisa menagih sebelum lupa | P0 | 12 nota umur 3–90 hari → bucket 0–30/31–60/>60 benar 12/12; daftar ≤1,5 detik p95 | G-14, UI kritik §5.2 |
| US-039 | Sebagai owner, saya ingin write-off piutang hanya bisa saya lakukan dengan alasan, supaya kerugian punya jejak keputusan | P0 | Kasir → 403; owner → piutang 0, beban tak tertagih naik, 1 audit, 0 hard delete | G-14, D-009 |
| US-040 | Sebagai owner, saya ingin pencatatan pelanggan yang mengizinkan satu nomor HP dipakai keluarga dan menawarkan gabung duplikat, supaya piutang menempel ke orang yang benar | P0 | Nomor sama → peringatan, bukan blokir; 2 catatan piutang keluarga tetap terpisah; merge owner-only berjejak audit | N-8, `00-RINGKASAN-KRITIK.md` §5 |

### Modul I — Pembelian & supplier

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-041 | Sebagai owner, saya ingin membuat PO dan menerima barang dengan harga beli yang tercatat, supaya modal & stok akurat | P0 | Terima 10 unit → stok +10, utang +total, 1 jurnal; harga beli berbeda → cost layer MAC diperbarui | C-13, visi §6 Workflow B |
| US-042 | Sebagai owner, saya ingin menerima barang sebagian dan menyisakan backorder, supaya utang supplier tidak melebihi barang yang benar-benar datang | P0 | PO 10 → terima 4 lalu 6 = 2 dokumen, utang hanya 4 lalu 6; cancel sisa → utang tidak memuat 6 | N-4 |
| US-043 | Sebagai owner, saya ingin mencatat utang supplier dan pembayarannya, supaya posisi hutang toko jelas | P0 | Bayar 1.200.000 atas utang 2.000.000 → sisa 800.000, kas −1.200.000, status partial; lebih bayar → 422 | G-16 (dasar) |

### Modul J — Void & refund

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-044 | Sebagai owner, saya ingin pembatalan transaksi terkonfirmasi dilakukan sebagai reversal ber-otorisasi, bukan edit/hapus, supaya bukti transaksi tidak bisa dihapus | P0 | >Rp100.000 → approve owner, creator ≠ approver; 0 UPDATE pada nota asli; tanpa alasan → 422; di luar window 7 hari → owner-only | C-16, D-008, D-009 |
| US-045 | Sebagai kasir, saya ingin memproses retur barang dengan kondisi barang dan metode pengembalian, supaya stok & kas benar setelah pelanggan mengembalikan | P0 | Retur layak jual → stok +1 & kas −25.000; retur rusak → 0 tambahan qty jual, tercatat kerugian; refund ke piutang → kas 0 | G-03, C-16 |

### Modul K — Migrasi & saldo awal

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-046 | Sebagai owner, saya ingin mengimpor produk, pelanggan, dan piutang awal dari Excel, supaya konter existing bisa pindah tanpa menghitung ulang | P0 | 150/150 baris valid masuk ≤60 detik; 145 sukses + 5 gagal dilaporkan per baris; piutang awal = total file | G-08, `00-RINGKASAN-KRITIK.md` §2 K |
| US-047 | Sebagai owner, saya ingin memasukkan saldo awal stok/kas/piutang dan merekonsiliasinya, supaya titik mulai pembukuan jujur | P0 | Jurnal pembuka Σ debit = Σ kredit; selisih masuk akun "Selisih Saldo Awal"; 100% SKU opname awal terhitung | G-08, ops §8 |

### Modul L — Laporan & ekspor

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-048 | Sebagai owner, saya ingin laporan harian yang memisahkan omzet, profit, kas, pengeluaran, piutang baru, dan selisih shift, supaya saya tahu kondisi hari itu | P0 | Memuat 6 angka; delta profit Rp0 vs recompute; angka hari yang sudah EOD identik besoknya | visi §2, C-10 |
| US-049 | Sebagai owner, saya ingin laporan stok dan piutang yang cocok dengan data transaksi, supaya saya bisa mempercayai sistem | P0 | Laporan stok ≤2 detik p95 pada 5.000 produk, Σ nilai stok delta 0; total sisa piutang = Σ DB | C-10 |
| US-050 | Sebagai owner, saya ingin mengekspor laporan ke CSV dan PDF, supaya angka bisa dibawa keluar dan dibahas dengan pihak lain | P0 | 10.000 baris CSV ≤30 detik dengan jumlah baris tepat; PDF harian ≤5 detik dengan 5 blok angka | C-15, visi §4.07 |

### Modul M — Durabilitas, retensi, exit

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-051 | Sebagai owner, saya ingin backup harian terenkripsi dengan kunci di luar VPS, supaya data tidak hilang bersama satu mesin | P0 | 7/7 backup terenkripsi; tanpa kunci tidak terbaca; anchor audit harian ke WORM; RPO 0 transaksi terkonfirmasi | G-12, D-012 |
| US-052 | Sebagai owner, saya ingin restore drill bulanan dengan RTO terukur, supaya backup tidak jadi ilusi | P0 | Restore ≤4 jam RTO, 0 kehilangan data hari terakhir, waktu aktual tercatat; belum drill → status "belum diverifikasi" | F (lintas-lane), D-012 butir 3 |
| US-053 | Sebagai owner konter, saya ingin bisa membawa seluruh data saya keluar dalam format siap pakai, supaya saya tidak terkunci pada vendor | P0 | Arsip CSV per tabel + manifest JSON ≤7 hari kerja; restore arsip ke DB kosong menghasilkan jumlah baris sama; 0 biaya | N-10, C-15 |
| US-054 | Sebagai owner, saya ingin catatan transaksi tersimpan 10 tahun namun identitas pelanggan bisa dianonimkan atas permintaan, supaya kewajiban pembukuan dan hak subjek data dua-duanya terpenuhi | P0 | Permintaan hapus diproses ≤3×24 jam dengan pseudonimisasi + 0 baris finansial hilang; policy retensi ≥10 tahun aktif, 0 purge lebih pendek | D-013 butir 3–4, K-3 |

### Modul N — Operasi & dukungan

| ID | Story | Prioritas | AC ringkas | Rujukan |
|---|---|---|---|---|
| US-055 | Sebagai owner, saya ingin daftar perangkat keras yang didukung, supaya hari pertama pilot tidak dihabiskan menebak printer/scanner | P0 | Printer 58mm & 80mm cetak 2/2; scanner HID mengisi pencarian tanpa driver; 1366×768 tanpa scroll horizontal; merek yang diuji diperbarui setelah pilot | N-7 |
| US-056 | Sebagai kasir, saya ingin tahu siapa yang menjawab saat sistem macet jam 20:00, supaya operasional tidak berhenti tanpa arah | P0 | Insiden P1 respons pertama ≤30 menit pada 08:00–21:00 WIB; P2 ≤4 jam kerja; P3 ≤1 hari kerja; insiden ≥2 jam → MTTR ≤30 menit terukur | N-9, D-012 |

**Jumlah story P0: 56.** Seluruh 56 punya AC Given/When/Then ber-angka di §5 dan baris penuh di matriks traceability §9.

---

## 5. Acceptance criteria (Given/When/Then)

Aturan: setiap AC wajib punya **angka** dan **cara verifikasi** (D-016 butir 2). Threshold yang ditandai `[ASUMSI A-4]` diukur dan direvisi saat pilot. AC tanpa angka = tidak sah.

### Modul A — Akses, identitas, audit

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-001.1 | User aktif dengan email & password benar | Submit kredensial | Sesi cookie SPA terbit, redirect `/dashboard`, p95 ≤2 detik dari 20 percobaan; cookie `HttpOnly`+`Secure`+`SameSite` | Benchmark login 20×; inspeksi header Set-Cookie |
| AC-001.2 | 5 login gagal berturut-turut dalam 15 menit | Submit percobaan ke-6 | Respons 429, akun terkunci 15 menit, pesan eksplisit; 0 sesi terbit | Test limiter otomatis |
| AC-001.3 | Sesi aktif | Tidak ada aktivitas 12 jam, lalu request baru | 401, redirect login, 0 field data bisnis pada respons error | Test kedaluwarsa sesi |
| AC-002.1 | 2 user aktif di 1 terminal | User A lock, user B masukkan PIN 6 digit | Transaksi berikutnya teratribusi B (kolom `actor` = B) dalam ≤5 detik | E2E multi-user; query audit |
| AC-002.2 | Terminal tidak tersentuh 2 menit | Ada aktivitas | Layar terkunci, butuh PIN, DOM bersih dari data nota & keranjang sebelumnya (0 elemen data) | Test idle timer; snapshot DOM setelah lock |
| AC-002.3 | PIN user salah 5× | Percobaan ke-6 | PIN terkunci, hanya owner bisa reset, 1 baris audit lockout | Test PIN lockout |
| AC-003.1 | Owner di `/settings` | Buat user role kasir scope branch-1 | 100% sel matriks izin berperilaku benar; endpoint `/finance` oleh user itu → 403 | Test matriks izin (role × endpoint) |
| AC-003.2 | User punya 120 transaksi | Kirim permintaan hapus user | 409, user dinonaktifkan (soft), 1 baris audit | E2E + query audit |
| AC-004.1 | Request sebagai kasir | `GET /api/products?include=cost_price` | 200, 0 field `cost_price`/`margin`/`nilai_stok` pada JSON | Contract test respons (assert field absen) |
| AC-004.2 | Route baru ditambahkan tanpa entri matriks isolasi | Jalankan test suite | Suite gagal, exit code ≠ 0 | CI gate `TenantIsolationTest` |
| AC-004.3 | 37 aksi tulis terdaftar | Uji tiap aksi sebagai kasir & staff | 100% aksi tanpa izin → 403, 0 aksi lolos | Test otorisasi matriks |
| AC-005.1 | `audit_logs` berisi data | Jalankan `UPDATE` dan `DELETE` | Keduanya ditolak (exception + REVOKE), 0 baris berubah | `AuditImmutableTest` di CI |
| AC-005.2 | 20 transaksi sampel menyentuh uang/stok | Query `audit_logs` per entitas | 100% transaksi punya ≥1 baris audit dengan actor, waktu UTC, before/after, alasan bila void/diskon/adjust | Query SQL join audit vs transaksi |
| AC-005.3 | Hash chain terbentuk | Verifikasi rantai, lalu ubah 1 baris manual | 100% baris cocok sebelum modifikasi; setelah 1 baris diubah → mismatch terdeteksi | Skrip verifikasi hash chain |
| AC-006.1 | Tenant baru dengan 0 produk | Login owner pertama kali | Wizard ≤5 langkah, selesai ≤10 menit (5 partisipan); data contoh dapat dihapus dalam 1 aksi | Task test 5 partisipan |
| AC-006.2 | Data contoh aktif | Buka laporan & dashboard | Setiap baris contoh berlabel "CONTOH"; 0 baris contoh masuk KPI (count = 0) | Query laporan dengan flag `is_sample` |

### Modul B — Katalog

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-007.1 | Owner terautentikasi | Simpan produk barang (nama, kategori, satuan, harga jual, harga modal, stok awal) | Tersimpan ≤1 detik, muncul di daftar, 1 baris audit | E2E + `SELECT` |
| AC-007.2 | Produk punya 12 baris transaksi | Kirim permintaan hapus permanen | 409, hanya nonaktif; riwayat transaksi 0 baris hilang | E2E + query |
| AC-007.3 | Produk tanpa pergerakan stok | Hapus dengan konfirmasi ketik nama produk | Terhapus, 1 baris audit, 0 baris pada `stock_movements` | E2E + query audit |
| AC-008.1 | Katalog 5.000 SKU | Scan barcode lewat reader HID (ketik + Enter) | Baris masuk keranjang ≤300 ms p95, fokus kembali ke input pencarian, 0 baris ganda dari 1 scan | Benchmark + E2E scan |
| AC-008.2 | SKU sama sudah ada di tenant yang sama | Simpan produk baru | 422, pesan menyebut field SKU, 0 baris tersimpan; SKU sama di tenant lain → 201 | Unit test unique index komposit |
| AC-009.1 | 150 produk | Import ubah harga modal | 150/150 baris terupdate, 150 baris audit, harga jual 0 baris berubah | Test import + query |
| AC-009.2 | User kasir | Buka tabel produk | 0 kolom harga modal/margin/nilai stok dirender; 0 field tersebut pada respons API | Snapshot DOM + assert JSON |
| AC-010.1 | 5 provider × 7 nominal (5k/10k/25k/50k/100k/200k/500k) × 2 tier | Simpan master harga | 35–70 baris valid, lookup saat jual ≤100 ms p95 | Seed test + benchmark |
| AC-010.2 | Nota digital sudah tersimpan | Ubah harga master setelahnya, lalu buka nota lama | Nota memakai harga snapshot; selisih Rp0 antara nilai nota dan nilai saat transaksi | Test snapshot harga |

### Modul C — Stok

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-011.1 | Stok produk 10 | Jual 2 dan terima 5 | `qty_on_hand` = 13, 2 baris `stock_movements` dengan referensi nota & PO, saldo berurutan | Query atomik |
| AC-011.2 | Stok tersisa 1 | 1.000 permintaan paralel menjual 1 unit | Tepat 1 sukses, sisanya 409; `qty_on_hand` = 0; 0 baris stok negatif | Concurrency test 1.000 request |
| AC-011.3 | 1 bulan mutasi | Buka laporan mutasi, filter produk & rentang | Σ qty mutasi = saldo akhir (delta 0) untuk 100% produk sampel 30 SKU | Recompute SQL |
| AC-012.1 | Kasir mengajukan adjustment −5 (rusak) | Submit | Status menunggu approval, `qty_on_hand` belum berubah (delta 0) | E2E |
| AC-012.2 | Owner membuka approval | Approve | Stok −5, 1 jurnal kerugian selisih 5 × unit cost, 2 audit baris dengan actor berbeda | Query + assert realisasi |
| AC-012.3 | Adjustment dibuat user X | User X approve miliknya | 403 (creator ≠ approver), stok tetap | Test SoD |
| AC-013.1 | 30 SKU disiapkan | Staff input hitung fisik | Sistem menampilkan selisih per SKU; median waktu penyelesaian 30 SKU ≤10 menit (5 partisipan) | Task test + stopwatch |
| AC-013.2 | Opname menunggu approval | Owner approve | Akurasi stok ≥98% pada 30 SKU sampel; 100% SKU punya baris penyesuaian | Hitung ulang fisik + query |
| AC-014.1 | 10 SKU berada ≤ reorder point | Buka `/dashboard` | 10 SKU muncul di daftar stok menipis, render ≤1,5 detik p95, 0 SKU di luar threshold muncul | Seed + benchmark |
| AC-014.2 | 0 SKU menipis | Buka `/dashboard` | Empty state edukatif tampil, 0 spinner tanpa akhir, 0 request gagal | E2E empty state |

### Modul D — POS & transaksi

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-015.1 | POS terbuka, katalog terisi | Scan 1 barang, cari manual 1, ubah qty barang ketiga jadi 2 — tanpa mouse | Selesai ≤15 detik (target internal ≤10 detik), 0 penggunaan mouse, total benar | Task test 5 partisipan + stopwatch |
| AC-015.2 | Keranjang 3 item dengan diskon baris | `F5` parkir, lalu `F6` pulihkan | Keranjang kembali identik (3 item, qty & diskon sama), 0 duplikat baris | E2E |
| AC-015.3 | Produk tidak ditemukan | Cari string "kas" | Empty state dengan aksi "Tambah produk" & "Cari semua kategori", hasil ≤300 ms p95 | E2E + benchmark |
| AC-016.1 | Total nota Rp47.350, pembulatan Rp100 aktif | Bayar tunai Rp50.000 | Kembalian tampil Rp2.700 (half-up dari Rp2.650); jurnal: kas +Rp47.300, beban Pembulatan Kas Rp50, pendapatan Rp47.350 (seimbang) | Unit test pembulatan (100 kasus) + query jurnal |
| AC-016.2 | Pembulatan dimatikan tenant | Bayar Rp50.000 atas total Rp47.350 | Kembalian Rp2.650 tepat, 0 baris akun pembulatan | Test setting |
| AC-016.3 | Nota dibayar non-tunai | Submit pembayaran QRIS/transfer | Kas tunai 0 (delta 0), akun non-tunai +total, 1 jurnal, status settlement ditandai `belum direkonsiliasi` | Query + snapshot |
| AC-017.1 | Pelanggan punya piutang Rp350.000 dari 2 nota | Tempel pelanggan di POS | Banner piutang tampil (nominal, jumlah nota, umur hari) sebelum tombol Bayar aktif; 100% dari 10 percobaan | E2E + task test |
| AC-017.2 | Pembayaran sebagian tanpa pelanggan | Pilih "sebagian" lalu bayar | Diblokir, pesan persis "Pembayaran sebagian butuh pelanggan. Tempel pelanggan sekarang (F3).", 0 nota tersimpan | E2E |
| AC-017.3 | Total nota Rp200.000, dibayar Rp50.000 | Simpan | Kas +Rp50.000; piutang +Rp150.000; status pembayaran `partial`; pendapatan Rp200.000; delta recompute Rp0 | Recompute SQL |
| AC-018.1 | Kasir beri diskon 3% | Simpan | Diterapkan langsung, total berkurang tepat, snapshot diskon tersimpan | Unit + query |
| AC-018.2 | Kasir beri diskon 12% (>5% `[ASUMSI A-4]`) | Simpan tanpa approval | 403 + `approval_request` dibuat; setelah manager approve → tersimpan; 2 audit baris actor berbeda | E2E + test SoD |
| AC-018.3 | Diskon >30% (batas keras `[ASUMSI A-4]`) atau total jadi ≤Rp0 | Submit | 422 dengan pesan batas, 0 baris jurnal | Unit test |
| AC-019.1 | 1 permintaan penjualan dengan idempotency key K | Kirim 10× paralel | Tepat 1 nota, 10 respons menunjuk id nota sama, stok berkurang 1×, 1 jurnal | Parallel test |
| AC-019.2 | Permintaan sukses tetapi klien timeout | Kirim ulang key sama | Hasil asli dikembalikan, 0 duplikat, 0 mutasi tambahan | Test injeksi timeout |
| AC-020.1 | Nota tersimpan | Tekan Cetak | 2 format dokumen (58mm & 80mm) terhasilkan dengan 12 blok wajib lengkap; nomor nota identik antar format | Cetak pada printer nyata + checklist field otomatis |
| AC-020.2 | Nota dengan pembayaran sebagian | Cetak | Blok piutang memuat sisa & jatuh tempo (≥1 baris), nilai = sisa di DB | Snapshot + query |
| AC-021.1 | Nota sudah dicetak 1× | Cetak ulang | Dialog alasan wajib; dokumen bertanda "SALINAN cetakan ke-2"; 1 audit `receipt.print` dengan `copy_no=2` | Query audit |
| AC-021.2 | User kasir tanpa izin `transaction.receipt.reprint` | Buka detail nota | 0 elemen tombol cetak ulang; panggilan endpoint → 403 | Snapshot DOM + API test |
| AC-021.3 | Nota sudah di-reversal | Cetak | Dokumen bertanda "DIBATALKAN"; 0 dokumen bersih tanpa penanda | Snapshot |
| AC-022.1 | 1 business_date, 1 cabang | Simpan 200 nota berurutan | Nomor 0001..0200 kontinu, 0 lompatan, 0 duplikat | Query + assert sequence |
| AC-022.2 | 50 transaksi gagal karena injeksi error di tengah | Rollback seluruhnya | 0 nomor terpakai/bolong setelah 50 kegagalan terkontrol | Failure injection + query sequence |

### Modul E — Produk digital

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-023.1 | Master harga pulsa 50k tersedia | Kasir pilih nominal, isi nomor tujuan valid, submit | Nota digital tersimpan ≤2 detik dengan snapshot harga modal & jual, nomor tujuan tersimpan ter-normalisasi | E2E + query snapshot |
| AC-023.2 | Nomor tujuan 6 digit | Submit | 422 dengan pesan format (10–14 digit), 0 nota tersimpan | Unit test validasi |
| AC-024.1 | Transaksi digital status `pending` | Diamkan 24 jam tanpa aksi | Status tetap `pending` (0 perubahan otomatis), kontribusi profit Rp0 dan kas Rp0 untuk transaksi itu | Test waktu + recompute |
| AC-024.2 | Kasir menandai sukses dengan referensi provider | Simpan | COGS pulsa diakui, saldo supplier −modal, profit +margin, 1 audit baris | Query jurnal + trial balance |
| AC-024.3 | Kasir menandai gagal padahal saldo supplier sudah terpotong | Simpan | Tercatat 1 baris sengketa (nominal modal, ref provider, status `terbuka`), profit hari itu delta Rp0 dari kasus ini | Query |
| AC-024.4 | Status `pending` sudah 60 menit `[ASUMSI A-4]` | Buka daftar transaksi digital | Baris diberi flag "perlu tindak lanjut"; status tetap `pending` (0 auto-fail) | Test + snapshot |
| AC-025.1 | Saldo supplier Rp0 | Catat deposit Rp1.000.000 dari kas besar | Saldo supplier +Rp1.000.000, kas −Rp1.000.000, 0 baris beban, 1 jurnal seimbang | Query + trial balance |
| AC-025.2 | Saldo supplier Rp500.000 | Catat transaksi sukses modal Rp50.000 | Saldo 450.000, COGS 50.000, 1 baris mutasi saldo | Query |
| AC-025.3 | Saldo supplier Rp20.000 | Submit transaksi sukses modal Rp50.000 | Peringatan "saldo supplier kurang"; transaksi ditolak bila saldo akan negatif, 0 mutasi saldo | Unit test |
| AC-026.1 | Pulsa gagal, saldo supplier terpotong Rp50.000 | Owner buka daftar sengketa | Baris memuat nominal 50.000, ref provider, bukti terlampir, umur hari, status; daftar muat ≤2 detik p95 | E2E + query |
| AC-026.2 | Provider mengkredit balik Rp50.000 | Catat penyelesaian sengketa | Beban sengketa berkurang 50.000, saldo supplier +50.000, profit tidak berubah ganda (delta 0 dari transaksi asli) | Query trial balance |
| AC-026.3 | Sengketa tanpa bukti lampiran | Tutup sengketa sebagai rugi | Ditolak 422, status tetap `terbuka` | Unit test |

### Modul F — Shift & tutup buku

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-027.1 | Kas kecil bersaldo Rp500.000 | Buka shift dengan float Rp300.000 | Kas kecil 200.000, laci shift 300.000, 1 dokumen transfer kas, 1 audit | Query |
| AC-027.2 | User sudah punya shift aktif | Coba buka shift kedua di terminal yang sama | 409, 1 shift aktif per user per terminal; 0 shift baru terbuat | Unit test |
| AC-028.1 | Shift dengan penjualan tunai | Buka dialog tutup shift | Sistem menampilkan `cash_expected`; tombol tutup non-aktif sampai `cash_counted` diisi; 0 shift tertutup tanpa rekonsiliasi | E2E |
| AC-028.2 | Variance −Rp12.000 (> Rp10.000 `[ASUMSI A-4]`) | Tutup dengan alasan + approve owner | Diblokir tanpa approval; setelah approve: shift tertutup, 1 jurnal selisih kas Rp12.000, 2 audit baris actor berbeda | E2E + query audit |
| AC-028.3 | Variance Rp0 | Tutup | Tertutup tanpa approval, 0 baris jurnal selisih | Unit test |
| AC-029.1 | Konter beroperasi 14 hari | Owner menjalankan EOD setiap hari | ≥13 dari 14 hari EOD tercatat pada log; setiap EOD memblokir entri jurnal bertanggal itu | Log EOD + query period lock |
| AC-029.2 | Ada 1 shift masih terbuka pada business_date D | Jalankan EOD untuk D | Ditolak, respons memuat daftar shift terbuka, 0 lock terbuat | E2E |
| AC-029.3 | Cut-off tenant 03:00 WIB | Simpan transaksi 2026-11-26 00:30, 02:59, 03:00, 03:01 | `business_date` = 2026-11-25, 2026-11-25, 2026-11-26, 2026-11-26 (4/4 benar) | Unit test batas waktu (10 kasus) |
| AC-030.1 | EOD untuk business_date D selesai | Simpan pengeluaran dengan business_date D | 409, pesan periode terkunci, 0 baris tersimpan | E2E |
| AC-030.2 | EOD D 2 hari lalu (≤3 hari `[ASUMSI A-4]`) | Owner reopen dengan alasan | Periode terbuka, 1 audit reopen, EOD ulang dihitung ulang | E2E + query audit |
| AC-030.3 | Bulan sudah period close | Reopen satu hari di bulan itu | 409, 0 reopen | Unit test |
| AC-030.4 | Periode terkunci, koreksi dibutuhkan | Catat entri koreksi | Entri baru bertanggal business_date berjalan + referensi dokumen asli; 0 baris jurnal lama berubah | Query + assert 0 UPDATE |

### Modul G — Keuangan

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-031.1 | Pengeluaran Rp150.000 (> Rp100.000 `[ASUMSI A-4]`) | Submit tanpa lampiran bukti | Ditolak 422, pesan "bukti wajib untuk pengeluaran > Rp100.000", 0 baris tersimpan | E2E |
| AC-031.2 | Pengeluaran Rp150.000 dengan bukti | Simpan | Kas −150.000, beban +150.000, 1 jurnal seimbang, 1 audit | Query |
| AC-032.1 | 1 hari transaksi | Buka buku kas | Σ debit = Σ kredit untuk 100% entri; trial balance selisih Rp0 | Recompute SQL independen |
| AC-032.2 | Jurnal tidak seimbang disuntik (debit ≠ kredit) | COMMIT | Gagal pada deferred constraint, 0 baris tersimpan | Failure injection |
| AC-032.3 | 8 jenis posting (penjualan, pengeluaran, piutang, pembayaran piutang, utang supplier, pembulatan, kas kecil, equity/draw) | Jalankan semua | 8/8 memakai double-entry, 0 posting single-entry | Test suite jurnal |
| AC-033.1 | Kas kecil Rp500.000 | Transfer Rp300.000 ke float shift | Kas kecil 200.000, laci 300.000, 1 dokumen bernomor | Query |
| AC-033.2 | Shift expected 300.000, counted 297.000 | Tutup shift | Selisih −3.000 diatribusi ke shift & kasir, kas kembali sesuai counted, 1 jurnal selisih | Query |
| AC-033.3 | Buka `/finance` | — | Saldo Kas Kecil & Kas Besar tampil sebagai 2 angka terpisah; 0 pencampuran akun | Snapshot + query akun |
| AC-034.1 | Kas toko Rp0 | Catat setoran modal Rp10.000.000 | Kas +10.000.000, Equity Modal +10.000.000, 0 baris pendapatan, delta profit Rp0 | Recompute profit |
| AC-034.2 | — | Catat pinjaman owner Rp2.000.000 | Kas +2.000.000, Liabilitas Pemilik +2.000.000, delta profit Rp0 | Recompute |
| AC-034.3 | — | Catat prive Rp1.000.000 | Kas −1.000.000, Draw −1.000.000 (bukan beban), delta profit Rp0 | Recompute |
| AC-035.1 | 20 transaksi sehari | Buka laporan harian | Profit = revenue − COGS − expense, delta Rp0 vs recompute SQL independen (sampel 20/hari, 14 hari) | Recompute harian |
| AC-035.2 | 5 transaksi digital `pending` | Buka laporan | 5 pending berkontribusi Rp0 pada revenue, COGS, profit, dan kas | Recompute |
| AC-035.3 | Ringkasan dibuka | — | Omzet dan profit tampil sebagai 2 angka terpisah; 0 label "profit" pada angka omzet (audit label) | Snapshot + audit label |
| AC-036.1 | 100 transaksi tunai dengan pembulatan aktif | Jalankan EOD | Σ selisih pembulatan hari = Σ baris akun Pembulatan Kas (delta Rp0) | Query |
| AC-036.2 | Shift dengan pembulatan | Tutup shift | Selisih kas = selisih riil saja; kontribusi pembulatan ke selisih kas Rp0 | Query |

### Modul H — Piutang & pelanggan

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-037.1 | 2 nota pelanggan: Rp100.000 (jatuh tempo lebih awal) & Rp200.000 | Catat pembayaran Rp250.000 | Nota 1 lunas, nota 2 sisa Rp50.000, 1 struk penerimaan, 1 entri kas +250.000, alokasi FIFO | Query |
| AC-037.2 | Sisa piutang Rp150.000 | Catat pembayaran Rp200.000 | 422 (kelebihan bukan kembalian), 0 mutasi | Unit test |
| AC-037.3 | Kasir ingin alokasi manual ke nota lebih baru | Override dengan izin manager | Alokasi manual tersimpan + 1 audit berisi alasan override | Query audit |
| AC-037.4 | Riwayat pembayaran piutang | Buka daftar | 0 aksi hapus tersedia; koreksi hanya lewat entri pembalik | Snapshot DOM + API test |
| AC-038.1 | 12 nota piutang umur 3–90 hari | Buka daftar piutang | Bucket 0–30/31–60/>60 benar 12/12; tiap tingkat punya warna + ikon Lucide + teks umur | Seed + snapshot |
| AC-038.2 | 3 nota jatuh tempo hari ini | Buka `/dashboard` | 3 nota muncul di daftar piutang jatuh tempo, render ≤1,5 detik p95 | Benchmark |
| AC-039.1 | Piutang Rp75.000 | Kasir submit write-off | 403 (owner-only), piutang tetap | API test |
| AC-039.2 | Owner write-off dengan alasan | Submit | Piutang → 0, beban piutang tak tertagih +75.000, 1 audit, 0 baris nota terhapus | Query |
| AC-040.1 | Pelanggan "Siti" 08xxxxxxxxxx sudah ada | Buat pelanggan baru dengan nomor sama | Peringatan duplikat + opsi pakai pelanggan yang ada; penyimpanan tetap diizinkan (nomor bukan unique key), 0 pemblokiran | E2E |
| AC-040.2 | 2 pelanggan (ayah & anak) memakai 1 nomor | Jual dengan pembayaran sebagian untuk masing-masing | 2 catatan piutang terpisah benar; 0 salah-tempel (delta Rp0) | E2E + query |
| AC-040.3 | 2 pelanggan duplikat | Owner merge | Piutang & riwayat tergabung, 1 audit merge, pelanggan duplikat nonaktif, 0 baris pembayaran hilang | Query |

### Modul I — Pembelian & supplier

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-041.1 | PO 10 unit aksesoris | Terima seluruhnya | Stok +10, utang supplier +total, 1 jurnal seimbang, 1 audit | Query |
| AC-041.2 | Harga beli datang berbeda dari harga PO | Terima dengan harga baru | Cost layer MAC dihitung ulang; selisih harga tercatat per baris penerimaan | Query cost layer |
| AC-042.1 | PO 10 unit | Terima 4, lalu 6 | 2 dokumen penerimaan, stok +10 total, utang bertambah 4 lalu 6 saja, PO tertutup setelah 10/10 | Query |
| AC-042.2 | PO 10, sudah terima 4 | Batalkan sisa 6 | Status PO `closed-partial`, utang tidak memuat 6, 1 audit pembatalan | Query |
| AC-042.3 | Pengiriman kedua terlambat | Buka daftar PO | Hari keterlambatan tercatat (contoh 7), sisa 6 unit tampil sebagai backorder | Unit test |
| AC-043.1 | Utang supplier Rp2.000.000 | Bayar Rp1.200.000 | Sisa 800.000, kas −1.200.000, status `partial`, 1 jurnal | Query |
| AC-043.2 | Sisa utang Rp800.000 | Bayar Rp1.000.000 | 422, 0 mutasi kas | Unit test |

### Modul J — Void & refund

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-044.1 | Nota terkonfirmasi Rp5.000.000 (> Rp100.000 `[ASUMSI A-4]`) | Kasir submit reversal | 403 tanpa approval owner; setelah approve tersimpan; 2 audit baris dengan actor berbeda | Test SoD |
| AC-044.2 | Reversal disetujui | Eksekusi | Stok kembali, kas terbalik, piutang dibalik, 1 jurnal reversal; status `reversed`; 0 `UPDATE` pada baris nota asli | Query + assert 0 UPDATE (trigger) |
| AC-044.3 | Nota tanggal 8 hari lalu (> window 7 hari `[ASUMSI A-4]`) | Kasir submit reversal | Diblokir untuk kasir; hanya owner dengan flag "di luar window" | Unit test |
| AC-044.4 | Reversal tanpa alasan | Submit | 422, 0 reversal terbuat | Unit test |
| AC-045.1 | Pelanggan retur 1 casing dari pembelian 2 | Proses retur kondisi layak jual | Stok +1, refund tunai Rp25.000, kas −25.000, 1 jurnal, 1 audit | Query |
| AC-045.2 | Retur barang kondisi rusak | Proses retur | `qty_on_hand` jual tidak bertambah (0), tercatat sebagai stok rusak + kerugian unit cost | Query |
| AC-045.3 | Retur dikembalikan sebagai pengurang piutang | Proses | Piutang −nilai retur, kas tidak berubah (delta Rp0) | Query |

### Modul K — Migrasi & saldo awal

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-046.1 | Template Excel berisi 150 produk valid | Unggah | 150/150 baris masuk, proses ≤60 detik, ringkasan hasil ditampilkan | Test import + stopwatch |
| AC-046.2 | File berisi 145 valid + 5 invalid | Unggah | 145 sukses, 5 dilaporkan dengan nomor baris & alasan; 0 baris sukses tersembunyi | Test import |
| AC-046.3 | File berisi 200 pelanggan + 120 piutang awal | Unggah | 200 pelanggan terbuat, total piutang awal = total kolom file (delta Rp0) | Query |
| AC-047.1 | Hasil hitung fisik stok, kas, piutang tersedia | Input saldo awal | Jurnal pembuka Σ debit = Σ kredit; selisih masuk akun "Selisih Saldo Awal" (0 selisih tak terklasifikasi) | Trial balance |
| AC-047.2 | 300 SKU hasil hitung | Jalankan rekonsiliasi awal | Laporan selisih per SKU memuat 100% SKU; total selisih terjelaskan | Query + hitung ulang |

### Modul L — Laporan & ekspor

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-048.1 | 1 business_date penuh | Buka laporan harian | Memuat 6 angka (omzet, profit, jumlah transaksi, kas diterima, pengeluaran, piutang baru) + selisih shift; delta profit Rp0 vs recompute | Recompute SQL |
| AC-048.2 | Laporan harian D setelah EOD D | Buka lagi keesokan hari | Semua angka identik (delta Rp0), 0 perubahan retroaktif | Snapshot 2 hari |
| AC-049.1 | 5.000 produk | Buka laporan stok | Muat ≤2 detik p95; Σ nilai stok = recompute delta Rp0 | Benchmark + recompute |
| AC-049.2 | Piutang berjalan | Buka laporan piutang | Total sisa = Σ piutang di DB (delta Rp0); bucket aging 100% konsisten dengan daftar | Recompute |
| AC-050.1 | 10.000 baris transaksi 1 bulan | Export CSV | File terunduh ≤30 detik, jumlah baris = 10.000 + 1 header, format uang tanpa desimal, encoding UTF-8 | Cek file hasil |
| AC-050.2 | Laporan harian | Export PDF | PDF ≤5 detik, memuat tanggal, 5 blok angka, 0 kolom terpotong | Cek artefak PDF |

### Modul M — Durabilitas, retensi, exit

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-051.1 | Jadwal backup harian aktif | Jalankan 7 hari | 7/7 backup sukses terenkripsi; 1 anchor audit harian ke object storage WORM | Daftar objek + uji baca |
| AC-051.2 | Arsip backup terenkripsi | Baca tanpa kunci, lalu dengan kunci | Tanpa kunci: gagal (0 baris terbaca). Dengan kunci: berhasil | Uji dekripsi manual |
| AC-051.3 | Transaksi terkonfirmasi | Ukur RPO via PITR | RPO 0: 0 transaksi terkonfirmasi hilang pada uji restore ke titik waktu | Restore ke titik spesifik + SELECT |
| AC-052.1 | Backup terakhir tersedia | Jalankan restore drill bulanan | Sistem pulih ≤4 jam (RTO `[ASUMSI A-4]`), 0 kehilangan data hari terakhir, waktu aktual tercatat | Stopwatch + SELECT |
| AC-052.2 | Belum ada drill | Klaim status backup | Status wajib "belum diverifikasi"; 0 label "siap" sebelum drill pertama lulus | Checklist + audit status |
| AC-053.1 | Tenant dengan 1 tahun data | Minta ekspor penuh | Arsip CSV per tabel + manifest JSON diserahkan ≤7 hari kerja; 100% tabel inti ada; restore ke DB kosong menghasilkan jumlah baris sama | Uji restore arsip |
| AC-053.2 | Konter memutuskan berhenti | Minta seluruh data | 0 penahanan data, 0 biaya tambahan, salinan terenkripsi diserahkan | E2E + checklist |
| AC-054.1 | Permintaan hapus data pelanggan | Proses | Identitas pelanggan dipseudonimkan ≤3×24 jam; 0 baris catatan finansial hilang; consent record diperbarui | Query + uji |
| AC-054.2 | Policy retensi aktif | Audit retensi | Catatan transaksi & audit tersimpan ≥10 tahun; 0 job penghapusan dengan masa lebih pendek | Konfigurasi + audit job |

### Modul N — Operasi & dukungan

| AC | Given | When | Then (angka) | Verifikasi |
|---|---|---|---|---|
| AC-055.1 | Unit kasir pilot | Uji perangkat | Printer 58mm & 80mm cetak sukses 2/2 via driver browser; scanner USB HID mengisi input pencarian tanpa driver (1/1); layar 1366×768 tanpa scroll horizontal | Uji perangkat nyata |
| AC-055.2 | Perangkat di luar daftar | Coba gunakan | Pesan jelas di `/settings`; daftar merek yang diuji diperbarui setelah pilot `[PERLU RISET]` | Uji + review daftar |
| AC-056.1 | Kasir tidak bisa menjual (P1) pukul 20:00 | Lapor ke kanal dukungan | Respons pertama ≤30 menit selama 08:00–21:00 WIB `[ASUMSI A-7]`; tiket tercatat dengan waktu | Log tiket |
| AC-056.2 | Insiden P2 / P3 | Lapor | P2 respons ≤4 jam kerja; P3 respons ≤1 hari kerja | Log tiket |
| AC-056.3 | Insiden ≥2 jam pada jam buka | Ukur | MTTR ≤30 menit dihitung dari deteksi, 0 insiden tanpa catatan pemulihan | Log insiden |

---

## 6. Business rules yang mengikat

### 6.1 Tanggal bisnis (`business_date`) & cut-off tutup buku (D-010, N-1)

1. Tenant punya parameter `business_day_cutoff`, default **03:00 WIB** `[ASUMSI A-7]`.
2. `business_date(t) = date(t − cutoff)`. Contoh cut-off 03:00: transaksi 2026-11-26 00:30 → `business_date` **2026-11-25**; transaksi 2026-11-26 03:30 → **2026-11-26**.
3. Waktu disimpan UTC; perhitungan `business_date` memakai zona `Asia/Jakarta`.
4. `shift.business_date` = `business_date` pada saat shift dibuka. Satu shift yang melewati tengah malam tetap milik **satu** `business_date`.
5. Laporan harian, EOD, atribusi shift, dan nomor dokumen memakai `business_date` — **bukan** `created_at`.
6. Shift yang dibuka melewati cut-off wajib diberi peringatan dan harus ditutup sebelum EOD hari bisnis itu; EOD tidak bisa dijalankan bila ada shift terbuka (§6.8).

### 6.2 Pembulatan kembalian tunai (D-011, N-2)

1. Pembulatan default **ke Rp100 terdekat, half-up**; dapat diubah per tenant (mis. Rp500) atau dimatikan.
2. Selisih pembulatan dicatat sebagai **baris jurnal tersendiri** ke akun `Pembulatan Kas` (akun beban/pendapatan lain-lain). Dilarang menyerap selisih diam-diam ke kas atau pendapatan.
3. Pembulatan **hanya berlaku pada kembalian tunai**. Pembayaran non-tunai, piutang, dan nilai nota tidak dibulatkan.
4. Pembulatan tidak pernah masuk komponen **selisih kas shift** (§6.8) dan tidak pernah masuk profit sebagai bagian HPP.
5. Nominal yang dibulatkan selalu ditampilkan ke kasir di panel bayar dan pada struk.

### 6.3 Void, reversal & refund (D-008, D-009, C-16)

1. Status lifecycle transaksi: `draft` → `confirmed` → `completed`; `voided` **hanya** dapat dicapai dari `draft`.
2. Transaksi yang sudah `confirmed` **tidak dapat di-void** dan **tidak dapat di-edit**. Pembatalan = **reversal-only**: dokumen reversal baru dengan referensi dokumen asli.
3. Setelah reversal: stok kembali, kas terbalik, piutang dibalik. Baris lama **tidak berubah** (0 `UPDATE`, 0 `DELETE`).
4. Reversal & refund wajib: (a) **alasan wajib** (pilihan + catatan bebas), (b) **creator ≠ approver**, (c) **1 baris audit**.
5. Threshold approval `[ASUMSI A-4]`: nominal reversal ≤ Rp100.000 → approval `manager`; > Rp100.000 → approval `owner`.
6. Window waktu `[ASUMSI A-4]`: ≤ **7 hari bisnis** sejak `business_date` asli → kasir boleh meminta dengan approval. Di luar window → hanya `owner`, ditandai `di luar window` pada audit.
7. Retur/refund (G-03): pengembalian barang kondisi **layak jual** menambah `qty_on_hand`; kondisi **rusak** tidak menambah qty jual dan dicatat kerugian sebesar unit cost. Metode pengembalian: tunai (kas keluar) atau pengurang piutang (kas tidak berubah).
8. Barang yang sudah di-reversal tidak dapat ditampilkan sebagai nota sah: cetak ulang hanya sebagai "DIBATALKAN".

### 6.4 Diskon (G-11, D-009)

1. Batas diskon per nota: ≤ **5%** = kasir dapat langsung `[ASUMSI A-4]`.
2. **5% < diskon ≤ 15%** = butuh approval `manager`; **> 15%** = butuh approval `owner`.
3. **> 30%** = ditolak keras (422) `[ASUMSI A-4]`; diskon yang membuat total nota ≤ Rp0 ditolak.
4. Diskon di atas batas kasir wajib **alasan** dan menghasilkan `approval_request` + 2 audit baris (peminta & pemberi).
5. Diskon tersimpan sebagai snapshot per baris dan/atau per nota; nota lama tidak pernah dihitung ulang.
6. Creator ≠ approver berlaku untuk approval diskon.
7. Price floor/margin guard otomatis **di luar MVP** (§3.2) — hanya divalidasi `total > 0`.

### 6.5 Stok (D-008 butir 4)

1. `CHECK (qty_on_hand >= 0)` di level DB. Stok negatif **dilarang** tanpa kecuali (tidak ada override).
2. Penguncian stok: `SELECT ... FOR UPDATE` dengan urutan `product_id ASC` (mencegah deadlock antar transaksi paralel).
3. Uji wajib: 1.000 permintaan paralel memperebutkan stok terakhir → tepat 1 sukses, 0 oversell.
4. Adjustment stok butuh approval; creator ≠ approver; alasan wajib; menghasilkan jurnal kerugian/selisih sebesar `qty × unit cost`.
5. Opname menghasilkan baris penyesuaian per SKU yang berselisih, bukan satu baris agregat; selisih wajib disetujui sebelum memengaruhi saldo.
6. `stock_movements` adalah satu-satunya sumber riwayat stok (append-only); setiap mutasi menyimpan referensi dokumen (nota/PO/adjustment/opname).
7. Costing: **MAC (perpetual moving average)** untuk aksesoris & consumable; **specific identification per IMEI/serial** hanya bila IMEI diaktifkan (Tier 2, §3.2). LIFO dilarang (D-006).

### 6.6 Piutang (G-14, N-8)

1. Pembayaran sebagian **mensyaratkan pelanggan tertempel**. Utang tanpa identitas dilarang.
2. **Piutang ≠ kas.** Pembayaran sebagian menambah pendapatan tertagih penuh, kas hanya bertambah sebesar uang diterima. Dua angka ini dipisah di UI.
3. Pelunasan mengalokasikan ke **nota tertua lebih dulu (FIFO)**, dengan override manual berizin + audit alasan.
4. Setiap pembayaran piutang menghasilkan **struk penerimaan** bernomor sendiri dan entri kas sendiri.
5. Status pembayaran dihitung dari jumlah pembayaran terkait (`unpaid`/`partial`/`paid`), **bukan flag manual**.
6. Pembayaran melebihi sisa piutang → ditolak 422 (kelebihan bukan kembalian).
7. **Tidak ada hard delete** baris piutang atau pembayaran; koreksi lewat entri pembalik.
8. Aging: bucket 0–30 / 31–60 / >60 hari; warna + ikon + teks umur (warna bukan satu-satunya pembawa arti).
9. **Write-off hanya owner**, wajib alasan, menghasilkan beban piutang tak tertagih + audit. Baris piutang asli tetap ada (nilai 0 setelah write-off), 0 hard delete.
10. **Dedup pelanggan (N-8)**: kunci identitas pelanggan = `customer_id` (UUID). Nomor HP **bukan** unique key dan disimpan ter-normalisasi (mis. `62…`) dengan indeks non-unik. Nomor yang sama dipakai keluarga = **sah**. Saat nomor sudah ada, sistem menampilkan peringatan duplikat + opsi pakai pelanggan yang ada, bukan memblokir. Merge pelanggan hanya `owner`, berjejak audit, dan piutang/pembayaran ikut tergabung.

### 6.7 Produk digital, saldo supplier, sengketa provider (C-14, G-05, G-06, G-07, N-5, D-008 butir 5)

1. Transaksi digital menyimpan: nomor tujuan, provider, nominal, snapshot harga modal, snapshot harga jual, referensi provider, status, actor, waktu, `business_date`.
2. Status: `pending` | `success` | `failed`. **`pending` bukan sukses dan bukan gagal.**
3. Transaksi `pending` berkontribusi **Rp0** terhadap revenue, COGS, profit, dan kas.
4. Dilarang menyelesaikan `pending` secara otomatis. Perubahan status wajib aksi manusia berizin (mode manual MVP) atau callback terverifikasi (saat integrasi API, Tier 2) — dan selalu menghasilkan baris audit.
5. Tidak ada auto-fail. `pending` yang melewati **60 menit** `[ASUMSI A-4]` diberi flag "perlu tindak lanjut" tetapi status tetap `pending`.
6. Sukses menandai `success` **wajib** menyertakan referensi provider.
7. Saldo supplier adalah **aset** (akun tersendiri), bukan beban. Deposit = transfer aset (kas → saldo supplier), 0 beban. Konsumsi saldo terjadi saat transaksi `success` (COGS).
8. Transaksi yang akan membuat saldo supplier negatif ditolak (peringatan saldo kurang).
9. **Sengketa (N-5)**: bila provider menyatakan gagal sementara saldo sudah terpotong, sistem mencatat 1 baris sengketa (nominal modal, ref provider, bukti, umur, status) dan mengakui **beban sengketa digital** sebagai kerugian sementara.
   - **Siapa menanggung**: konter menanggung sampai provider mengkredit balik. Klaim tertulis ke provider adalah tanggung jawab owner; sistem hanya menyediakan daftar sengketa + bukti.
   - Bukti wajib: salinan notifikasi/payload provider, nomor referensi, dan bukti mutasi saldo supplier. Penutupan sengketa tanpa bukti ditolak.
   - Saat provider kredit balik: beban sengketa dibalik, saldo supplier bertambah, profit **tidak** berubah dua kali.
10. Master harga dijaga per `provider × nominal × tier` (mis. umum/reseller); transaksi selalu memakai snapshot, bukan harga master saat dibaca laporan.

### 6.8 Shift & tutup buku (D-010, C-05, C-06, G-01, G-02)

1. Satu shift = satu user pada satu terminal. **1 shift aktif per user per terminal.**
2. Shift dibuka dengan `opening_float` yang berasal dari akun **Kas Kecil** (bukti transfer bernomor), bukan uang tanpa asal.
3. Shift tidak dapat ditutup tanpa rekonsiliasi: `cash_expected`, `cash_counted`, `variance` wajib terisi. Tanpa itu tombol tutup non-aktif dan endpoint menolak.
4. `variance != 0` wajib **alasan**. Threshold `[ASUMSI A-4]`: `|variance| > Rp10.000` → approval `owner`; `|variance| ≤ Rp10.000` → alasan cukup, tanpa approval.
5. Creator ≠ approver berlaku untuk penutupan shift dengan selisih di atas threshold.
6. Selisih kas dicatat sebagai jurnal tersendiri ke akun selisih kas; **pembulatan kembalian tidak masuk** ke sini (§6.2 butir 4).
7. EOD (end-of-day) hanya dapat dijalankan bila: (a) seluruh shift pada `business_date` itu sudah tertutup, (b) tidak ada transaksi digital `pending` yang lebih tua dari 24 jam `[ASUMSI A-4]`.
8. EOD membuat **day lock** pada `business_date` tersebut. Setelah lock: entri jurnal bertanggal itu ditolak.
9. **Reopen EOD** hanya `owner`, hanya dalam **3 hari bisnis** `[ASUMSI A-4]`, wajib alasan, menghasilkan audit. Reopen tidak mungkin bila **period close bulanan** sudah dilakukan.
10. **Period close bulanan** mengunci seluruh bulan; 0 reopen pada bulan yang sudah ditutup.
11. Koreksi setelah periode terkunci dilakukan lewat **entri baru** bertanggal `business_date` berjalan + referensi dokumen asli. Dokumen asli tidak diubah.

### 6.9 Penerimaan barang parsial / backorder (N-4)

1. PO memiliki status per baris: `ordered` | `partially_received` | `received` | `cancelled`.
2. Penerimaan dapat dilakukan berulang sampai qty penuh. Setiap penerimaan menghasilkan **dokumen penerimaan bernomor sendiri**.
3. **Utang supplier diakui hanya sebesar qty yang benar-benar diterima**, per dokumen penerimaan. Barang belum datang tidak boleh menjadi utang.
4. Unit cost dihitung dari harga beli aktual pada dokumen penerimaan, bukan harga pada PO.
5. Sisa yang tidak akan datang dapat dibatalkan (`closed-partial`) dengan alasan + audit; pembatalan tidak menghapus penerimaan sebelumnya.
6. Hari keterlambatan (dari tanggal janji kirim ke tanggal terima) dicatat dan tampil di daftar PO.
7. AP aging penuh (bucket umur utang supplier) **di luar MVP** (§3.2).

### 6.10 Nomor dokumen & struk per tenant + cabang + periode (N-3)

1. Format nota: `INV-{YYYYMMDD}-{NNNN}` memakai `business_date`, urutan 4 digit per `tenant_id + branch_id + business_date`.
2. Format dokumen lain mengikuti pola sama: `PO-`, `GRN-` (penerimaan), `EXP-` (pengeluaran), `RCP-` (penerimaan piutang), `ADJ-`, `OPN-`, `SHF-`, `TRF-` (transfer kas), `SAL-` (sengketa).
3. Alokasi nomor dilakukan **di dalam transaksi DB** dengan penguncian baris sequence; rollback transaksi **tidak** menghabiskan nomor (0 gap setelah kegagalan terkontrol).
4. Nomor tidak pernah dipakai ulang, tidak pernah diubah, dan tidak pernah dihapus — termasuk untuk transaksi yang di-reversal.
5. Nota yang di-reversal mempertahankan nomor aslinya; dokumen reversal memakai nomor sendiri dengan referensi ke nomor asli.

### 6.11 Ledger double-entry (D-005)

1. Seluruh pergerakan nilai (POS, pembelian, pengeluaran, piutang, utang, digital, kas kecil, equity) posting ke `journal_entries` + `journal_lines` **dalam transaksi DB yang sama** dengan dokumen sumbernya.
2. Jurnal tidak seimbang (Σ debit ≠ Σ kredit) mengakibatkan **gagal COMMIT** (deferred constraint trigger), bukan koreksi diam-diam.
3. `cash_accounts` = register kas fisik/bank yang menunjuk satu akun COA; bukan pengganti ledger.
4. **Tidak ada `UPDATE`/`DELETE`** pada catatan finansial. Koreksi = baris reversal baru.
5. Dilarang `financial_entries` single-entry (bentuk di visi §8 ditolak).

### 6.12 Uang, costing, profit, akun khusus (D-006, D-011, G-09, N-6)

1. Tipe data: uang `numeric(19,2)`; unit cost `numeric(19,4)`; qty `numeric(18,3)`. **Dilarang** `float`/`double` di kolom mana pun, termasuk kolom cache.
2. Uang lintas API = **string**, bukan number. Frontend wajib decimal library; JS dilarang mem-parse nominal ke `Number` tanpa lib.
3. Pembulatan angka: half-up ke 2 desimal saat posting jurnal; tampilan Rupiah tanpa desimal.
4. Metode costing: MAC untuk aksesoris/consumable; specific identification untuk device ber-IMEI (Tier 2). LIFO dilarang.
5. **Profit** = revenue − COGS − expense. Piutang baru **bukan** kas; prive **bukan** beban; setoran modal **bukan** pendapatan.
6. **Modal owner / kas kecil / akun khusus**:
   - `Modal Owner` (equity): setoran pemilik.
   - `Liabilitas Pemilik` (owner loan): pinjaman pribadi ke toko.
   - `Prive / Draw`: pengambilan pemilik (bukan beban).
   - `Kas Kecil`: uang operasional harian, terpisah dari kas besar.
   - `Pembulatan Kas`: selisih pembulatan kembalian (§6.2).
   - `Selisih Kas Shift`: selisih rekonsiliasi kas (§6.8).
   - `Saldo Supplier Digital`: aset saldo di provider.
   - `Beban Sengketa Digital`: kerugian sementara sengketa provider (§6.7).
   - `Selisih Saldo Awal`: penyeimbang jurnal pembuka (§6.13).
7. Setiap entri jurnal menyimpan referensi dokumen sumber (`source_type`, `source_id`) agar dapat ditelusuri balik.

### 6.13 Migrasi, saldo awal, pajak, retensi & PDP (G-08, D-013)

1. **Saldo awal** diinput sebagai jurnal pembuka yang seimbang; selisih wajib masuk `Selisih Saldo Awal`, bukan ditebar ke akun lain.
2. **Rekonsiliasi awal**: opname 100% SKU setelah import; selisih per SKU dilaporkan dan disetujui sebelum dianggap titik mulai.
3. **Import Excel**: produk, pelanggan, piutang awal. Baris invalid tidak menghentikan baris valid; setiap baris gagal dilaporkan dengan nomor baris + alasan.
4. **Pajak**: `tax_scheme`, `tax_rate`, `tax_base`, `tax_amount`, `dpp_ratio` disimpan **per transaksi sebagai snapshot**. Dilarang menghitung ulang dari aturan hari ini. Non-PKP dilarang mencetak "PPN" pada struk. KONTER OS tidak menerbitkan faktur pajak.
   - Tarif & kewajiban teknis pajak **wajib diverifikasi ke DJP + JDIH sebelum modul pajak dikerjakan** `[PERLU RISET]` (A-6; `00-RINGKASAN-KRITIK.md` K-6).
5. **Retensi**: catatan transaksi & audit disimpan **10 tahun**.
6. **PDP**: `consent_records` + mekanisme hak subjek data (akses/koreksi/hapus/tarik) dengan tenggat **3×24 jam**. Hak hapus dipenuhi dengan **pseudonimisasi identitas pelanggan**, bukan menghapus catatan finansial.
7. Kewajiban teknis UU PDP/PP pelaksana `[PERLU RISET]` (A-6).

### 6.14 Isolasi tenant & keamanan operasional (D-007, D-008, `00-RINGKASAN-KRITIK.md` §7)

1. `tenant_id` di **setiap** tabel; `branch_id` di tabel operasional. RLS aktif sejak migration pertama dengan `FORCE ROW LEVEL SECURITY`.
2. Empat lapis: middleware tenant (sebelum route binding) → Eloquent global scope fail-closed → RLS → unique index komposit.
3. `SET LOCAL app.tenant_id` per transaksi (bukan `SET` sesi) karena connection pool.
4. `idempotency_keys` dengan `UNIQUE(tenant_id, scope, key)`; duplikat mengembalikan **hasil asli**, bukan error.
5. `audit_logs` append-only: `REVOKE UPDATE, DELETE` + trigger `RAISE EXCEPTION` + hash chain + anchor harian ke object storage WORM di luar VPS.
6. Setiap endpoint memvalidasi tenant + role + aksi (Policy). Route baru tanpa entri matriks isolasi = test gagal.
7. Kolom sensitif difilter di API untuk role tanpa izin.
8. Secret tidak boleh ada di repo (0 temuan scanner); TLS wajib; Argon2id/bcrypt; lockout 5 gagal; idle timeout 12 jam.

### 6.15 Cache, PWA, dan kebijakan koneksi (D-003, `00-RINGKASAN-KRITIK.md` §7 butir 10, temuan M)

1. **Tulis = online only** di MVP. Tidak ada antrean tulis lokal, tidak ada optimistic write untuk stok/pembayaran/kas.
2. **Baca = cache** hanya di **memori sesi** (query cache dalam tab). **Data keuangan dilarang** masuk Service Worker cache maupun IndexedDB persisten.
3. **Logout & auto-lock wajib purge** seluruh cache memori + IndexedDB, agar kasir berikutnya di PC bergantian tidak melihat data kasir sebelumnya.
4. Saat koneksi putus: banner "data terakhir disinkron <jam>" tampil; aksi tulis **dinonaktifkan dengan alasan tertulis**, bukan gagal bisu. Setelah koneksi pulih, kasir mengulang aksi manual.
5. Semua endpoint tulis idempoten (§6.14 butir 4) sehingga pengulangan manual aman.
6. Batas keputusan: bila pilot menunjukkan koneksi putus >3×/hari, offline write menjadi wajib dalam 3 bulan (D-003).

### 6.16 Parameter angka default (revisi saat pilot, A-4/A-7)

| Parameter | Default | Dipakai di |
|---|---|---|
| Cut-off tutup buku | 03:00 WIB | §6.1 |
| Pembulatan kembalian | Rp100, half-up, aktif | §6.2 |
| Batas diskon kasir | 5% | §6.4 |
| Batas approval diskon manager / owner | manager 15% (≤ Rp200.000); owner > 15% sampai batas keras | §6.4 |
| Batas keras diskon | 30% (berlaku semua role termasuk owner) | §6.4 |
| Threshold approval reversal | tanpa approval ≤ Rp50.000 **dan** ≤ 15 menit setelah transaksi; manager > Rp50.000; owner > Rp500.000 atau di luar window atau shift sudah ditutup | §6.3 |
| Window reversal | batas keras 7 hari bisnis; setelah itu reversal tidak diizinkan sistem | §6.3 |
| Threshold approval selisih kas | alasan wajib sejak selisih Rp1; approval manager > Rp10.000; approval owner > Rp100.000 | §6.8 |
| Window reopen EOD | 3 hari bisnis | §6.8 |
| Flag pending digital "perlu tindak lanjut" | 60 menit | §6.7 |
| Batas pending yang memblokir EOD | 24 jam | §6.8 butir 7 |
| Bukti wajib pengeluaran | > Rp100.000 | §5 AC-031 |
| Auto-lock idle POS | 2 menit | §2.2 |
| Idle timeout sesi | 12 jam | §8 |

---

## 7. KPI + definition of done

### 7.1 KPI pilot (basis `01-product-critique.md` §2.2, disesuaikan D-012)

| KPI | Baseline | Target | Cara ukur | Owner | Frekuensi |
|---|---|---|---|---|---|
| Penjualan tercatat di POS | 0 (greenfield) | 100% transaksi harian konter pilot selama 14 hari | Hitung manual vs baris POS | Kasir + Owner | Harian |
| Selisih kas per shift | tak diketahui | median absolut ≤ Rp5.000; 0 selisih tak dijelaskan > Rp50.000 | Tutup shift: `cash_counted` vs `cash_expected` | Kasir, diaudit Owner | Per shift |
| Akurasi stok | tak diketahui | ≥98% pada opname sampel 30 SKU | Opname fisik + query | Owner | Mingguan |
| Waktu transaksi 3 item | tak diketahui | p95 ≤15 detik | Telemetri POS + stopwatch task test | Dev | Mingguan |
| Akurasi profit | tak diketahui | delta Rp0 vs recompute independen pada sampel 20 transaksi/hari | Recompute SQL independen | Owner | Harian |
| Job completion tutup buku | 0 | ≥13 dari 14 hari ada EOD closing | Log EOD | Owner | Harian |
| **Ketersediaan** | tak diketahui | **MTTR ≤30 menit pada jam buka (08:00–21:00 WIB)**; 99,5% 24/7 **tidak dipakai** (D-012 butir 1) | Log insiden + uptime monitor | Dev | Bulanan |
| **Durabilitas** | tak diketahui | **RPO 0 transaksi terkonfirmasi**; restore drill bulanan dengan RTO terukur ≤4 jam | Restore drill berjadwal | Dev + Owner | Bulanan |
| Adoption (Little Hire) | 0 | ≥80% hari penjualan punya entri POS | Query harian | Owner | Harian |
| Ketepatan tanggal bisnis | tak diketahui | 0 laporan harian salah `business_date` pada 14 hari | Audit sampel 14 hari | Dev | Harian |

Catatan: "rekonsiliasi bisa ditelusuri sepenuhnya" dihapus dari KPI karena itu properti desain, bukan metrik.

### 7.2 Definition of Done global (D-016 butir 3)

Sebuah task/modul dinyatakan selesai hanya jika **seluruh** butir berikut terpenuhi:

1. AC Given/When/Then pada §5 untuk story terkait **lolos** (otomatis atau manual dengan bukti).
2. Happy path + minimal **1 error path** diuji nyata (bukan mock).
3. Data termutasi diverifikasi lewat query `SELECT` langsung atau screenshot.
4. Audit log tercatat bila aksi menyentuh uang/stok.
5. **4 state UI** ada (loading, empty, error, success/partial) pada layar terkait, plus 375px/768px/1440px tanpa scroll horizontal.
6. Review **independen** (bukan self-review) lulus.
7. ADR/DECISION_LOG diperbarui bila ada keputusan baru.
8. Tidak ada placeholder, `TODO`, mock data pengganti backend, atau `catch` kosong pada kode yang dikirim.

### 7.3 Exit gate MVP (`01-product-critique.md` §4.3)

MVP dinyatakan selesai **hanya jika** seluruh butir berikut terpenuhi:

1. Dijalankan **14 hari berturut-turut** di 1 konter nyata dengan data nyata (D-001).
2. **≥13/14 hari** ada EOD closing; selisih kas tercatat & bisa dijelaskan untuk **100% shift**.
3. Profit harian laporan = recompute independen (**delta Rp0**) pada sampel 20 transaksi/hari.
4. **0 kehilangan data**; restore teruji dari backup berhasil dengan RTO ≤4 jam.
5. Owner menyatakan mau lanjut/membayar (Level 4–5 validation ladder), bukan sekadar "bagus".

---

## 8. NFR ringkas

Angka bertanda `[ASUMSI A-4]` diukur dan direvisi saat pilot (D-004). Availability mengikuti D-012 — **tidak ada janji 99,5% 24/7**.

| Kategori | Requirement | Target | Cara verifikasi |
|---|---|---|---|
| Performance — simpan penjualan | `POST sale` end-to-end | p95 ≤500 ms, p99 ≤1 s `[ASUMSI A-4]` | Load test 100 req/detik, ukur p95/p99 |
| Performance — cari produk | Pencarian katalog 5.000 SKU | p95 ≤300 ms | Benchmark query + index |
| Performance — Ringkasan | Muat `/dashboard` | p95 ≤1,5 s pada 4G | Lighthouse TTFB + API timing |
| Concurrency | 3 kasir + 1 owner, 1 toko; rebutan stok terakhir | 1.000 permintaan paralel → **0 oversell**, 0 stok negatif | Test konkurensi atomic decrement |
| Idempotency | Submit ganda | 10× paralel key sama → **1** transaksi | Test idempotency key |
| Availability | MTTR pada jam buka | **MTTR ≤30 menit** (D-012 butir 1); target uptime bulanan 24/7 tidak dipakai sebagai janji `[ASUMSI A-4]` | Log insiden + monitor |
| Durability — RPO | Kehilangan data maksimum | **RPO 0 untuk transaksi terkonfirmasi** (`synchronous_commit=on` + WAL/PITR) | Restore ke titik waktu, hitung selisih baris |
| Recovery — RTO | Waktu pulih | ≤4 jam, diuji tiap bulan `[ASUMSI A-4]` | Restore drill, ukur jam aktual |
| Backup | Konfigurasi 3-2-1 | 3 salinan, 2 media, 1 di luar VPS; terenkripsi; kunci di luar VPS; Object Lock/WORM | Audit konfigurasi + uji baca |
| Auditability | Setiap tulis uang/stok | 100% aksi punya actor, waktu UTC + lokal, before/after, alasan (void/diskon/adjust) | Query audit vs jumlah transaksi |
| Retention | Retensi transaksi & audit | ≥10 tahun (D-013 butir 3) | Policy + audit job |
| Security — auth | Hash, sesi, lockout | Argon2id/bcrypt; idle 12 jam; lockout 5 gagal; TLS wajib | Review config + test |
| Security — RBAC | Cek izin server-side | 100% endpoint validasi role + tenant + aksi | Test otorisasi matriks |
| Security — secrets | Tidak ada secret di repo | 0 temuan scanner | Secret scan di CI |
| Isolasi tenant | RLS + global scope | `TenantIsolationTest` + `RlsBypassTest` hijau sebelum fitur apa pun | CI gate |
| i18n / locale | Bahasa & format | id-ID; IDR tanpa desimal tampil; zona Asia/Jakarta; tanggal dd/mm/yyyy; waktu disimpan UTC | Cek string & formatter |
| Device — POS desktop | Layar kasir | ≥1366×768 tanpa scroll horizontal | Uji viewport |
| Device — tablet | Kasir cadangan / stok | 768px, grid adaptif | Uji viewport |
| Device — HP owner | Ringkasan/Laporan/Piutang/Approval | 375px, 0 scroll horizontal, target tap ≥44px | Uji viewport + uji target tap |
| Print | Struk | 58/80mm via driver browser, fallback share/PDF; ESC/POS mentah Tier 2 (D-015) | Uji 1 printer fisik nyata |
| States | Tiap layar inti | Loading, empty (first-use vs filter kosong), error + retry, partial/offline, success, konfirmasi destruktif | Checklist matriks state |
| Accessibility | Alur kasir | WCAG 2.1 AA jalur kritis; navigasi keyboard penuh (POS tanpa mouse); 0 pelanggaran axe-core critical/serious | axe-core + uji keyboard + NVDA |
| Observability | Log & error | Structured log, error tracking, health check, log EOD & insiden | Inspeksi dashboard |
| Data volume | Skala realistis 1 konter | ≤5.000 produk, ≤100.000 transaksi/tahun `[ASUMSI A-4]` | Seed + benchmark |
| Cache & PWA | Data keuangan | 0 data keuangan di Service Worker cache/IndexedDB; purge saat logout/lock (§6.15) | Uji storage browser + inspeksi Cache Storage |
| Compliance — data pribadi | Notice & hak subjek | Ada notice pegawai/pelanggan + mekanisme ekspor/hapus ≤3×24 jam `[PERLU RISET]` (A-6) | Review dokumen + uji alur |

---

## 9. Traceability matrix

Setiap baris = 1 story P0 → AC → test → bukti. **0 baris kosong.**

| Story | AC | Test yang membuktikan | Bukti yang diharapkan |
|---|---|---|---|
| US-001 | AC-001.1–3 | `AuthSessionTest`, `AuthLockoutTest` | Log test hijau; inspeksi header cookie; log 429 |
| US-002 | AC-002.1–3 | `PosPinSwitchTest` (E2E), `IdleLockTest` | Rekaman E2E; query audit actor; snapshot DOM setelah lock |
| US-003 | AC-003.1–2 | `PermissionMatrixTest` (role × endpoint), `UserSoftDeleteTest` | Matriks 100% sel hijau; respons 409; baris audit |
| US-004 | AC-004.1–3 | `ApiFieldFilterTest`, `RouteIsolationMatrixTest` | Assert JSON tanpa field sensitif; log CI exit ≠ 0 saat route tak terdaftar; hasil 403 |
| US-005 | AC-005.1–3 | `AuditImmutableTest`, `AuditCoverageTest`, `AuditHashChainTest` | Output exception pada UPDATE/DELETE; query join; laporan verifikasi hash chain |
| US-006 | AC-006.1–2 | `OnboardingFlowTest`, `SampleDataExclusionTest` | Catatan task test 5 partisipan; query KPI `is_sample = 0` |
| US-007 | AC-007.1–3 | `ProductCrudTest`, `ProductDeleteGuardTest` | Log test; `SELECT count(*)` transaksi tetap; baris audit |
| US-008 | AC-008.1–2 | `BarcodeWedgeBenchmark`, `SkuUniqueIndexTest` | Output benchmark p95; log 422; constraint DB |
| US-009 | AC-009.1–2 | `CostPriceImportTest`, `CostPriceFieldDenyTest` | Log 150/150; snapshot DOM + assert JSON |
| US-010 | AC-010.1–2 | `DigitalPriceMasterTest`, `PriceSnapshotTest` | Seed 35–70 baris; delta harga nota = 0 |
| US-011 | AC-011.1–3 | `StockAtomicTest`, `OversellConcurrencyTest` (1.000 req), `StockLedgerRecomputeTest` | `qty_on_hand` hasil query; laporan konkurensi 1 sukses/999 ditolak; delta Σ mutasi = 0 |
| US-012 | AC-012.1–3 | `StockAdjustmentApprovalTest`, `SodCreatorApproverTest` | Query status sebelum/sesudah; jurnal kerugian; respons 403 |
| US-013 | AC-013.1–2 | `OpnameSessionTest`, `OpnameAccuracySample` | Catatan waktu 30 SKU; hitung ulang fisik + query akurasi ≥98% |
| US-014 | AC-014.1–2 | `LowStockQueryTest`, `DashboardEmptyStateTest` | Output benchmark; screenshot empty state |
| US-015 | AC-015.1–3 | `PosKeyboardE2ETest` (Tugas Uji 1), `CartParkRestoreTest` | Rekaman sesi 5 partisipan; snapshot keranjang sebelum/sesudah |
| US-016 | AC-016.1–3 | `RoundingHalfUpUnitTest` (100 kasus), `CashNonCashPostingTest` | Log unit test; query jurnal seimbang; snapshot panel bayar |
| US-017 | AC-017.1–3 | `PosOpenReceivableBannerTest` (Tugas Uji 2), `PartialPaymentGuardTest` | Screenshot banner + laporan task test; respons blokir; recompute delta 0 |
| US-018 | AC-018.1–3 | `DiscountTierApprovalTest`, `DiscountHardCapTest` | Log approval_request; 2 baris audit; respons 422 |
| US-019 | AC-019.1–2 | `IdempotencyParallelTest` (10×), `IdempotencyRetryTest` | Output count = 1; log mutasi stok 1× |
| US-020 | AC-020.1–2 | `ReceiptTemplateTest` (58/80mm), cetak printer nyata | Artefak PDF/DOC kedua lebar; checklist 12 blok; foto struk tercetak |
| US-021 | AC-021.1–3 | `ReceiptReprintAuditTest`, `ReprintPermissionTest` | Query audit `copy_no`; snapshot DOM tanpa tombol; dokumen "DIBATALKAN" |
| US-022 | AC-022.1–2 | `DocumentNumberGaplessTest`, `NumberFailureInjectionTest` | Query urut 0001..0200; log 50 kegagalan tanpa gap |
| US-023 | AC-023.1–2 | `DigitalTransactionCreateTest`, `MsisdnValidationTest` | Query snapshot harga; log 422 |
| US-024 | AC-024.1–4 | `PendingImmutabilityTest`, `DigitalSuccessPostingTest`, `PendingFlagTest` | Log status setelah 24 jam; jurnal COGS; daftar flag; delta profit 0 |
| US-025 | AC-025.1–3 | `SupplierBalanceDepositTest`, `SupplierBalanceGuardTest` | Trial balance; query mutasi saldo; respons penolakan |
| US-026 | AC-026.1–3 | `ProviderDisputeTest`, `DisputeEvidenceRequiredTest` | Baris sengketa + bukti; query trial balance; log 422 |
| US-027 | AC-027.1–2 | `ShiftOpenFloatTest` | Query 2 akun kas; dokumen transfer; respons 409 |
| US-028 | AC-028.1–3 | `ShiftCloseReconciliationTest`, `VarianceApprovalTest` (Tugas Uji 5) | Screenshot dialog rekonsiliasi; query jurnal selisih; 2 baris audit |
| US-029 | AC-029.1–3 | `EodRunLogTest` (14 hari), `EodBlockedByOpenShiftTest`, `BusinessDateBoundaryTest` (10 kasus) | Log EOD ≥13/14; respons daftar shift; tabel 4/4 benar |
| US-030 | AC-030.1–4 | `PeriodLockTest`, `EodReopenWindowTest`, `CorrectionEntryTest` | Respons 409; audit reopen; assert 0 UPDATE jurnal lama |
| US-031 | AC-031.1–2 | `ExpenseEvidenceRequiredTest`, `ExpensePostingTest` | Log 422; query kas & beban |
| US-032 | AC-032.1–3 | `TrialBalanceTest`, `UnbalancedJournalRejectTest`, `PostingMatrixTest` | Recompute Σ debit = Σ kredit; log failure injection; 8/8 posting |
| US-033 | AC-033.1–3 | `PettyCashTransferTest`, `ShiftVarianceAttributionTest` | Query 2 akun; query jurnal selisih; snapshot `/finance` |
| US-034 | AC-034.1–3 | `OwnerEquityTest`, `OwnerLoanTest`, `OwnerDrawTest` | Recompute profit delta 0 pada 3 kasus; query akun |
| US-035 | AC-035.1–3 | `ProfitRecomputeTest` (20/hari × 14 hari), `PendingExclusionProfitTest`, `DashboardLabelAuditTest` | Laporan recompute delta 0; snapshot dashboard 2 angka terpisah |
| US-036 | AC-036.1–2 | `RoundingAccountReconcileTest` | Query Σ pembulatan = Σ akun; selisih kas kontribusi 0 |
| US-037 | AC-037.1–4 | `ReceivableFifoAllocationTest`, `OverpayRejectTest`, `ManualAllocationAuditTest` | Query alokasi nota; log 422; baris audit; snapshot tanpa aksi hapus |
| US-038 | AC-038.1–2 | `AgingBucketTest`, `DueTodayQueryTest` | Tabel bucket 12/12; benchmark dashboard; snapshot warna+ikon+teks |
| US-039 | AC-039.1–2 | `WriteOffOwnerOnlyTest`, `WriteOffPostingTest` | Respons 403; query piutang 0 + beban; 0 baris nota hilang |
| US-040 | AC-040.1–3 | `CustomerDuplicateWarningTest`, `SharedPhoneFamilyTest`, `CustomerMergeTest` | Screenshot peringatan; 2 catatan piutang benar; query merge + audit |
| US-041 | AC-041.1–2 | `PurchaseOrderReceiveTest`, `CostLayerMacUpdateTest` | Query stok/utang/jurnal; query cost layer |
| US-042 | AC-042.1–3 | `PartialReceiptTest`, `BackorderCancelTest`, `OverdueDaysTest` | Query 2 dokumen penerimaan; utang hanya qty diterima; hari terlambat tercatat |
| US-043 | AC-043.1–2 | `SupplierPayableTest`, `OverpaySupplierRejectTest` | Query utang & kas; log 422 |
| US-044 | AC-044.1–4 | `ReversalApprovalTest` (Tugas Uji 5), `ReversalNoUpdateTest`, `ReversalWindowTest` | Log SoD; assert 0 UPDATE; respons blokir; log 422 |
| US-045 | AC-045.1–3 | `ReturnSellableTest`, `ReturnDamagedTest`, `ReturnToReceivableTest` | Query stok + kas + jurnal pada 3 skenario |
| US-046 | AC-046.1–3 | `ExcelImportProductsTest`, `ImportPartialFailureReportTest`, `ImportCustomersReceivablesTest` | Ringkasan 150/150 & 145+5; query total piutang delta 0 |
| US-047 | AC-047.1–2 | `OpeningBalanceJournalTest`, `OpeningReconciliationReportTest` | Trial balance; laporan selisih 100% SKU |
| US-048 | AC-048.1–2 | `DailyReportRecomputeTest`, `ReportImmutabilityAfterEodTest` | Recompute delta 0; snapshot 2 hari identik |
| US-049 | AC-049.1–2 | `StockValuationReportTest`, `ReceivableReportReconcileTest` | Benchmark ≤2 detik; recompute delta 0 |
| US-050 | AC-050.1–2 | `CsvExportRowCountTest`, `PdfExportTest` | File CSV 10.000+1 baris; artefak PDF |
| US-051 | AC-051.1–3 | `BackupScheduleTest` (7 hari), `EncryptionKeySeparationTest`, `PitrRpoTest` | Daftar objek WORM; uji baca gagal/sukses; restore titik waktu 0 selisih |
| US-052 | AC-052.1–2 | `RestoreDrillTest`, `BackupStatusClaimTest` | Catatan waktu RTO aktual; checklist status "belum diverifikasi" |
| US-053 | AC-053.1–2 | `FullExportArchiveTest`, `ArchiveRestoreRowCountTest` | Manifest JSON; jumlah baris DB kosong = asal |
| US-054 | AC-054.1–2 | `PseudonymizationTest`, `RetentionPolicyAuditTest` | Query identitas ter-pseudonim + 0 baris finansial hilang; konfigurasi retensi 10 tahun |
| US-055 | AC-055.1–2 | `HardwareMatrixTest` | Fot/video struk 2 lebar; hasil scan HID; snapshot 1366×768 |
| US-056 | AC-056.1–3 | `SupportSlaLogTest` | Log tiket dengan waktu respons; log insiden & MTTR |

---

## 10. Asumsi terbuka yang dipakai SPEC ini

Disalin dari `DECISION_LOG.md`. **Asumsi bukan fakta** dan dilarang dipakai sebagai dasar klaim pasar.

| # | Asumsi | Cara ditutup | Mempengaruhi story/AC |
|---|---|---|---|
| A-1 | Owner mau input data harian | Pilot 14 hari (D-004) | US-006, US-046, US-047, US-048; AC-006, AC-046, AC-047 |
| A-2 | Profit akurat adalah alasan membayar | Pilot + WTP setelah pilot | US-035, US-036, US-048; AC-035, AC-048 |
| A-3 | Kasir bisa pakai tanpa pelatihan | Task test prototipe (5 partisipan) | US-002, US-006, US-015, US-017; AC-002, AC-015, AC-017 |
| A-4 | Angka target NFR (p95, RPO/RTO, threshold selisih kas, batas diskon, window reversal, cut-off pending) | Ukur saat pilot, revisi di `DECISION_LOG.md` | US-018, US-028, US-029, US-030, US-031, US-044, US-051, US-052; §6.16 seluruh parameter |
| A-5 | Reach RICE & estimate dev-week | Data pilot | Prioritas P0 di §4 (dipakai dengan dependency override, bukan RICE mentah) |
| A-6 | Tarif pajak berlaku & kewajiban teknis PDP | Verifikasi DJP + JDIH sebelum modul pajak (D-013) | §6.13 butir 4 & 7; NFR compliance |
| A-7 | Jam operasional 08:00–21:00 & cut-off tutup buku | Konfirmasi ke konter pilot | US-029, US-056; §6.1, §6.16, NFR availability |
| A-8 | Pasar 321k–642k konter (estimasi 0,5–1% UMKM) | Riset sensus; jangan dikutip sebagai fakta | Tidak dipakai di SPEC ini (0 story bergantung padanya) |
| A-9 | Churn 5–8%/bulan | Setelah ada pelanggan berbayar | Tidak dipakai di SPEC ini (MVP belum berbayar) |

---

## 11. Jalur keluar data (exit) & kepemilikan data (N-10)

### 11.1 Prinsip

1. **Data milik tenant.** KONTER OS adalah pengolah, bukan pemilik.
2. **0 penahanan data**: konter yang berhenti mendapat seluruh datanya tanpa biaya tambahan dan tanpa syarat lanjutan (AC-053.2).
3. Retensi 10 tahun (D-013) tetap berlaku untuk catatan transaksi & audit **selama layanan aktif**; setelah penghentian, tenant menerima salinan penuh dan penyimpanan sisi server mengikuti kebijakan retensi/penghapusan yang disepakati tertulis dengan owner.

### 11.2 Format ekspor

| Komponen | Format | Isi |
|---|---|---|
| Tabel data | Satu CSV per tabel (UTF-8, baris pertama header, delimiter `,`, uang sebagai string tanpa desimal) | Produk, kategori, mutasi stok, transaksi, item transaksi, pembayaran, piutang, pembayaran piutang, pelanggan, PO, penerimaan, jurnal & baris jurnal, shift, penutupan shift, EOD/period lock, pengeluaran, saldo supplier, transaksi digital, audit log, user & role (tanpa hash kredensial) |
| Manifest | `manifest.json` | Versi skema, daftar tabel, jumlah baris per tabel, hash tiap file, tanggal ekspor, `tenant_id` |
| Laporan | PDF + CSV | Laporan harian/bulanan, laporan stok, laporan piutang, trial balance |
| Lampiran | Direktori `attachments/` | Bukti pengeluaran, bukti sengketa provider, salinan struk tersimpan (bila ada) |

### 11.3 SLA ekspor

| Permintaan | SLA | Verifikasi |
|---|---|---|
| Ekspor penuh (1 tahun data) | ≤7 hari kerja, arsip terenkripsi | AC-053.1 + uji restore arsip |
| Ekspor sebagian (1 modul, 1 periode) | ≤1 hari kerja via tombol export | AC-050 |
| Permintaan hak subjek data (akses/koreksi/hapus/tarik) | ≤3×24 jam | AC-054.1 |
| Uji kebawa: arsip direstore ke DB kosong | Jumlah baris identik dengan manifest | AC-053.1 |

---

## 12. Perubahan rencana

Change control mengikuti D-016 butir 4:

1. **Usul** perubahan/penambahan fitur dicatat sebagai satu paragraf: apa, untuk siapa, mengapa sekarang.
2. `@product-manager` **menilai dampak**: story & AC terdampak, modul terdampak, dev-week (A-5), risiko scope creep, dan apakah fitur itu menggantikan sesuatu dari MVP IN atau menambah.
3. Jika disetujui arah dampaknya, `@product-manager` menulis **SPEC v2** dan menambah/mengubah entri di §3, §4, §5, §9 (traceability wajib tetap 0 baris kosong).
4. **Approval** owner + Orchestrator wajib sebelum koding fitur tersebut dimulai. Koding DILARANG memakai draft SPEC.
5. Keputusan arsitektural baru dicatat sebagai ADR baru di `DECISION_LOG.md`; jika bertabrakan dengan D-001..D-016, entri lama diberi status `Superseded` (tidak diedit isinya).
6. Setiap klaim pasar/regulasi/harga baru **wajib** punya URL, atau ditandai `[PERLU RISET]` (D-016 butir 5).
7. Pengecualian MVP IN hanya boleh dikurangi (cut), tidak boleh ditambah tanpa langkah 1–4. Pemotongan wajib mencatat konsekuensi ke exit gate §7.3.

---

## Catatan keberatan (tidak mengubah keputusan)

Bagian ini **tidak mengubah** keputusan mana pun. Isinya ketidaksesuaian antar dokumen sumber, beserta resolusi yang diambil SPEC ini, agar implementer tidak bingung.

| # | Ketidaksesuaian | Bukti | Resolusi yang diambil SPEC ini |
|---|---|---|---|
| B-1 | `06-uiux-critique.md` §7.2 state `P` pada POS menyebut "transaksi masuk antrean lokal, status baris 'Menunggu sinkron'" — itu **offline write queue**, sedangkan D-003 melarang offline write untuk stok/pembayaran | UI kritik §7.2 (baris 358) vs D-003 (baris 36–38) | D-003 menang. State `P` diimplementasikan sebagai **banner staleness baca + memblokir aksi tulis dengan alasan tertulis**; 0 antrean tulis lokal. Aturan ini ditulis di §6.15 butir 1 & 4. |
| B-2 | `01-product-critique.md` §6 menempatkan void/refund (rank 12), produk digital (13), piutang (14), approval diskon (15) sebagai **P1**, padahal §4.1 "MVP IN" memuat keempatnya dan exit gate §4.3 mensyaratkan shift/selisih kas & profit akurat | Produk kritik §6 baris 259–263 vs §4.1 baris 181–186 vs §4.3 baris 208–216 | §4.1 (MVP IN) + D-001 (kriteria sukses pilot) menang → keempatnya **P0**. RICE belum punya data Reach (A-5) sehingga dipakai dengan dependency override, bukan sebagai veto. Tercatat di §4 catatan metode. |
| B-3 | `01-product-critique.md` §7 masih memakai "uptime 99,5% bulanan" dan "RPO ≤24 jam (target ≤1 jam)" | Produk kritik §7 baris 290–291 vs D-012 (baris 136–142) | D-012 menang: MTTR ≤30 menit jam buka, RPO 0, restore drill bulanan. Angka 99,5% 24/7 dan RPO ≤24 jam **tidak muncul** di §7/§8 SPEC ini. |
| B-4 | D-003 menyatakan "baca = cache", sedangkan `00-RINGKASAN-KRITIK.md` §7 butir 10 melarang data keuangan masuk cache service worker dan mewajibkan purge saat logout | D-003 (baris 36) vs ringkasan §7 butir 10 (baris 184) | Keduanya dipenuhi tanpa konflik: cache baca = **memori sesi** (query cache dalam tab), bukan Service Worker/IndexedDB persisten untuk data keuangan; purge saat logout & auto-lock. Aturan di §6.15 butir 2–3. |
| B-5 | D-006 menetapkan pembulatan half-up ke 2 desimal saat posting jurnal, sedangkan D-011 menetapkan pembulatan kembalian tunai ke Rp100 — keduanya menyentuh angka yang sama tanpa aturan antarmuka | D-006 (baris 71) vs D-011 (baris 128) | Bukan kontradiksi, tetapi butuh urutan eksplisit: pembulatan kembalian (Rp100) dihitung di level tunai **sebelum** pembulatan jurnal 2 desimal; selisihnya masuk akun `Pembulatan Kas`. Ditulis di §6.2 butir 2 & §6.12 butir 3. |
| B-6 | `01-product-critique.md` §7 menandai retensi `≥5 tahun [PERLU RISET]`, sedangkan resolusi K-3 menetapkan 10 tahun | Produk kritik §7 baris 294 vs `00-RINGKASAN-KRITIK.md` K-3 (baris 72–77) | D-013 butir 3 + K-3 menang: 10 tahun, dengan pseudonimisasi identitas untuk hak hapus PDP. Ditulis di §6.13 butir 5–6 dan NFR. |

---

*Akhir SPEC v1. Dokumen ini menunggu persetujuan owner + Orchestrator. Koding dilarang dimulai sebelum persetujuan (§0).*
