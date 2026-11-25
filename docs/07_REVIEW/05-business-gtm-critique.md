# 05 — Business, Positioning & GTM Critique (KONTER OS)

> Status: KRITIK. Penulis: @growth-engineer. Tanggal: 2026-11-25.
> Sumber yang dikritik: `docs/00_DISCOVERY/vision-input.md` (368 baris, input mentah).
> Metode: riset web kompetitor/harga (URL + tanggal akses tercantum), positioning canvas (Obviously Awesome), pricing (Monetizing Innovation), beachhead (Crossing the Chasm), validasi (Lean Startup, Mom Test, JTBD).
> Aturan label: setiap angka pasar wajib punya sumber; bila tidak ada, ditandai `[ESTIMASI]`/`[ASUMSI]`/`[HARGA TIDAK DITEMUKAN]`/`[PERLU RISET LANJUT]`.

---

## 1. Verdict ringkas

**Skor kesiapan BISNIS: 3/10. Skor kesiapan PORTFOLIO/karya teknik: 6,5/10.**

Lima kalimat:

1. Dokumen ini adalah **spesifikasi teknik + rencana portofolio**, bukan rencana bisnis: 15 bagian isinya 90% modul produk, skema DB, roadmap 16 minggu, dan UI direction — nol riset kompetitor, nol harga, nol rencana akuisisi, nol pelanggan bernama.
2. Asumsi bahwa "dokumen ini rencana portofolio/CV" **BENAR dan itu terlihat dari struktur dokumen**, bukan dari isi produk; bukti paling keras: bagian 15 masih menanyakan "portfolio atau produk komersial" sebagai keputusan yang belum diambil, padahal bagian 9–11 sudah mengunci roadmap 16 minggu dan aturan bisnis — urutannya terbalik.
3. Konsekuensi prioritasnya berbeda tajam: **portofolio = kualitas demo, akurasi skenario, dan keindahan sistem; bisnis = retensi pelanggan, dukungan WhatsApp jam 22.00, migrasi data pelanggan lama, dan kepatuhan PPN** — mengerjakan keduanya dengan sumber daya satu developer + waktu 16 minggu menghasilkan keduanya setengah jadi.
4. Pasar yang dibidik **padat dan sensitif harga**, dan makin menyusut di sisi pulsa: koneksi seluler Indonesia turun 38 juta (−10,88%) dalam dua tahun terakhir (bisnis.com, 16 Nov 2026), margin pulsa hanya 1–2% (qiospay.com), sementara aplikasi pembukuan konter **gratis selamanya** sudah ada di Play Store (`Buku Toko Konter`, 100% gratis).
5. Verdict tegas: **kerjakan sebagai portofolio dulu (6–8 minggu, 1 konter nyata sebagai pengguna), jangan pernah menyebut "SaaS" atau "Free/Starter/Pro/Business" di publik sebelum 10 wawancara selesai dan 1 pelanggan benar-benar membayar.** Kalau nanti diputuskan jadi bisnis, prioritasnya berubah total: dukungan pelanggan, migrasi data, dan pajak mengalahkan "tambah modul".

**Portofolio atau bisnis?** Saat ini: **portofolio yang berpotensi jadi bisnis hanya jika salah satu dari tiga eksperimen di bagian 11 lulus.** Sampai itu terjadi, setiap jam yang dipakai membangun modul ke-8 adalah jam yang tidak dipakai memvalidasi apakah ada orang yang mau bayar.

---

## 2. Lanskap kompetitor (tabel + URL + tanggal akses)

Dua kategori diperiksa sesuai tugas. Semua URL diakses **2026-11-25** kecuali ditandai lain. Harga ditulis apa adanya; kalau halaman resmi tidak menampilkan angka, ditandai.

### 2A. POS / retail SaaS Indonesia

