# KONTER OS — Vision Input (raw, dari owner produk)

> Status: INPUT MENTAH, bukan spesifikasi. Belum ada keputusan yang dikunci.
> Dokumen ini adalah sumber asli yang harus dikritik, bukan diagungkan.
> Tanggal diterima: 2026-11-25

---

## 1. Product Vision

**majoo.id** — "KONTER OS — Smart Retail Management System"
Sistem operasional digital untuk konter HP, pulsa, paket data, aksesoris, dan layanan pembayaran.

Business Management · Point of Sale · Inventory System · Financial Tracking

Nama KONTER OS hanya nama kerja sementara.

**Visi produk:** satu platform terintegrasi yang memungkinkan pemilik konter mengelola seluruh aktivitas bisnisnya dari satu tempat.

**Prinsip utama:**
1. Simple — mudah digunakan tanpa pelatihan teknis.
2. Accurate — seluruh transaksi dan keuangan tercatat konsisten.
3. Connected — penjualan, stok, kas, laporan saling terhubung.
4. Reliable — data tidak mudah hilang, perubahan penting dapat dilacak.
5. Scalable — dari satu konter menjadi multi-cabang.

---

## 2. Problem Analysis

| Permasalahan | Dampak | Solusi sistem |
|---|---|---|
| Pencatatan manual | Data hilang/salah | Digital transaction records |
| Stok tidak terkontrol | Barang habis tanpa diketahui | Inventory management |
| Keuntungan tidak jelas | Pemilik sulit tahu profit | Profit calculation |
| Uang kas bercampur | Sulit rekonsiliasi | Cash management |
| Utang pelanggan tidak tercatat | Piutang terlupakan | Debt management |
| Riwayat transaksi berantakan | Sulit cari transaksi lama | Transaction history |
| Pembelian barang tidak terdata | Modal & stok tidak akurat | Purchase management |
| Laporan dibuat manual | Butuh banyak waktu | Automated reporting |

**Masalah terpenting — omzet bukan keuntungan.**
Contoh: penjualan Rp2.000.000, modal barang terjual Rp1.500.000, biaya operasional Rp100.000 → keuntungan operasional Rp400.000.
Sistem harus membedakan: omzet, modal barang, keuntungan, arus kas, saldo kas. Dashboard tidak boleh menampilkan total transaksi lalu menyebutnya profit.

---

## 3. Target Users & Roles

1. **Owner / Pemilik Konter** — kontrol penuh: keuangan, laporan, stok, karyawan, pengaturan. Full access.
2. **Cashier / Kasir** — penjualan, transaksi, cari produk, proses pembayaran. Operational access.
3. **Staff / Pegawai** — kelola stok, lihat produk, aktivitas operasional sesuai izin. Limited access.

Butuh RBAC. Kasir tidak boleh menghapus transaksi lama atau mengubah harga modal tanpa izin.

---

## 4. Product Architecture — 8 Modul Utama

**01. Dashboard & Business Overview** — total penjualan hari ini, gross/net profit, jumlah transaksi, saldo kas, produk terlaris, stok menipis, piutang belum dibayar, grafik penjualan.

**02. Point of Sale (POS)** — pencarian produk cepat, scan barcode, keranjang, multiple products, diskon, pembayaran tunai & non-tunai, pembayaran sebagian/utang, cetak/bagikan struk, riwayat transaksi.

**03. Inventory Management** — kategori produk, SKU & barcode, harga modal, harga jual, jumlah stok, stock adjustment, stock opname, low-stock alerts, serial number/IMEI untuk perangkat tertentu.

**04. Purchase & Supplier Management** — data supplier, purchase orders, penerimaan barang, harga pembelian, utang supplier, riwayat pembelian.

**05. Financial Management** — pemasukan, pengeluaran, modal, cash flow, saldo kas, rekonsiliasi kas, piutang pelanggan, laporan keuntungan.

**06. Customer & Debt Management** — database pelanggan, riwayat pembelian, catatan utang, pembayaran cicilan, jatuh tempo, riwayat pelunasan.

**07. Reports & Analytics** — laporan penjualan harian/bulanan, keuntungan, produk terlaris, stok, pengeluaran, piutang, export PDF/Excel.

**08. User, Settings & Audit** — user management, role & permissions, business profile, pengaturan pajak/diskon, activity logs, audit trail, backup & restore.

---

## 5. Modul Khusus — Karakteristik Bisnis Konter

**A. Penjualan Barang Fisik** — smartphone, casing & tempered glass, charger & kabel, headset, power bank, kartu perdana. Tiap barang punya harga modal, harga jual, stok, histori pergerakan.

**B. Produk Digital** — pulsa, paket data, token listrik, voucher game, pembayaran tagihan. Harus punya: nomor tujuan, provider, nominal, harga modal, harga jual, status transaksi, referensi transaksi.

**C. Jasa Konter** — pasang tempered glass, servis HP, instalasi aplikasi, pemindahan data. Harus bisa mencatat biaya jasa & keuntungan tanpa mengurangi stok barang yang tidak digunakan.

**Digital Transaction Management (pembeda produk):**
Alur pulsa: kasir pilih Pulsa 50.000 → masukkan nomor tujuan → catat harga modal & harga jual → proses → status Success/Failed/Pending.
Tahap 1: pencatatan manual setelah kasir memproses via provider masing-masing.
Tahap 2: integrasi API provider/payment gateway nyata.
Peringatan eksplisit: jangan pura-pura transaksi otomatis hanya dengan mengubah status di website. Integrasi wajib punya callback, status check, idempotency, penanganan pending agar tidak ada transaksi ganda.

---

## 6. Core Business Workflow

### Workflow A — Penjualan barang

```mermaid
flowchart TD
  A[Kasir membuka POS] --> B[Memilih / scan produk]
  B --> C[Produk masuk keranjang]
  C --> D[Menghitung total]
  D --> E[Memilih metode pembayaran]
  E --> F{Pembayaran}
  F -->|Lunas| G[Konfirmasi transaksi]
  F -->|Sebagian / Utang| H[Catat piutang]
  G --> I[Simpan transaksi]
  H --> I
  I --> J[Kurangi stok]
  I --> K[Catat pembayaran & kas]
  I --> L[Hitung profit]
  I --> M[Buat struk]
```

Setiap transaksi punya satu identitas unik. Saat transaksi berhasil: penjualan masuk laporan, stok berkurang, pembayaran masuk pencatatan kas, modal barang dihitung, profit diperbarui, struk tersedia. Semua proses konsisten — kalau satu gagal, jangan tinggalkan transaksi setengah jadi.

### Workflow B — Pembelian stok

```mermaid
flowchart TD
  A[Owner membuat pembelian] --> B[Memilih supplier]
  B --> C[Menambahkan barang]
  C --> D[Mengisi harga beli & jumlah]
  D --> E[Konfirmasi penerimaan barang]
  E --> F[Stok bertambah]
  F --> G{Catat utang supplier / pembayaran}
  G --> H[Update laporan pembelian]
```

### Workflow C — Pengelolaan keuangan

```mermaid
flowchart LR
  A[Aktivitas bisnis] --> B[Penjualan]
  A --> C[Pengeluaran]
  A --> D[Pembayaran piutang]
  A --> E[Pembayaran supplier]
  B --> F[Financial Ledger]
  C --> F
  D --> F
  E --> F
  F --> G[Cash Flow]
  G --> H[Laporan Keuangan]
  H --> I[Rekonsiliasi Kas]
  I --> J[Analisis Profit]
```

**Catatan arsitektur penting:** jangan hitung saldo kas hanya dari penjumlahan transaksi penjualan. Pembayaran utang, pengeluaran, transfer antar-kas, pembayaran supplier juga harus diperhitungkan. Pisahkan pencatatan pendapatan, biaya, piutang, utang, dan pergerakan kas.

---

## 7. UI/UX Direction

Harus terasa seperti software bisnis profesional, bukan template admin dashboard biasa.

- Minimal interface — inspirasi hierarki dan whitespace.
- Business overview — informasi bisnis mudah dibaca.
- POS experience — cepat, jelas, minim langkah.
- Inventory interface — data produk terstruktur, mudah dikelola.