| # | Pemain | Target segmen | Model harga | Fitur kunci | Kekuatan | Kelemahan yang bisa diserang | URL |
|---|---|---|---|---|---|---|---|
| 1 | **Majoo** | UMKM F&B + retail, multi-outlet | **Starter Rp249.000 · Advance Rp499.000 · Prime Rp999.000 per outlet/bulan** (belum PPN). Prime+ = konsultasi harga. Trial 14 hari. Tanpa tier gratis. | POS, inventori, akuntansi lengkap (CoA, auto posting), payroll, multi-outlet, QRIS/EDC, marketplace | Brand kuat, klaim 45.000 wirausaha di halaman harga, akuntansi tergolong lengkap | **Mahal per outlet** (Rp249rb/bln = ~Rp3jt/tahun); tidak ada versi gratis; review App Store negatif untuk stabilitas ("eror terus bayar mahal"); fokus F&B, bukan konter/HP | https://majoo.id/harga · https://posmana.id/banding/majoo-vs-esb · https://apps.apple.com/id/app/1642259472 |
| 2 | **Olsera** | UMKM retail, multi-perangkat | **Basic Rp1.288.000/tahun (dari harga normal Rp1.888.000) · Premium Rp1.988.000/tahun · Pro Rp2.688.000/tahun**, belum PPN | POS Android/Windows, back-office, inventori, integrasi GrabFood, website toko | Distribusi kuat via marketplace (Shopee/Tokopedia/Blibli) + bundling hardware | Harga tahunan dibayar di depan (beban kas awal); cutoff perangkat/jumlah user di paket bawah; bukan spesialis konter | https://olsera.com/id/pricing · https://equiperp.com/blog/olsera-pos · https://tab.co.id/id/blog/biaya-aplikasi-kasir-untuk-toko |
| 3 | **Pawoon** | F&B + retail kecil; **punya fitur "jual pulsa & paket data"** | **Free** (500 transaksi/bulan, 50 produk) & **Pro** unlimited. Angka Pro di [tab.co.id](https://tab.co.id/id/blog/biaya-aplikasi-kasir-untuk-toko): **Rp149.000/bulan**. Halaman resmi harga menampilkan matriks fitur tanpa angka saat diakses → **[HARGA RESMI TIDAK TERBACA]**. Status: aktif per Agustus 2026 | POS cloud, rekap kas, multi-outlet, laporan, integrasi Jurnal/Accurate, mode offline | Sudah menyentuh konter digital (jual pulsa/paket data), ada tier gratis, ada mode offline | Bukan dibuat untuk konter HP (tidak ada IMEI/serial, piutang pelanggan konter, atau ledger modal barang); matriks harga tidak transparan | https://www.pawoon.com/harga · https://undercover.co.id/analisa/pawoon · https://tab.co.id/id/blog/biaya-aplikasi-kasir-untuk-toko |
| 4 | **Qasir** | Warung, kedai, toko kecil, HP Android | **Pro Rp699.000/12 bulan · Pro Plus Rp1.199.000/12 bulan**. Trial 7 hari. QRIS 0% ≤Rp100rb (klaim halaman) | Kasir HP, laporan tanpa batas, absensi, komunitas | Harga termurah di kelas POS SaaS; klaim **1.000.000+ usahawan, 514 kota, 800+ komunitas** | Fitur tipis untuk konter (tanpa IMEI/digital/POS pulsa); basis pengguna besar = kompetitor incumbent di harga | https://qasir.id/qasir-pro · https://web.qasir.id · https://blog.qasir.id/tips/aplikasi-kasir-makassar-warung-makan |
| 5 | **Moka POS** | F&B (warung kopi, restoran) | **Pro Rp499.000 · Enterprise Rp799.000 per outlet/bulan**; +Rp10.000/slot karyawan di luar kuota | POS cloud, integrasi GoFood/GoStore | Bagian ekosistem GoTo (diakuisisi Gojek 2020, ±US$120 juta) → distribusi & kredibilitas besar | Fokus horizontal F&B, bukan konter; harga menengah ke atas; ketergantungan ekosistem Gojek | https://mokapos.com/en/pricing · https://posmana.id/en/pos/moka · https://www.idnfinancials.com/archive/id/news/33834/ |
| 6 | **Kasir Pintar** | UMKM mikro; **Play Store mencantumkan "POS & PPOB" dan menyebut *konter* sebagai target** | **Free** (1.000 produk, struk ber-watermark, 3 laporan) · **Pro Rp666.000/tahun** (~Rp55.500/bln) · paket lain: Desktop, POS Offline, Business Account | Kasir, stok 10.000 item, multi-user 5 akun, laporan, PPOB | **Klaim 2 juta UMKM**; harga sangat murah; **sudah menyasar konter secara eksplisit**; ada POS offline | Fitur konter spesifik dangkal (tidak ada ledger modal barang vs pulsa, IMEI, servis); watermark di tier gratis | https://kasirpintar.co.id/harga · https://play.google.com/store/apps/details?id=org.owline.kasirpintar · https://bisnika.id/kasir-pintar-aplikasi-kasir-gratis-umkm-2026 |
| 7 | **iSeller** | SMEs omni-channel (retail + F&B) yang juga jual di marketplace | **Starter Rp300.000 · Pro Rp570.000 · Advanced Rp1.110.000 · Enterprise Rp2.000.000 per bulan**; paket Unlimited Rp1.850.000/bln (Rp1.665.000/bln jika tahunan) | POS retail/F&B/Express, toko online, marketplace (Shopee, dll), omnichannel | Paling kuat di omnichannel + marketplace; katalog produk unlimited di paket atas | Terlalu berat & mahal untuk konter mikro; tidak ada modul digital/pulsa/piutang konter | https://isellercommerce.com/id/pricing · https://posmana.id/en/pos/iseller · https://help.iseller.id/id/articles/2361059-memilih-paket-langganan |
| 8 | **Kledo** | UMKM butuh akuntansi; **Play Store menyebut "bisnis konter pulsa dan PPOB" sebagai pengguna** | **Free** · Pro Rp159.900/bln · Elite Rp279.900/bln · Champion Rp399.900/bln | Akuntansi (HPP, invoice, purchasing, inventori, laporan keuangan) | Fokus "omzet vs laba" (HPP) — **pesan jual KONTER OS sudah dimiliki pemain ini**; ada tier gratis | Bukan POS kasir-pertama untuk konter (tanpa alur pulsa/IMEI/servis); onboarding akuntansi lebih berat | https://kledo.com/harga · https://kledo.com/blog/alternatif-software-akuntansi-acumatica · https://play.google.com/store/apps/details?id=com.kledo.app |

### 2B. Aplikasi/server pulsa & PPOB (lisensi + cloud)

| # | Pemain | Target segmen | Model harga | Fitur kunci | Kekuatan | Kelemahan yang bisa diserang | URL |
|---|---|---|---|---|---|---|---|
| 9 | **OtomaX (Orisinil Topup Machine)** | Server pulsa / H2H / master dealer | **Lisensi sekali bayar + iuran tahunan wajib**. Tabel harga resmi berbentuk **gambar** → **[HARGA RESMI TIDAK TERBACA]**; marketplace: **Ultimate Rp6.500.000** (Shopee), **Enterprise Rp9.000.000** (Tokopedia). Ada Edisi Gratis; garansi 15 hari | SMS/IM/USSD/STK/H2H, reseller, komisi, voucher fisik, IP gateway | **Standar de-facto server pulsa Indonesia**; ekosistem mitra & update rutin (v4.3.1, Sep 2026) | Instalasi berat, harga lisensi terasa besar untuk konter kecil (Rp6,5jt–9jt); **tidak menyelesaikan akuntansi laba/rugi, stok barang, atau piutang pelanggan** — hanya transaksi pulsa | https://www.otomax-software.com/harga/ · https://shopee.co.id/Software-Server-Pulsa-Otomax-Ultimate-Original-i.36776994.23213867321 · https://www.tokopedia.com/kaisahilah-store/software-server-pulsa-otomax-original-gratis-support-life-time-enterprise |
| 10 | **IRS (Integrated Reload System)** | Server pulsa, H2H, retail | Lisensi via marketplace: **Rp500.000 – Rp9.865.350** (rentang listing); [PASAR SEKUNDER, bukan harga resmi] | Server pulsa stabil, klaim **>70.000 transaksi/hari** | Teruji volume tinggi, distribusi luas di marketplace | Sama seperti OtomaX: mesin transaksi, bukan sistem manajemen bisnis; harga jual di pasar abu-abu (banyak listing tidak resmi) | http://softwarepulsairs.com · https://www.tokopedia.com/find/software-irs · https://biggo.id/s/irs%20software |
| 11 | **DigiSwitch** | Server pulsa H2H cloud | **[HARGA TIDAK DITEMUKAN]** di halaman depan | H2H berbasis cloud | Model cloud (tanpa pasang sendiri) | Tanpa harga publik = friksi kepercayaan untuk pembeli kecil | https://digiswitch.id/ |
| 12 | **Serpul** | Konter/agen yang ingin aplikasi berlabel sendiri | **[HARGA TIDAK DITEMUKAN]** di halaman depan | White-label app, 2.000+ produk PPOB | Positioning "tanpa ngoding, tanpa server" | Bukan sistem manajemen stok/keuangan | https://serpul.co.id |
| 13 | **Kiosbank** | Konter pulsa, PPOB (PC + Android) | **[HARGA TIDAK DITEMUKAN]** di halaman depan | Aplikasi PPOB PC/Android, integrasi mobile | Multi-platform | Fokus transaksi PPOB, bukan akuntansi bisnis | https://kiosbank.id/aplikasi-ppob-komputer |
| 14 | **Infinity Smart (Smart Server)** | Server pulsa / loket PPOB | **Rp2.500.000 setup + mulai Rp250.000/bulan** | Mobile app Android/iOS, desktop, webapp | Opsi langganan bulanan (bukan beli putus) | Biaya berjalan terus; tetap bukan sistem keuangan konter | https://infinitysmart.co.id |
| 15 | **ZonaMaster** | Jasa pembuatan server pulsa & aplikasi | **Rp4.000.000 (jasa) + lisensi software Rp500.000/tahun + lisensi Android/web Rp35.000/bulan** | Pembuatan custom, web pricelist per reseller, APK siap rilis Play Store | Custom sesuai brand | Biaya awal besar (Rp4jt) → hanya layak untuk dealer serius | https://zonamaster.my.id/advance |
| 16 | **Payuni (Sagitarius Cloud)** | Server pulsa & PPOB cloud | **Rp1.150.000/bulan + setup Rp1.000.000** | Sewa cloud + aplikasi + layanan pendukung | Tanpa urus infrastruktur | Total tahun pertama (Rp1,15jt×12 + Rp1jt) ≈ **Rp14,8 juta** → di luar jangkauan konter mikro | https://payuni.co.id/sagitariuscloud.html |
| 17 | **Buku Toko Konter** | Konter HP, penjual pulsa, aksesoris | **Gratis selamanya** | Pembukuan khusus konter, tanpa Excel | **Gratis, khusus konter, klaim "tanpa perlu Excel"** — kompetitor langsung di titik harga nol | Kedalaman fitur & keandalan tidak dapat diverifikasi dari listing; tanpa POS/I MEI/servis lanjutan (klaim terbatas) | https://play.google.com/store/apps/details?id=konter.dev.sav · https://apkpure.com/id/buku-konter-pulsa-hp-aksesor/konter.dev.sav |
| 18 | **CrediBook / MAXsi POS (pembukuan & POS konter)** | UMKM termasuk **konter pulsa & PPOB** | **Gratis** (CrediBook); MAXsi POS **[HARGA TIDAK DITEMUKAN]** | Pembukuan, kasir, laporan | Menyebut konter pulsa sebagai segmen eksplisit; gratis | Bukan vertical-specific penuh (bukan alur pulsa/IMEI) | https://play.google.com/store/apps/details?id=com.credibook.app · https://play.google.com/store/apps/details?id=com.maxsi.pos |
| 19 | **Finpay** | Merchant/bisnis yang butuh payment gateway | **[HARGA TIDAK DITEMUKAN]** (model biasanya per-transaksi/MDR) | Payment gateway, 100+ metode bayar | Infrastruktur pembayaran matang | **Bukan competitor — ini mitra integrasi potensial** (disebut agar tidak salah kategori) | https://www.finpay.id/ |

**Catatan penting dari tabel:** dari 19 pemain, **8 sudah menyasar konter/pulsa secara eksplisit atau hampir eksplisit** (Pawoon "jual pulsa & paket data", Kasir Pintar "POS & PPOB", Kledo menyebut konter pulsa, Buku Toko Konter yang vertical-specific, CrediBook, MAXsi POS, plus semua pemain H2H/OtomaX/IRS). **Ini bukan pasar kosong.**

---

## 3. Pasar: padat / ada celah

**Verdict: PADAT, SENSITIF HARGA, dan dua dari tiga sumber pendapatannya sedang menyusut. Celahnya sempit dan spesifik — bukan "sistem manajemen konter terintegrasi".**

Bukti (semua bersumber):

1. **Pasar jasa telekomunikasi menyusut.** Total koneksi seluler Indonesia **311 juta (Okt 2026)**, turun **38 juta (−10,88%)** dari 349 juta (Okt 2024) — We Are Social/Meltwater "Digital 2026" merujuk GSMA Intelligence, dikutip [teknologi.bisnis.com, 16 Nov 2026](https://teknologi.bisnis.com/read/20261116/101/2021629/nomor-hp-terkoneksi-jaringan-seluler-ri-berkurang-38-juta-dalam-2-tahun). Penyebab yang dikutip: churn kartu tidak aktif & migrasi ke data — artinya **volume pulsa fisik menurun**, dan pulsa adalah sumber pendapatan konter tradisional.
2. **Retail HP fisik lesu sejak sebelum 2024.** Pertumbuhan pasar HP Indonesia **minus 1,2%** sepanjang 2023; pengiriman hanya **34,6 juta unit** (turun dari 35 juta unit 2022); sentra ponsel PGC digambarkan "seperti kuburan" — [cnbcindonesia.com, 1 Apr 2024](https://cnbcindonesia.com/tech/20240401082224-37-526930/fenomena-pgc-seperti-kuburan-pedagang-hp-curhat-sepi-pembeli). Pangsa pasar Q3 2026 pun "nyungsep" dengan Samsung 33%, Xiaomi 21% — [inet.detik.com](https://inet.detik.com/consumer/d-8750588/samsung-rajai-pasar-hp-indonesia-q3-2026-saat-pasar-nyungsep).
3. **Margin pulsa sangat tipis.** Keuntungan pulsa rata-rata **1–2%**, token PLN **2–3%** — [qiospay.com](https://qiospay.com/blog/5-strategi-jitu-tingkatkan-omzet-agen-ppob-di-2026). Artinya "omzet besar" konter bukan keuntungan — **ini memperkuat pesan di bagian 2 dokumen, tapi sekaligus menunjukkan bahwa pelanggan yang paling butuh sistem profit adalah pelanggan dengan margin tertipis dan paling tidak mampu bayar langganan.**
4. **Pembukuan manual adalah norma, bukan pengecualian.** Riset *Business Fitness Index 2024*: **77% UMKM Indonesia masih mencatat keuangan manual** — [amp.suara.com, 26 Nov 2025](https://amp.suara.com/bisnis/2025/11/26/074526/riset-77-persen-umkm-masih-lakukan-pencatatan-keuangan-secara-manual). Riset lain: **>65% pelaku UMKM yang belum adopsi akuntansi digital** menyebut kendala biaya/kompleksitas — [journal-feb.utssurabaya.ac.id](https://journal-feb.utssurabaya.ac.id/index.php/JURASIMA/article/download/76/50/254). Ini peluang sekaligus **peringatan: kendala utama bukan "tidak tahu software yang bagus", tapi biaya & kompleksitas.**
5. **Fitur "pembukuan konter" sudah gratis.** `Buku Toko Konter` di Play Store memasarkan diri **"100% gratis, tanpa langganan, tidak perlu Excel atau pembukuan manual, cocok untuk usaha konter kecil hingga menengah"** — [Play Store](https://play.google.com/store/apps/details?id=konter.dev.sav). Menjual Rp99.000/bulan ke segmen ini berarti bersaing dengan barang gratis yang sudah vertical-specific.
6. **Skala pasar cukup besar untuk niche, tapi bukan untuk "semua konter".** UMKM Indonesia 64,2 juta unit (Kemenkop UKM) — [ekon.go.id](https://ekon.go.id/cari?query=umkm). Transaksi PPOB nasional klaim **>2,5 miliar transaksi/tahun, Rp78 triliun** (AFTECH 2024, dikutip [qiospay.com](https://qiospay.com/blog/berapa-modal-jadi-agen-ppob-qiospay-dan-untungnya-2026)) `[SUMBER SEKUNDER — belum diverifikasi dari publikasi AFTECH asli]`.
7. **Konter sudah beragam usaha.** Sampai Des 2024 ada **1,06 juta agen BRILink**, dan di Bali **13.240 unit agen, "sebagian merupakan konter HP"** — [detik.com](https://www.detik.com/bali/bisnis/d-7865334/diversifikasi-usaha-konter-hp-dengan-jadi-agen-brilink). Ini sinyal bahwa konter yang bertahan adalah konter yang **diversifikasi** (pulsa + PPOB + BRILink + aksesoris + servis) — dan justru mereka yang paling butuh rekap keuangan multi-sumber.

**Perhitungan ukuran pasar [ESTIMASI]** — tunjukkan rumus, jangan karang angka:
- Basis: 64,2 juta UMKM (Kemenkop UKM).
- Asumsi konter HP/pulsa = **0,5%–1,0%** dari UMKM → **321.000–642.000 konter** `[ESTIMASI, basis asumsi, TIDAK ada sensus konter resmi → PERLU RISET LANJUT]`.
- SAM (yang bisa dijangkau digital & mau bayar): asumsi **10%** dari itu → **32.000–64.000 akun berbayar potensial** `[ESTIMASI]`.
- Estimasi pendapatan SAM @ ARPU Rp75.000/bulan: 32.000 × Rp75.000 × 12 = **Rp28,8 miliar/tahun**; 64.000 × Rp75.000 × 12 = **Rp57,6 miliar/tahun** `[ESTIMASI — bergantung penuh pada dua asumsi di atas]`.
- **Kesimpulan estime: TAM cukup besar, TIDAK besar.** Ini pasar puluhan miliar rupiah/tahun, bukan ratusan miliar. Artinya proyek ini **tidak layak mengejar pendanaan besar atau membakar uang iklan**; ini bisnis bootstrapped yang menang lewat distribusi komunitas, bukan lewat anggaran pemasaran.

**Celah nyata yang tersisa (dari tabel §2):**
- Tidak ada satu pun pemain yang menggabungkan **stok barang (device/aksesoris dengan modal & IMEI) + ledger pulsa/PPOB (modal digital) + piutang pelanggan + kas multi-sumber dalam satu laporan laba-rugi yang bisa direkonsiliasi.**
- Pemain POS (Majoo, Olsera, Pawoon, Kasir Pintar, iSeller, Moka) kuat POS/toko, lemah di transaksi digital/nominal/status pending/referensi (kecuali Pawoon yang baru menyentuh "jual pulsa" sederhana).
- Pemain pulsa (OtomaX, IRS, DigiSwitch, Serpul, Kiosbank) kuat mesin transaksi, **nol** di akuntansi & stok barang.
- **Celah = "penggabung antara mesin pulsa dan buku besar bisnis", khusus untuk konter yang juga jual device/aksesoris & melayani servis.** Bukan celah = "POS generik dengan dashboard cantik".

---

## 4. Positioning canvas + one-liner

### Positioning Canvas (posisi SAAT INI di dokumen vs REKOMENDASI)

| Komponen | Isi (dari dokumen saat ini) | Rekomendasi (isi yang harus diambil) |
|---|---|---|
| **Competitive alternatives** | Tidak disebutkan | (a) Buku tulis/Excel manual (77% UMKM, §3); (b) `Buku Toko Konter` gratis; (c) Kasir Pintar/Qasir murah; (d) OtomaX/IRS untuk mesin pulsa saja; (e) **"tidak melakukan apa-apa"** = cara terbanyak pemilik konter mengelola untung (lihat §3.4) |
| **Unique attributes** | "8 modul terintegrasi", "modular monolith", "DECIMAL bukan float" — atribut teknik, bukan atribut pelanggan | (a) **Satu ledger yang menggabungkan modal barang fisik + modal digital + pendapatan jasa + piutang** sehingga laba per hari bisa ditelusuri, bukan dijumlah; (b) **snapshot harga modal per transaksi** (aturan dokumen bagian 8) → margin historis tidak berubah saat harga naik; (c) **IMEI/serial + riwayat servis per perangkat**, bukan hanya SKU |
| **Value themes** | Belum ada | (1) **Tahu untung hari ini, bukan omzet hari ini**; (2) **Uang kas cocok tiap tutup toko** (selisih langsung kelihatan); (3) **Pulang tanpa memikirkan "tadi untung atau tidak?"** |
| **Best-fit customer** | "semua jenis konter modular" (dokumen bagian 15) | **Konter di kota kecil–menengah dengan ≥1 pegawai, jual device + aksesoris + pulsa/PPOB, dan sering memberi utang ke pelanggan** (lihat §7) |
| **Market category** | "Smart Retail Management System" (kategori baru → pendidikan pasar mahal) | **Subkategori: "pembukuan + POS untuk konter HP"** (dibangun di atas kategori yang sudah dipahami: "aplikasi kasir" + "aplikasi pembukuan") |
| **Relevant trends** | Tidak disebutkan | Momen kebenaran: pemilik konter terpaksa diversifikasi (BRILink, PPOB, e-wallet) → uang masuk dari 5 sumber → buku tulis manual pecah. Tren **digitalisasi UMKM** + **kepatuhan/pajak** menambah urgensi. |
| **Positioning statement** | Belum ada | "Untuk pemilik konter yang uangnya masuk dari pulsa, HP, aksesoris, dan servis, KONTER OS adalah kasir + pembukuan yang menggabungkan semuanya jadi satu angka laba yang bisa dipercaya — bukan sekadar mencatat omzet." |
| **Key proof points** | Belum ada | Belum ada satu pun. **Wajib dikumpulkan** di §11 (1 konter pilot + bukti rekonsiliasi kas). |
| **Sales narrative** | Belum ada | Saya (pemilik) rasa untung banyak → kenyataannya ujung bulan kas habis → sebabnya modal barang & utang pelanggan tidak pernah dihitung → buktinya (demo konter nyata) |
| **Messaging** | "KONTER OS — Smart Retail Management System" | "Kasir konter yang juga tahu labanya." / "Berapa untung hari ini? Ceknya 5 detik." |

**Skor positioning saat ini: 3/10** (kategori kabur, target "semua jenis konter", atribut berupa fitur, tanpa proof point). Bukan 0 karena ada satu pesan kuat yang belum dipakai: *omzet bukan keuntungan*.

### One-liner 30 detik (siap diucapkan)

> "Pemilik konter biasanya tahu **omzet** hari ini, tapi tidak tahu **untung** hari ini — karena uangnya masuk dari pulsa (margin 1–2%), HP, aksesoris, servis, dan sering juga dari utang pelanggan. KONTER OS mencatat semuanya di satu tempat dengan modal per transaksi ikut disimpan, jadi setiap tutup toko pemilik langsung tahu laba hari itu dan saldo kas cocok dengan uang di laci. Sekarang saya sedang uji di satu konter nyata."

*Uji 30 detik: orang yang mendengar harus bisa menjawab "oh, aplikasi kasir untuk konter yang sekaligus hitung laba" — kalau tidak, kategori salah.*

---

## 5. "Omzet bukan keuntungan" sebagai pesan jual — uji & rekomendasi headline

### Uji pesan (JTBD + Motivasi beli)

| Pertanyaan uji | Jawaban (berbasis bukti §2/§3) |
|---|---|
| **Apakah masalahnya nyata?** | Ya. Margin pulsa 1–2% (qiospay), kas konter bercampur antara modal, tabungan pelanggan, dan uang pribadi pemilik; 77% UMKM masih manual (suara.com). |
| **Apakah ini *pain* atau *insight*?** | **Insight, bukan pain.** "Omzet bukan keuntungan" adalah kalimat edukasi. Pemilik konter jarang terbangun tengah malam memikirkan definisi laba. Yang membuat dia terbangun: **uang kas kurang saat tutup toko**, **tidak tahu apakah pegawai mencuri**, **pelanggan utang tidak dibayar**, **tidak tahu apakah modal Rp10 juta sudah balik**. |
| **Siapa yang paling peduli?** | Pemilik konter dengan **modal besar terikat stok** (device Rp5–15 juta), **punya ≥1 pegawai** (700k–1,5 juta/bulan), dan **jual dengan utang/piutang**. Bukan konter pulsa sekadar naruh saldo Rp500rb. |
| **Pemicu pembelian (bukan pemicu edukasi)** | 1) "Cash/Bank beda dengan catatan saat tutup toko"; 2) "Ujung bulan kok habis padahal ramai"; 3) kecurigaan ke pegawai; 4) mau pinjam modal ke bank/koperasi dan **tidak punya laporan** (lihat §3.4: UMKM sulit akses pembiayaan tanpa laporan standar). |
| **Apa yang membuat orang mau bayar?** | Bukan "akurasi" (itu higienis, tidak bisa dijual). Yang dibayar: **kepastian & kepercayaan** — "saya bisa percaya angka ini", "kalau ada selisih langsung ketahuan". Bukti dari pasar: pemain murah (Qasir Rp699rb/tahun, Kasir Pintar Rp666rb/tahun) menang di volume, pemain rekonsiliasi (Majoo Advance/Prime yang menonjolkan akuntansi) **menaikkan harga 2–4×** karena menjual ketertelusuran, bukan sekadar kasir. |

### Rekomendasi headline (anti-slop; hindari "seamless/elevate/powerful/next-gen/unleash")

**Headline utama (landing/Play Store):**
> **"Berapa untung konter kamu hari ini? Bukan omzet — untung."**

**Subheadline:**
> "Catat penjualan HP, pulsa, aksesoris, dan servis dalam satu kasir. Modal per transaksi ikut tersimpan, jadi tiap tutup toko langsung kelihatan laba hari itu dan saldo kasnya cocok."

**Headline cadangan (uji A/B nanti):**
- A: "Omzet ramai, uang kok habis? Masalahnya bukan penjualan."
- B: "Satu angka untuk tahu konter kamu sebenarnya untung atau tidak."
- C: "Buku laci cocok dengan catatan. Kalau tidak, kamu tahu salahnya di mana."

**Yang JANGAN dipakai sebagai headline:** "Sistem manajemen retail pintar terintegrasi" (kategori kabur), "solusi digital untuk konter" (kosong), "elevate your business" (klise).

**Kesimpulan §5:** "Omzet bukan keuntungan" **layak jadi *diagnosis* dalam sales narrative dan konten edukasi**, tapi **bukan headline utama pembelian**. Headline harus menyentuh **konsekuensi** (uang habis, kas tidak cocok, tidak bisa buktikan untung ke pemberi modal), bukan konsep akuntansi.

---

## 6. Model harga & WTP

### 6.1 Anchor pasar (hasil riset, dikonversi ke Rp/bulan)

| Produk | Harga tercatat | ≈ Rp/bulan | Tier gratis? | Sumber |
|---|---|---|---|---|
| Qasir Pro | Rp699.000/12 bln | **≈ Rp58.000** | Trial 7 hari | https://qasir.id/qasir-pro |
| Kasir Pintar Pro | Rp666.000/12 bln | **≈ Rp55.500** | **Ya, gratis selamanya (terbatas)** | https://kasirpintar.co.id/harga |
| Kledo Pro | Rp159.900/bln | **Rp159.900** | **Ya** | https://kledo.com/harga |
| Pawoon (Pro) | Rp149.000/bln | **Rp149.000** | **Ya (500 trx/bln)** | https://tab.co.id/id/blog/biaya-aplikasi-kasir-untuk-toko |
| Majoo Starter | Rp249.000/bln | **Rp249.000** | Tidak | https://majoo.id/harga |
| Moka Pro | Rp499.000/bln | **Rp499.000** | Tidak | https://mokapos.com/en/pricing |
| Olsera Basic | Rp1.288.000/thn | **≈ Rp107.000** | Tidak | https://olsera.com/id/pricing |
| iSeller Starter | Rp300.000/bln | **Rp300.000** | Tidak | https://isellercommerce.com/id/pricing |
| `Buku Toko Konter` | Gratis | **Rp0** | **Ya, permanen** | https://play.google.com/store/apps/details?id=konter.dev.sav |

**Peta harga:** lantai pasar Rp0–55rb/bulan; titik nyaman UMKM mikro Rp55rb–160rb/bulan; di atas Rp250rb/bln hanya untuk bisnis yang sudah mapan/ber-akuntansi.

### 6.2 Uji tier dokumen (Free/Starter/Pro/Business)

| Tier dokumen | Masalah dengan desain ini |
|---|---|
| **Free** (1 toko, fitur dasar, batas pakai) | **Tidak ada leader feature di dalamnya.** Kalau yang gratis cuma POS + stok, orang tidak akan pernah merasakan nilai inti (laba tersambung). Freemium tanpa leader = biaya server tanpa konversi. |
| **Starter** (POS, stok, laporan) | **Ini bukan tier, ini produk lain.** Pemain murah (Qasir/Kasir Pintar) sudah menjual POS+stok+laporan Rp55rb–58rb/bln. Starter versi dokumen akan dibandingkan langsung ke mereka dan kalah karena lebih baru. |
| **Pro** (keuangan, pegawai, analitik) | **Di sini leader-nya** (keuangan/profit). Benar menaruh uang di sini. |
| **Business** (multi-cabang, integrasi) | Multi-cabang = fitur masa depan (Stage 2 dokumen). Menjualnya sekarang hanya membingungkan pelanggan yang cuma punya 1 konter. |

**Cacat struktur:** 4 tier terlalu banyak untuk pelanggan mikro (Monetizing Innovation: 3 tier default, maksimal 4; paralisi pilihan menurunkan konversi). Dan tidak ada yang menjelaskan **price metric** — paket dihitung per apa? Per toko? Per pengguna? Per transaksi?

### 6.3 Rekomendasi: price metric + tier

**Price metric: PER OUTLET / BULAN (dengan opsi tahunan).** Alasan: (a) nilai yang dikirim = visibilitas seluruh bisnis konter, bukan volume transaksi; (b) transaksi konter berjumlah tinggi (ratusan/hari) → menagih per transaksi = menghukum aktivitas yang justru produktif, memicu kebencian saat renewal (Monetizing Innovation: metric harus bisa diprediksi & diaudit pelanggan); (c) per-seat salah karena konter punya 1–3 user saja.

**Rekomendasi 3 tier (Rupiah, belum termasuk PPN):**

| Tier | Harga | Isi | Peran desain |
|---|---|---|---|
| **Gratis** | **Rp0** | 1 konter, **≤50 transaksi/bulan**, ≤150 produk, POS + stok dasar + laporan harian, struk ber-watermark, data 6 bulan | **Akuisisi**, bukan bisnis. Batas 50 trx = tepat di bawah titik kebiasaan pemakaian harian → memaksa upgrade begitu dipakai sungguhan. **Leader (laba/COGS/piutang) tidak ada di sini.** |
| **Konter** (middle, target 70% pembeli) | **Rp79.000/bulan** atau **Rp790.000/tahun** (hemat ~17%) | POS, stok + IMEI/serial, **ledger pulsa + modal digital**, **piutang pelanggan**, **laba harian/laba per produk**, kas + rekap tutup toko, laporan export Excel, 2 user | **Ini tier yang dijual.** Mengalahkan Qasir (Rp58rb) & Kasir Pintar (Rp55,5rb) **bukan di harga** tapi di *fitur konter yang mereka tidak punya*; tetap jauh di bawah Majoo Starter (Rp249rb). |
| **Toko+** | **Rp149.000/bulan** atau **Rp1.490.000/tahun** | Semua di Konter + multi-pegawai dengan role & audit trail, harga modal terpisah/otorisasi, laporan tambahan (per pegawai, per kategori), notifikasi WhatsApp laporan harian, dukungan prioritas | Anchor & nilai tambah; menangkap konter dengan 2+ pegawai. |
| **Multi-cabang** | **[TAHAN DULU]** | Konsolidasi cabang, transfer stok antar cabang | **Jangan dijual sampai Stage 2 terbukti.** Label "segera hadir" maksimal. |

### 6.4 Skrip willingness-to-pay (jalankan ke 15 pemilik konter, jangan dijual dulu)

Ikuti mom-test: jangan sebut harga dulu sebelum tanya pengeluaran existing.

1. **Anchoring perilaku (bukan opini):** "Sekarang untuk pembukuan/gaji/dan aplikasi apa pun yang berkaitan, dalam sebulan bapak/ibu keluarkan berapa? Untuk apa saja?" *(catat angka riil, bukan "kayaknya")*
2. **Acceptable:** "Kalau ada aplikasi yang bisa langsung menunjukkan untung hari ini dan cocokkan uang kas tiap tutup toko — **mulai harga berapa yang menurut bapak/ibu masih murah/masih masuk akal?**"
3. **Expensive:** "Sampai berapa yang sudah terasa **mahal tapi mungkin masih dipertimbangkan**?"
4. **Prohibitive:** "Di atas berapa yang sudah **tidak akan dibeli sama sekali**?"
5. **Purchase probability (1–5):** "Kalau saya buka harga segitu, seberapa mungkin bapak/ibu berlangganan bulan ini? Skala 1–5." **Hitung hanya jawaban 5** (dan 4 sebagai "mungkin"); 1–3 = tidak.
6. **Trade-off (jangan tanya langsung):** "Kalau hanya bisa pilih satu: **laporan untung harian** atau **multi-pegawai dengan hak akses**, mana yang lebih penting? Kalau yang kedua tambah Rp70.000/bulan?" *(forced trade-off)*
7. **Commitment (wajib, penentu eksperimen):** "Kalau saya siapkan, mau coba 30 hari gratis dengan **syarat bapak masukkan 20 produk asli dan catat 1 minggu penuh**?" *(komitmen waktu = sinyal valid; pujian "bagus idenya" bukan sinyal)*

**Target sinyal lulus:** ≥5 dari 15 responden menjawab **angka prohibitive ≥ Rp150.000/bulan** (artinya ada ruang di Rp79rb–149rb) **DAN** ≥3 yang benar-benar mau coba dengan data asli. Bila mayoritas menjawab prohibitive ≤ Rp50.000 → **harga harus gratis/freemium atau produk harus di-monetisasi lain** (mis. komisi dari layanan, jualan hardware, pendampingan).

---

## 7. Beachhead + whole-product checklist

### 7.1 Skoring segmen kandidat (skala 1–5 per kriteria)

Kriteria diambil dari Crossing the Chasm (nyeri, akses, word-of-mouth, daya dikuasai) + kompetisi + cukup besar.

| Segmen | Nyeri | Akses | Word-of-mouth | Daya dikuasai | Kompetisi lemah | Cukup besar | **Total** |
|---|---|---|---|---|---|---|---|
| A. Konter pulsa/PPOB kecil (1 orang, modal kecil, tanpa device) | 3 | 4 | 4 | 5 | 1 (banyak pemain H2H + aplikasi gratis) | 3 | **20** |
| B. **Konter dengan device + aksesoris + servis, ≥1 pegawai, sering utang-piutang** | **5** | 4 | 4 | 4 | **4** | 4 | **25** |
| C. Toko retail HP & aksesoris murni (tanpa pulsa) | 4 | 3 | 3 | 3 | 2 (Majoo/Olsera/Kasir Pintar di sana) | 4 | **19** |
| D. Multi-cabang (2+ cabang milik 1 pemilik) | 5 | 2 | 2 | 2 | 4 | 2 | **17** |
| E. Konter di kota besar/plaza (PGC, ITC) | 4 | 2 | 3 | 2 | 2 | 3 | **16** |

**Pilihan beachhead: Segmen B — "konter dengan device + aksesoris + servis, punya ≥1 pegawai, dan terbiasa memberi utang ke pelanggan, di kota kecil–menengah."**

Alasan tegas (bukan "tergantung"):
- **Rasa sakit paling tajam & paling mahal:** modal terikat stok (device Rp5–15 juta), pegawai digaji tetap, piutang pelanggan yang mudah lupa → inilah kombinasi yang membuat "omzet ≠ untung" punya konsekuensi nyata (kas tidak cocok, uang pribadi tercampur).
- **Kompetitor paling lemah di titik ini:** pemain POS kuat di stok tapi tidak punya ledger pulsa; pemain pulsa tidak punya stok/modal barang; aplikasi gratis tidak punya IMEI/servis/piutang. **(Lihat §4 "celah".)**
- **Akses & word-of-mouth tinggi:** pemilik konter saling kenal (grup WA/Facebook konter, pasar grosir, sesama penyewa ruko) — 25 skor tertinggi.
- **Bukan beachhead: konter pulsa murni (A)** — nyeri lebih lemah, kompetitor gratis sudah vertical-specific, dan sumber pendapatannya sedang menyusut (§3.1).
- **Bukan beachhead: multi-cabang (D)** — daya dikuasai rendah sekarang, dan itu fitur Stage 2 (jangan jual masa depan).

**Definisi negatif (bukan pelanggan sekarang):** konter tanpa pegawai & tanpa stok device (cukup aplikasi gratis); konter yang jualannya murni counter pulsa di dalam ruko milik orang lain dengan modal <Rp1 juta; pemilik yang menolak memakai HP untuk bekerja.

### 7.2 Whole-product checklist (harus ada SEBELUM orang mau bayar)

Pragmatis (early majority) tidak membeli "produk", mereka membeli "produk utuh". Yang KONTER OS harus siapkan:

| Lapisan | Item wajib | Status di dokumen saat ini |
|---|---|---|
| Core technology | POS + stok + ledger + laporan laba | Ada di roadmap (Phase 4–5) |
| **Expected** | — | — |
| | Data tidak hilang saat internet mati (**offline-first / antrean sinkronisasi**, bukan "online-first") | ❌ Belum diputuskan (§15 poin 4) |
| | Struk thermal bekerja dengan printer murah (58mm/80mm Bluetooth) | ✅ Disebut Phase 6 |
| | Impor produk massal dari Excel/CSV | ⚠️ Disebut samar |
| **Augmented** (inilah yang benar-benar dibeli pragmatis) | **Dukungan WhatsApp dengan orang yang bisa dihubungi** (jam kerja, ≤4 jam respons) | ❌ Tidak ada di dokumen |
| | **Migrasi data dari buku/Excel** — tim yang menginputkan produk awal, gratis untuk 30 pelanggan pertama | ❌ Tidak ada |
| | **Pelatihan 15–30 menit** (video + jika perlu share screen) untuk owner + kasir | ❌ Tidak ada |
| | **Template laporan siap cetak** untuk bank/koperasi (bukti usaha) | ❌ Tidak ada |
| | **Jaminan uptime tertulis** (99,5% seperti target dokumen §12) + **backup yang sudah diuji restore**, bukan hanya "dibuat" | ⚠️ Target ada, SLA belum ada |
| | Jaminan data: **ekspor penuh kapan saja, tanpa kuncian** (menjawab kecemasan) | ❌ Tidak ada |
| | Kepatuhan pajak: invoice ber-PPN saat pelanggan minta | ❌ Belum dipikirkan |
| **Potential** | Multi-cabang, AI, prediksi stok | Ada (Stage 3–4) |

**Kesimpulan:** tanpa baris *Augmented* (WA support, migrasi, pelatihan, jaminan, template), pemilik konter tidak akan pindah dari buku tulis meski aplikasinya bagus.

---

## 8. 5 taktik akuisisi awal

Semua tanpa anggaran iklan besar. Kolom biaya = biaya uang riil (waktu developer dihitung sebagai biaya peluang, bukan uang).

| # | Taktik | Aksi pertama (konkret, minggu ini) | Metrik | Biaya |
|---|---|---|---|---|
| 1 | **Komunitas konter / grup WA & Facebook** | Bergabung ke 5 grup konter (mis. grup distributor pulsa & "Buku Toko Konter" di Facebook), **jangan jualan dulu** — jawab 10 pertanyaan pembukuan orang dengan angka nyata, lalu tawarkan template Excel gratis | Jumlah konter yang menanyakan "boleh minta template?" → **≥20/dari 5 grup** | Rp0 (hanya waktu) |
| 2 | **Kemitraan distributor pulsa / H2H** | Kirim penawaran ke distributor (mis. Bilink https://bilink.id, ServerMitra https://www.servermitra.com — punya ribuan mitra konter): "kami pasang sistem pencatatan untuk mitra Anda, Anda tidak bayar apa pun" | **≥1 distributor pilot** yang mau menyebarkan ke mitranya → target 50 konter terpapar | Rp0–500.000 (transport/administrasi) |
| 3 | **Kemitraan toko grosir aksesoris & HP di pusat ponsel (PGC/ITC/pasar lokal)** | Datang ke 3 toko grosir, demo 10 menit di HP, minta izin menempel QR/standee di kasir grosir | Jumlah scan QR/pendaftar dari 3 titik → **≥15 pendaftar/bulan** | Rp100.000–300.000 (standee/QR/flyer) |
| 4 | **Konten TikTok/IG edukasi "hitung untung konter"** | Bikin 10 video pendek: hitung untung 1 unit HP + 1 transaksi pulsa + 1 pasang tempered glass pakai angka nyata; akhiri dengan "cek untung kamu sendiri, gratis" | **Views ≥5.000 total** dan **≥10 DM/kontak** dari 10 video | Rp0 (modal HP + waktu) |
| 5 | **Referral + sebar ke konter tetangga (door-to-door)** | Kunjungi 10 konter di radius 3 km ruko tempat pilot; tawarkan **1 bulan gratis + 1 bulan gratis untuk konter yang direferensikan** | **≥3 dari 10 konter** mau dicoba; ≥1 referral masuk | Rp0 (waktu) + diskon langganan |

**Catatan disiplin:** satu taktik dulu sampai menghasilkan sinyal, baru tambah (1-Page Marketing: kuasai satu kanal sebelum menambah). Kanal default untuk beachhead kota kecil adalah **#1 + #5**, karena word-of-mouth pemilik konter sangat padat.

---

## 9. Unit economics `[ASUMSI]` + jalur BEP

Semua angka di bagian ini bertanda `[ASUMSI]` kecuali disebut sumber. Angka dikonversi ke Rp/bulan/akun, berbasis tier "Konter" Rp79.000.

| Pos | Nilai | Dasar |
|---|---|---|
| ARPU campuran | **Rp85.000/bulan** `[ASUMSI]` | Campuran 70% Konter Rp79rb + 25% Toko+ Rp149rb + 5% Gratis (Rp0) → 0,70×79.000 + 0,25×149.000 = 92.550; diturunkan ke 85.000 karena diskon tahunan & churn |
| Biaya server per tenant | **Rp8.000–15.000/bulan** `[ASUMSI]` | VPS + PostgreSQL + Redis + object storage untuk ~500–2.000 tenant; mengasumsikan arsitektur modular monolith dokumen §8 |
| Biaya dukungan per pelanggan | **Rp12.500–25.000/bulan** `[ASUMSI]` | 15–30 menit/bulan × Rp50.000/jam (nilai waktu developer solo). **Belum termasuk** lonjakan onboarding bulan pertama (diperkirakan 1,5–3 jam/pelanggan baru) |
| Biaya pembayaran (QRIS/VA) | **≈ Rp600–2.000/bulan** `[ASUMSI]` | 0,7–2,5% dari nilai tagihan |
| PPN 11% efektif | **≈ Rp8.400/bulan** (bila sudah PKP) | Tarif PPN resmi 12%, beban efektif transaksi umum tetap 11% (UU HPP No.7/2021 + PMK 131/2024) — https://online-pajak.com/tentang-efaktur-ppn/uu-ppn-terbaru |
| **Kontribusi bersih/akun** | **≈ Rp46.000–56.000/bulan** `[ASUMSI]` | 85.000 − 12.000 − 18.000 − 1.300 − 8.400 ≈ 45.300 (ambil titik tengah **Rp50.000**) |

| Turunan | Nilai | Catatan |
|---|---|---|
| CAC blended | **Rp0–75.000** `[ASUMSI]` | Organik/komunitas/referral ≈ Rp20.000; iklan kecil Rp150.000+. Acuan: LTV/CAC target >3× (Lean Startup) |
| Churn bulanan | **5–8%** `[ASUMSI]` | SMB mikro Indonesia; sensitif harga, musiman (lebaran/sepi), keputusan berbasis "uang habis atau tidak" |
| LTV (kontribusi) | **Rp625.000** (churn 8%) – **Rp1.000.000** (churn 5%) `[ASUMSI]` | LTV = kontribusi Rp50.000 ÷ churn |
| LTV/CAC organik | **≈ 8–50×** `[ASUMSI]` | Hanya valid bila akuisisi tetap organik |
| LTV/CAC iklan | **≈ 3,3×** (CAC Rp150.000, churn 8%) – **6,7×** (CAC Rp150.000, churn 5%) | Masih bisa sehat tapi rapuh: churn 12% → jatuh ke ~2,2× |

### Jalur BEP

- **Fixed cost operasional minimum** `[ASUMSI]`: server basis Rp500.000 + domain/email/tooling Rp400.000 + hardware/backup Rp200.000 = **Rp1.100.000/bulan** (tanpa menggaji founder).
- **BEP operasional (tanpa gaji founder):** Rp1.100.000 ÷ Rp50.000 kontribusi = **≈ 22–25 akun berbayar**.
- **BEP "layak jadi pekerjaan" (founder butuh hidup, mis. Rp8.000.000/bulan):** (Rp1.100.000 + Rp8.000.000) ÷ Rp50.000 = **≈ 182–185 akun berbayar**; target aman **200–250 akun** untuk menutup churn.
- **Berapa lama:** pada laju akuisisi 15 akun berbayar/bulan `[ASUMSI, konservatif untuk kanal komunitas+referral]` dan churn 8%/bulan, akumulasi bersih ≈ +9 akun/bulan → 25 akun dalam ±3 bulan, 200 akun dalam **±24 bulan**. **Ini bukan bisnis yang cepat; ini bisnis 2 tahun.**
- **Jika BEP operasional tidak tercapai dalam 6 bulan** (artinya <25 akun berbayar & >10% churn): **berhenti menjual, ubah kembali jadi portofolio** atau naikkan ARPU dengan menambah jasa (pendampingan/migrasi berbayar).

**Konsekuensi penting:** dengan kontribusi ~Rp50.000/akun, **satu jam dukungan pelanggan yang gagal dicegah bisa menghapus keuntungan satu akun selama 1–2 bulan.** Karena itu dukungan harus dirancang dengan biaya mendekati nol (FAQ, video, template balasan WA) sebelum jumlah pelanggan bertambah.

---

## 10. Risiko bisnis & mitigasi

| # | Risiko | Bukti/konsekuensi | Mitigasi konkret |
|---|---|---|---|
| 1 | **Pelanggan sangat sensitif harga; lantai pasarRp0** | `Buku Toko Konter` gratis selamanya; Qasir Rp58rb/bln; Kasir Pintar Rp55,5rb/bln (§2, §6.1) | Jangan bersaing di harga. Beda-kan di **ledger pulsa + modal barang + piutang** yang tidak dimiliki pemain murah. Akui gratis sebagai kanal akuisisi, bukan ancaman |
| 2 | **Dukungan pelanggan menyita waktu developer tunggal** | 1 developer (dokumen §9). 15–30 menit/bulan/pelanggan; saat onboarding 1,5–3 jam | Batasi jumlah pelanggan berdasarkan kapasitas dukungan (mis. maks 60 pelanggan sebelum merekrut), **jam dukungan tertulis**, self-service (video, FAQ, template balasan WA), satu kanal saja (WA Business, bukan telepon) |
| 3 | **Kewajiban pajak SaaS (PPN jasa digital)** | PPN resmi 12%, beban efektif 11% (UU HPP 7/2021, PMK 131/2024); mekanisme SPP-TDLN untuk jasa digital luar negeri (PMK 49/2026) — https://online-pajak.com/tentang-efaktur-ppn/uu-ppn-terbaru , https://konsulpajak.com/pmk-49-tahun-2026-ppn-transaksi-digital-luar-negeri | Sebelum melewati ambang PKP, hitung harga **sudah termasuk atau belum termasuk PPN secara eksplisit di halaman harga** (pemain besar menulis "belum termasuk PPN"). Simpan 11% setiap transaksi sejak awal agar tidak kaget. Catat juga PPh badan bila sudah berbadan hukum |
| 4 | **Kepercayaan data keuangan — pelanggan takut pindah karena data lama & takut terkunci** | Kecemasan ini adalah kekuatan Habit+Anxiety (JTBD). 77% masih manual (§3.4) → mereka punya buku & file Excel yang tidak mau hilang | **Migrasi gratis & impor Excel/CSV**, **ekspor penuh kapan saja**, backup yang bisa direstore dan diuji, pernyataan tertulis "data Anda milik Anda". Jangan pernah mematikan fitur ekspor di tier bawah (Monetizing Innovation: keamanan & ekspor data tidak boleh dijadikan sandera tier) |
| 5 | **Dependensi ke provider pulsa/H2H** | Transaksi digital bergantung pada server provider (OtomaX/IRS/agregator). Bila provider berhenti/menaikkan harga, modul digital mati | **Tahap 1 dokumen (pencatatan manual) memang pilihan yang tepat** — jangan buru-buru integrasi API. Bila nanti integrasi: abstraksi adapter multi-provider, idempotency, callback + status check (sesuai dokumen bagian 5), dan **jangan jual "transaksi otomatis" sebagai janji utama** |
| 6 | **Pasar menyusut di sisi telekomunikasi** | Koneksi seluler −38 juta dalam 2 tahun (bisnis.com); HP shipments −1,2% (CNBC) | Ikuti diversifikasi pelanggan (BRILink, PPOB, e-wallet, servis). Posisikan produk sebagai **pencatat semua sumber uang**, bukan "pencatat pulsa" — kalau pulsa mati, produk tetap bernilai |
| 7 | **Satu developer, ruang lingkup 8 modul + 16 minggu** | Roadmap dokumen (bagian 9) | Pangkas MVP: **POS + stok + kas + laporan laba + piutang**. Tunda purchase order, supplier, multi-cabang, API digital, AI, offline-first (sesuai Tier 2/3 dokumen — dokumen sudah benar di sini, tinggal ditegakkan) |
| 8 | **Risiko reputasi fitur "AI"/klaim berlebihan** | Aturan anti-slop, dan pasar sudah punya banyak klaim kosong | Jangan sebut AI di pemasaran sampai ada data transaksi nyata (dokumen sudah menyatakan ini; patuhi) |

---

## 11. 3 eksperimen validasi termurah + 10 langkah berikutnya

Urutan: eksperimen termurah & tercepat dulu (Lean Startup: tes asumsi paling berisiko dengan usaha paling kecil). **Tidak menulis kode produk baru sebelum E1 dan E2 selesai.**

### E1 — Landing page + waitlist (smoke test permintaan)
- **Hipotesis:** pemilik konter segmen B bersedia menyerahkan kontak WhatsApp untuk mencoba pembukuan yang menghitung laba.
- **Aksi:** 1 halaman: headline §5, 3 tangkapan layar mockup, satu tombol "Hubungi saya di WhatsApp", + form nama konter/kota/jumlah pegawai. Sebar ke grup WA/Facebook konter + TikTok (taktik §8.1 & §8.4). **Jangan bangun produk.**
- **Metrik:** (a) visitor→klik WA ≥10%; (b) kontak ≥30 dalam 14 hari; (c) ≥5 dari 30 berasal dari luar jaringan pribadi.
- **Decision rule:** <5% klik **DAN** <10 kontak → pesan/kategori salah, jangan bangun. ≥10% klik **DAN** ≥30 kontak → lanjut E2.
- **Effort:** 1–2 hari.

### E2 — 10 wawancara pemilik konter (Mom Test)
- **Hipotesis:** ≥6 dari 10 menyebut (tanpa dipancing) masalah laba/kas/piutang sebagai hal yang mengganggu, dan ≥3 saat ini memakai buku/Excel yang mereka keluhkan.
- **Aksi:** wawancara 15–20 menit, aturan mom-test: **jangan sebut produk**, tanya **peristiwa lampau** ("terakhir kali kamu merasa uang kas tidak cocok, kapan itu? apa yang kamu lakukan?"). Wajib tutup dengan komitmen: minta **lihat buku catatan mereka** atau **izin mencoba 30 hari dengan data asli**.
- **Metrik:** jumlah penyebutan masalah (tak dipancing) + jumlah komitmen nyata (menunjukkan buku / setuju pilot). Skor mom-test ≥6/7 per wawancara.
- **Decision rule:** <3/10 menyebut masalah laba/kas secara spontan → **pivot segmen atau pivot masalah**, jangan bangun modul baru. ≥3 komitmen pilot → lanjut E3 dengan 1 konter.
- **Effort:** 3–5 hari (termasuk mencari narasumber via §8.1 & §8.5).

### E3 — Concierge MVP pada 1 konter nyata (Wizard of Oz)
- **Hipotesis:** bila pemilik konter diberi laporan laba harian + rekap kas yang benar (dihitung manual oleh founder dari catatan mereka), dia memakainya setiap tutup toko dan tetap ingin memakainya di minggu kedua.
- **Aksi:** 2 minggu, **tanpa membangun aplikasi**. Founder memproses data konter pilot (foto struk/catatan) ke Google Sheet dengan logika produk (modal per transaksi, pisahkan pulsa vs barang vs jasa, hitung laba, cocokkan kas). Kirim hasil tiap malam via WhatsApp.
- **Metrik:** (a) berapa malam pemilik membalas/menanyakan laporan (target ≥10 dari 14 hari); (b) apakah pemilik memakai angka itu untuk keputusan nyata (mis. menaikkan harga jual produk tertentu); (c) kesediaan membayar (skrip §6.4) setelah 2 minggu.
- **Decision rule:** pemilik tidak menanyakan laporan di minggu kedua → **job yang dipilih salah** (mungkin yang dicari bukan "laba", tapi "kepercayaan kas" atau "laporan untuk pinjaman"). Justru : bila pemilik menawarkan bayar/tanda tangan pilot → **batalkan portofolio-mode, ubah rencana jadi bisnis.**
- **Effort:** 2 minggu, paruh waktu.

### 10 langkah berikutnya (urut, dengan gerbang keputusan)

1. **Putuskan mode sekarang:** tulis di `DECISION_LOG.md` apakah tujuan proyek = portofolio atau bisnis (dokumen §15 poin 5). Beda mode = beda definisi selesai.
2. **Kunci beachhead** sesuai §7 (Segmen B) — hapus "semua jenis konter" dari spesifikasi.
3. **Jalankan E1** (1–2 hari). Gerbang: ≥10% klik WA & ≥30 kontak.
4. **Jalankan E2** (10 wawancara). Gerbang: ≥3 komitmen pilot.
5. **Jalankan §6.4 skrip WTP** di sesi E2 — kunci angka acceptable/expensive/prohibitive sebelum menulis PRD harga.
6. **Jalankan E3** (concierge 1 konter). Gerbang: pemakai aktif di minggu kedua atau pembayaran nyata.
7. **Perbaiki positioning** dengan hasil wawancara (canvas §4 → versi final), tulis one-liner & headline final.
8. **Pangkas MVP** ke 5 modul (§10 risiko 7) dan tulis ulang roadmap berdasarkan bukti, bukan berdasarkan modul.
9. **Siapkan whole-product minimum** (§7.2): impor Excel, dukungan WA, video pelatihan, template laporan, ekspor penuh.
10. **Baru bangun.** Semua keputusan teknis (offline-first? PWA? Laravel+Next.js?) baru diambil setelah langkah 1–7 selesai — karena jawabannya berbeda untuk mode portofolio vs bisnis, dan berbeda untuk beachhead B dibanding beachhead A.

---

## Lampiran — daftar sumber (akses 2026-11-25)

Harga & produk: https://majoo.id/harga · https://olsera.com/id/pricing · https://equiperp.com/blog/olsera-pos · https://www.pawoon.com/harga · https://undercover.co.id/analisa/pawoon · https://qasir.id/qasir-pro · https://web.qasir.id · https://mokapos.com/en/pricing · https://posmana.id/en/pos/moka · https://kasirpintar.co.id/harga · https://isellercommerce.com/id/pricing · https://posmana.id/en/pos/iseller · https://kledo.com/harga · https://www.otomax-software.com/harga/ · https://shopee.co.id/Software-Server-Pulsa-Otomax-Ultimate-Original-i.36776994.23213867321 · http://softwarepulsairs.com · https://digiswitch.id/ · https://serpul.co.id · https://kiosbank.id/aplikasi-ppob-komputer · https://infinitysmart.co.id · https://zonamaster.my.id/advance · https://payuni.co.id/sagitariuscloud.html · https://play.google.com/store/apps/details?id=konter.dev.sav · https://play.google.com/store/apps/details?id=com.credibook.app · https://play.google.com/store/apps/details?id=com.maxsi.pos · https://www.finpay.id/ · https://tab.co.id/id/blog/biaya-aplikasi-kasir-untuk-toko · https://posmana.id/banding/majoo-vs-esb

Pasar & regulasi: https://teknologi.bisnis.com/read/20261116/101/2021629/nomor-hp-terkoneksi-jaringan-seluler-ri-berkurang-38-juta-dalam-2-tahun · https://cnbcindonesia.com/tech/20240401082224-37-526930/fenomena-pgc-seperti-kuburan-pedagang-hp-curhat-sepi-pembeli · https://inet.detik.com/consumer/d-8750588/samsung-rajai-pasar-hp-indonesia-q3-2026-saat-pasar-nyungsep · https://qiospay.com/blog/5-strategi-jitu-tingkatkan-omzet-agen-ppob-di-2026 · https://qiospay.com/blog/berapa-modal-jadi-agen-ppob-qiospay-dan-untungnya-2026 · https://amp.suara.com/bisnis/2025/11/26/074526/riset-77-persen-umkm-masih-lakukan-pencatatan-keuangan-secara-manual · https://journal-feb.utssurabaya.ac.id/index.php/JURASIMA/article/download/76/50/254 · https://ekon.go.id/cari?query=umkm · https://www.detik.com/bali/bisnis/d-7865334/diversifikasi-usaha-konter-hp-dengan-jadi-agen-brilink · https://online-pajak.com/tentang-efaktur-ppn/uu-ppn-terbaru · https://konsulpajak.com/pmk-49-tahun-2026-ppn-transaksi-digital-luar-negeri · https://ekonomi.bisnis.com/read/20261104/259/2017961/pajak-digital-9-november-bukan-pajak-baru-ini-transaksi-yang-benar-benar-kena-ppn

Label yang dipakai: `[ESTIMASI]` = diturunkan dengan rumus yang ditampilkan; `[ASUMSI]` = angka model unit economics tanpa sumber pasar; `[HARGA TIDAK DITEMUKAN]` = halaman resmi tidak menampilkan angka saat diakses; `[HARGA RESMI TIDAK TERBACA]` = harga ada tetapi berbentuk gambar/tidak dapat dibaca; `[PERLU RISET LANJUT]` = klaim yang tidak dapat diverifikasi.