**Navigasi:** Overview · POS · Transactions · Products · Inventory · Purchases · Customers · Finance · Reports · Settings

**Standar desain:**
- Desktop-first untuk kasir & administrasi.
- Responsive untuk smartphone pemilik.
- Sidebar ringkas & konsisten.
- POS harus punya akses cepat keyboard.
- Pencarian produk responsif.
- Tidak terlalu banyak card.
- Tabel: filter, sorting, pagination, pencarian.
- Empty/loading/error/success state dirancang.
- Konfirmasi untuk tindakan berisiko (mis. pembatalan transaksi).
- Tidak pakai data dummy sebagai pengganti fungsi backend.

---

## 8. Technical Architecture

Rekomendasi: **modular monolith** dulu. Microservices sejak awal hanya menambah kompleksitas deployment/maintenance.

```
Frontend Application — Next.js + TypeScript (POS, Dashboard, Inventory, Reports)
        ↓ Authenticated API
Backend Application — Laravel (Business Logic, Auth, Validation, Permissions)
        ↓
Database — PostgreSQL (Transactions, Inventory, Finance, Users, Audit Logs)
        ↓
Supporting: Redis (cache/queue), Object Storage (struk, gambar, dokumen),
            Security (RBAC, audit trail, backups), Deployment (hosting + monitoring)
```

**Rekomendasi teknologi:**

| Layer | Teknologi |
|---|---|
| Frontend | Next.js, TypeScript |
| UI | Tailwind CSS, shadcn/ui |
| Backend | Laravel |
| API | REST API |
| Database | PostgreSQL |
| Auth | Laravel Sanctum |
| Validation | Laravel Form Requests |
| State | Zustand / TanStack Query |
| Charts | Recharts |
| Testing | Pest, PHPUnit, Playwright |
| Deployment | Docker + VPS |

Stack ini rekomendasi awal, bukan keputusan yang tidak boleh berubah.

**Database planning — domain tabel utama:**

| Domain | Entitas |
|---|---|
| Identity | users, roles, permissions |
| Business | stores, branches, shifts |
| Catalog | products, categories, product_variants |
| Inventory | stock_movements, stock_adjustments |
| Purchasing | suppliers, purchases, purchase_items |
| Sales | transactions, transaction_items, payments |
| Finance | cash_accounts, financial_entries, expenses |
| Customers | customers, receivables, receivable_payments |
| Digital | digital_transactions, providers |
| Service | service_orders, service_items |
| Governance | audit_logs, activity_logs |

**Prinsip database:**
1. Pakai database transaction untuk penjualan & pembelian.
2. DECIMAL untuk uang, bukan floating point.
3. UUID atau ID konsisten untuk identitas transaksi.
4. Simpan snapshot harga jual & modal saat transaksi terjadi.
5. Jangan hapus permanen transaksi finansial yang sudah terkonfirmasi.
6. Stock movement sebagai sumber histori perubahan stok.
7. Pisahkan status transaksi dari status pembayaran.

---

## 9. Development Roadmap (12–16 minggu, 1 developer + AI agent)

- **Phase 0 (Week 1) Discovery & Research** — proses operasional konter, wawancara calon pengguna, pemetaan masalah, analisis kebutuhan, scope MVP, dokumentasi asumsi. AC: kebutuhan & alur bisnis disepakati.
- **Phase 1 (Week 2) PRD & System Design** — PRD, functional/non-functional requirements, user stories, use case, ERD & schema, API spec, role permission matrix, business rules. AC: tidak ada workflow kritis yang belum didefinisikan.
- **Phase 2 (Week 3–4) UI/UX & Design System** — design system, typography & color tokens, navigation architecture, dashboard, POS, inventory, finance, responsive layouts, prototype interaktif. AC: alur bisa diuji lewat prototype.
- **Phase 3 (Week 5) Foundation & Infrastructure** — repo structure, frontend init, backend init, migrations, auth, RBAC, API foundation, logging, dev environment. AC: FE, BE, DB terhubung & diuji.
- **Phase 4 (Week 6–8) Core Business Modules** — product & category, inventory, supplier & purchasing, POS, transaction, payment, customer & receivables. AC: satu siklus penjualan & pembelian berhasil dari UI sampai DB.
- **Phase 5 (Week 9–10) Finance & BI** — cash management, financial ledger, expenses, profit calculation, cash reconciliation, reports, analytics, PDF/Excel export. AC: laporan bisa direkonsiliasi dengan transaksi & saldo kas.
- **Phase 6 (Week 11) Specialized Konter Features** — pulsa & paket data, token listrik, digital transaction records, service management, IMEI/serial tracking, receipt printing. AC: tiap jenis transaksi punya workflow & perhitungan benar.
- **Phase 7 (Week 12–13) QA & Security** — unit, integration, E2E, authorization testing, transaction consistency testing, performance testing, security audit, backup & recovery testing. AC: alur kritis lulus, tidak ada bug blocker.
- **Phase 8 (Week 14) Production & Launch** — deployment, domain & SSL, DB backup, monitoring, initial data import, user onboarding, smoke test. AC: bisa dipakai konter sungguhan dengan data sungguhan.
- **Phase 9 (Week 15–16) Post-launch** — feedback, bug fix, UX improvement, performance optimization, feature prioritization, iteration. AC: masalah nyata ditangani berdasarkan feedback.

Timeline bukan janji; beberapa fase bisa lebih panjang tergantung riset, integrasi provider, kebutuhan perangkat keras.

---

## 10. MVP Strategy

**Tier 1 — Essential MVP (wajib sebelum uji di konter nyata):**
authentication & user roles · dashboard dasar · product management · inventory management · POS & transaksi · payment management · transaction history · cash management · expense management · basic sales reports · customer & piutang.

**Tier 2 — Business Expansion:**
supplier management · purchase management · stock opname · digital transactions · service management · IMEI tracking · advanced financial reports · barcode scanner · receipt printer · Excel/PDF export.

**Tier 3 — Advanced Product (future):**
multi-branch · automated digital product API · payment gateway · WhatsApp notifications · advanced analytics · demand forecasting · AI business assistant · offline-first POS · subscription management.

Checklist = klasifikasi scope, bukan status implementasi. AI sengaja tidak masuk MVP: selesaikan pencatatan & perhitungan bisnis dulu.

---

## 11. Critical Business Rules & Edge Cases

| Skenario | Perilaku sistem |
|---|---|
| Produk habis | Cegah penjualan jika stok negatif tidak diizinkan |
| Transaksi dibatalkan | Buat reversal & kembalikan stok |
| Pembayaran sebagian | Catat sisa piutang |
| Pelanggan bayar utang | Update piutang & kas |
| Harga produk berubah | Transaksi lama pakai snapshot harga |
| Dua kasir jual stok terakhir | Locking / atomic stock validation |
| Transaksi pulsa pending | Jangan dianggap sukses/gagal sebelum ada kepastian |
| Pengembalian barang | Catat refund & kondisi barang |
| Kas beda dengan sistem | Tampilkan selisih rekonsiliasi |
| Pegawai mengubah transaksi | Simpan audit trail |

**Standar kualitas:**
- Tidak ada transaksi penjualan ganda karena double-click.
- Tidak ada pengurangan stok ganda akibat retry.
- Tidak ada perubahan histori transaksi secara diam-diam.
- Seluruh nilai finansial punya sumber pencatatan yang bisa ditelusuri.
- Semua endpoint memvalidasi kepemilikan toko & izin pengguna.
- Backup bisa dipulihkan, bukan hanya berhasil dibuat.
- Sistem punya mekanisme error handling yang jelas.

---

## 12. Product Validation

**Simulasi Konter ABC:** modal awal Rp10 jt · 150 produk · 2 pegawai · 1 cabang.

**Skenario uji:**
1. Owner memasukkan 150 produk.
2. Owner memasukkan harga modal & harga jual.
3. Kasir menjual tiga barang.
4. Kasir mencatat transaksi pulsa.
5. Pelanggan beli barang dengan pembayaran sebagian.
6. Owner melakukan pembelian stok.
7. Kasir mencatat pengeluaran operasional.
8. Owner membuka laporan harian.
9. Owner mencocokkan saldo sistem dengan uang sebenarnya.

**KPI keberhasilan:**

| KPI | Target awal |
|---|---|
| Waktu pencatatan transaksi | ≤ 15 detik (transaksi sederhana) |
| Kesalahan perhitungan | 0 pada pengujian |
| Transaksi tercatat | 100% |
| Akurasi stok | 100% pada data pengujian |
| Rekonsiliasi keuangan | Bisa ditelusuri sepenuhnya |
| Ketersediaan sistem | 99,5% setelah stabil |

Angka = target pengembangan, bukan hasil tercapai.

---

## 13. Struktur Dokumentasi Project

```
KONTER-OS/
├── docs/
│   ├── 00_DISCOVERY/   market-research.md · user-interviews.md · problem-analysis.md
│   ├── 01_PRODUCT/     product-vision.md · prd.md · user-personas.md · user-stories.md · feature-priorities.md
│   ├── 02_SYSTEM_DESIGN/ architecture.md · database-design.md · erd.md · api-specification.md · business-rules.md · permissions.md
│   ├── 03_UI_UX/       design-system.md · information-architecture.md · user-flows.md · screen-specifications.md
│   ├── 04_DEVELOPMENT/ roadmap.md · implementation-plan.md · coding-standards.md
│   ├── 05_TESTING/     test-strategy.md · test-cases.md · acceptance-criteria.md
│   └── 06_DEPLOYMENT/  deployment-guide.md · backup-strategy.md · operations-guide.md
├── frontend/  backend/  infrastructure/  tests/
├── README.md
└── AGENTS.md
```

Setiap fase wajib punya dokumentasi, artefak, dan bukti verifikasi. Jangan klaim fitur selesai hanya karena halaman UI sudah dibuat.

---

## 14. Strategi Jangka Panjang

- **Stage 1 Single Store** — satu konter, fokus operasional & validasi.
- **Stage 2 Multi-user & Multi-branch** — owner awasi beberapa pegawai & cabang dari satu akun.
- **Stage 3 SaaS Platform** — layanan berlangganan untuk banyak pemilik konter.
- **Stage 4 Intelligent Retail** — analitik, prediksi stok, AI assistant dari data transaksi nyata.

**Monetisasi (untuk diuji nanti):** Free (1 toko, fitur dasar, batas pakai) · Starter (POS, stok, laporan) · Pro (keuangan, pegawai, analitik) · Business (multi-cabang, integrasi). Harga belum ditentukan sebelum tahu willingness to pay.

---

## 15. Keputusan Strategis yang BELUM Diputuskan

1. **Target konter:** konter HP lengkap (pulsa, data, aksesoris, smartphone, servis) / konter pulsa-digital saja / toko retail HP & aksesoris / semua jenis konter modular?
2. **Platform:** web responsive / PWA / web + PWA offline?
3. **Pengguna awal:** satu konter dulu / beberapa konter / langsung SaaS multi-tenant?
4. **Koneksi:** online-first / offline-first / hybrid dengan antrean sinkronisasi?
5. **Tujuan project:** portfolio + produk terpakai / produk komersial / dipakai konter sendiri-keluarga / portfolio + disiapkan jadi SaaS?
6. Kebutuhan khusus lain?

**Rekomendasi pemilik dokumen:** sistem manajemen konter HP terintegrasi · web responsive + PWA · modular monolith · Laravel + Next.js + TypeScript + PostgreSQL · target awal satu konter nyata · arah jangka panjang SaaS multi-tenant. Urutan kerja: discovery & validasi → PRD & business requirements → arsitektur & database → UI/UX & prototype → implementasi per modul → testing skenario nyata → deploy & evaluasi.

**Pesan penutup pemilik dokumen:** jangan mengejar banyaknya fitur, kejar akurasi sistemnya. Website kasir yang terlihat bagus mudah dibuat; software yang menjaga stok akurat, kas bisa dipertanggungjawabkan, keuntungan dihitung benar, dan transaksi tidak hilang — itu yang bernilai.
