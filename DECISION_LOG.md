# DECISION_LOG — KONTER OS

> Architecture Decision Record (ADR) untuk keputusan yang mahal dibalik.
> Aturan: keputusan di sini **mengikat**. Kalau implementasi berbeda dari log ini, implementasinya yang salah.
> Setiap entri: konteks, keputusan, alternatif yang ditolak, konsekuensi, sumber.

Status: `Accepted` · `Superseded` · `Proposed`

---

## D-001 — Tujuan utama & pengguna pertama

- **Status**: Accepted (2026-11-25, owner produk)
- **Konteks**: Dokumen visi §15.5 menanyakan apakah ini portfolio, produk komersial, konter sendiri, atau SaaS. Enam lane review sepakat dokumen ini belum punya satu kriteria sukses.
- **Keputusan**: Tujuan utama = **dogfood: produk dipakai nyata di 1 konter**. Arsitektur siap-SaaS (`tenant_id` sejak awal), tapi driver keputusan = kebutuhan konter nyata. Target segmen = konter HP kecil 1–2 pegawai: aksesoris + pulsa/paket data + servis ringan.
- **Alternatif ditolak**: (a) portfolio-only → fitur dibuat untuk tampilan, tanpa feedback, vanity; (b) SaaS multi-tenant langsung → waktu habis di billing/isolasi sebelum nilai terbukti; (c) konter pulsa murni → margin 1–2%, willingness to pay rendah, bersaing dengan app H2H gratis.
- **Konsekuensi**: Kriteria sukses = konter pilot berjalan 14 hari dengan rekonsiliasi kas Rp0 dan owner mau lanjut. Fitur yang tidak melayani itu (multi-cabang, AI, loyalty) ditunda meskipun menarik.
- **Sumber**: `docs/07_REVIEW/01-product-critique.md` §8 §15.1 · `docs/07_REVIEW/05-business-gtm-critique.md` §7.1 (skoring beachhead 25/30)

---

## D-002 — Stack

- **Status**: Accepted (2026-11-25, owner produk)
- **Konteks**: Visi §8 mengusulkan Laravel + Next.js; mentor (review arsitektur) menandai biaya dua bahasa untuk 1 dev + AI agent.
- **Keputusan**: **Laravel + Next.js + TypeScript + PostgreSQL + Redis**, deployment Docker. Sanctum mode SPA cookie (bukan bearer token di localStorage).
- **Alternatif ditolak**: Next.js + NestJS satu bahasa — meskipun mengurangi konteks switching, ini **substitusi** dari dokumen yang harus disetujui eksplisit dan memaksa merakit sendiri auth/queue/policy yang sudah matang di Laravel.
- **Konsekuensi**: Dua container, dua toolchain, dua CI job. Lingkungan lokal sudah siap (PHP 8.3.30, Composer 2.10.2, Node 24.18.0, Docker 29.8.2). CI wajib menjalankan lint + typecheck kedua sisi.
- **Sumber**: visi §8 · `01-product-critique.md` §8 §15.2 · `03-security-critique.md` §6.1

---

## D-003 — Platform & kebijakan koneksi

- **Status**: Accepted (2026-11-25, owner produk)
- **Keputusan**: Web responsive-first + **PWA installable**. **Online-first**: tulis = online only di MVP; baca = cache; semua endpoint tulis idempoten dan punya retry aman. Tidak ada offline write untuk stok/pembayaran.
- **Alternatif ditolak**: offline-first penuh — konflik sinkronisasi, ID client-side, clock skew, risiko oversell, dan MVP mundur berbulan-bulan (arsitektur §9).
- **Konsekuensi**: Kasir berhenti menjual saat internet putus. Batas keputusan eksplisit: bila pilot menunjukkan koneksi putus lebih dari 3×/hari, offline write menjadi wajib dalam 3 bulan — bukan "nanti". UI tetap wajib punya state offline/partial.
- **Sumber**: `02-architecture-critique.md` ADR-006 · `01-product-critique.md` §8 §15.4

---

## D-004 — Validasi pasar DILEWATI (risiko disadari)

- **Status**: Accepted (2026-11-25, keputusan eksplisit owner produk)
- **Keputusan**: E-1 (concierge uji 3 konter) dan E-2 (smoke test + deposit founding) **tidak dijalankan** sebelum build. Build dimulai langsung.
- **Risiko yang TIDAK teruji** (dicatat permanen):
  1. Owner mau menginput & memelihara data setiap hari.
  2. Rekonsiliasi kas per shift benar-benar menambah kepercayaan.
  3. Profit akurat (bukan omzet) adalah alasan owner bersedia membayar.
  4. Kasir mau memakai konsisten tanpa pelatihan.
- **Konsekuensi**: Asumsi 1–4 masuk sebagai **asumsi terbuka**, bukan fakta. Semua keputusan turunan (prioritas fitur, bahasa UI, alur onboarding) bisa berubah setelah konter pilot pertama. Bila asumsi 1 atau 3 salah, MVP yang sudah dibangun berisiko besar tidak dipakai.
- **Mitigasi wajib**: pilot 14 hari tetap dijalankan sebelum investasi fitur Tier 2; hasil pilot dicatat di `ENGINEERING_LESSONS.md`, bukan dibiarkan lisan.
- **Sumber**: `01-product-critique.md` §9 (E-1..E-3)

---

## D-005 — Model keuangan: double-entry

- **Status**: Accepted
- **Keputusan**: Semua pergerakan nilai dicatat sebagai `journal_entries` + `journal_lines` (double-entry), DILARANG memakai `financial_entries` single-entry seperti di visi §8. `cash_accounts` turun pangkat jadi register kas fisik/bank yang menunjuk satu akun COA.
- **Alternatif ditolak**: single-entry + tabel saldo agregat → tidak ada trial balance, saldo tidak menutup, tutup buku mustahil, audit pajak gagal.
- **Konsekuensi**: Semua modul (POS, pembelian, pengeluaran, piutang, utang, digital) wajib posting jurnal dalam transaksi DB yang sama. Jurnal tidak balance = transaksi gagal di COMMIT (deferred constraint trigger), bukan diam-diam salah.
- **Sumber**: `02-architecture-critique.md` ADR-001 §4 · `01-product-critique.md` C-07

---

## D-006 — Tipe data uang & costing

- **Status**: Accepted (mengalahkan formulasi "integer rupiah" di `01-product-critique.md` §8)
- **Keputusan**: `numeric(19,2)` untuk uang · `numeric(19,4)` untuk unit cost · `numeric(18,3)` untuk qty. Pembulatan half-up ke 2 desimal saat posting jurnal. **Uang lintas API = string, bukan number.** Dilarang `float`/`double` di mana pun, termasuk kolom cache dan payload JSON.
- **Alasan**: unit cost rata-rata bergerak tidak bulat (7 unit @ Rp1.500.000 = Rp214.285,714/unit). "Integer rupiah" polos memaksa HPP error terakumulasi dan tidak bisa mengalokasikan diskon/penjualan parsial.
- **Metode costing**: **MAC (perpetual moving average)** untuk aksesoris/consumable; **specific identification per IMEI/serial** untuk device. LIFO dilarang standar akuntansi.
- **Konsekuensi**: frontend wajib decimal lib; `MoneyTypeTest` (tidak ada kolom FLOAT/DOUBLE, `SUM(items) == total`) masuk gate rilis. Mengganti metode costing setelah produksi = rebuild cost layer + re-post jurnal historis.
- **Sumber**: `02-architecture-critique.md` ADR-002, ADR-004, §5

---

## D-007 — Isolasi tenant & penamaan kolom

- **Status**: Accepted
- **Keputusan**: Satu database, shared schema. `tenant_id` di **setiap** tabel (bukan `store_id`), `branch_id` di tabel operasional. RLS aktif sejak migration pertama dengan **`FORCE ROW LEVEL SECURITY`**. Empat lapis: middleware tenant (urut sebelum route binding) → Eloquent global scope fail-closed → RLS → unique index komposit.
- **Alternatif ditolak**: schema-per-tenant (biaya migrasi × N), DB-per-tenant (biaya operasional × N), dan menunda tenant sampai Stage 3 (retrofit = backfill PK + policy di puluhan tabel berisi data produksi).
- **Konsekuensi**: `SET LOCAL app.tenant_id` per transaksi (bukan `SET` sesi) karena connection pool. `TenantIsolationTest` + `RlsBypassTest` wajib hijau sebelum fitur apa pun; route baru tanpa entri matriks isolasi = test gagal.
- **Sumber**: `02-architecture-critique.md` ADR-003 §8 · `03-security-critique.md` §7

---

## D-008 — Keamanan operasional uang: idempotency, state machine, audit

- **Status**: Accepted
- **Keputusan**:
  1. `idempotency_keys` dengan `UNIQUE(tenant_id, scope, key)` — enforcement di DB, bukan cek aplikasi. Klien mengirim key per aksi logis; duplikat mengembalikan hasil asli.
  2. Empat sumbu status terpisah: lifecycle transaksi (`draft/confirmed/completed`, `voided` hanya dari `draft`), pembayaran (`unpaid/partial/paid`), fulfillment (fisik/digital/jasa), reversal (`none/reversed`). Setelah `confirmed`, pembatalan = **reversal**, bukan void.
  3. `audit_logs` append-only: `REVOKE UPDATE, DELETE` + trigger `RAISE EXCEPTION` + hash chain + anchor harian ke object storage WORM di luar VPS.
  4. Lock stok: `SELECT ... FOR UPDATE` dengan urutan `product_id ASC`; `CHECK (qty_on_hand >= 0)` di level DB.
  5. `pending` pada transaksi digital bukan sukses dan bukan gagal. Hanya callback terverifikasi (signature raw-body + `UNIQUE(provider, event_id)`) yang boleh mengubah status.
- **Konsekuensi**: void/refund/diskon di atas threshold butuh approval berjenjang yang menghasilkan entri audit. Creator ≠ approver.
- **Sumber**: `02-architecture-critique.md` §6, §7, §11 · `03-security-critique.md` §3, §5, §8.6

---

## D-009 — RBAC: 4 role seed + separation of duties

- **Status**: Accepted (menggabungkan `01-product-critique.md` §2.1 dan `03-security-critique.md` §4)
- **Keputusan**: Skema mendukung 5 role; yang di-seed: **owner, manager, kasir, staff** (auditor ditunda). Izin disimpan sebagai `resource.action` di tabel `permissions` + `role_permissions`, di-scope ke `branch_id` melalui `user_role_assignments`. Approval berjenjang lewat `approval_rules` + `approval_requests`.
- **Wajib sejak hari pertama**: (a) `product.cost_price.view` terpisah dari `product.update.cost_price`; (b) aturan creator ≠ approver; (c) harga jual & harga modal tidak dikirim ke klien untuk peran tanpa izin (difilter di API, bukan disembunyikan CSS).
- **Alternatif ditolak**: 3 role datar — tidak bisa mencegah fraud kasir yang justru jadi alasan produk ini dibangun.
- **Sumber**: `03-security-critique.md` §4 · `01-product-critique.md` C-04 §2.1

---

## D-010 — Shift kasir, tutup buku harian, dan tanggal bisnis

- **Status**: Accepted
- **Keputusan**:
  1. `shift_closings` wajib menyimpan `cash_expected`, `cash_counted`, `variance`; shift tidak bisa ditutup tanpa rekonsiliasi, dan `variance != 0` wajib alasan + approval manager.
  2. End-of-day closing + `period_closes` (period lock): setelah periode ditutup, entri jurnal bertanggal dalam periode itu ditolak.
  3. **Tanggal bisnis (`business_date`) ≠ tanggal kalender.** Tenant punya jam cut-off tutup buku; transaksi setelah cut-off masuk tanggal bisnis berikutnya. Shift yang melewati tengah malam milik satu tanggal bisnis.
- **Konsekuensi**: laporan harian, EOD, dan atribusi shift memakai `business_date`, bukan `created_at`. Tanpa ini laporan harian salah hari secara sistematis.
- **Sumber**: `01-product-critique.md` C-05, C-06, G-01, G-02 · `03-security-critique.md` V-07 · `00-RINGKASAN-KRITIK.md` N-1

---

## D-011 — Pembulatan kembalian tunai dimodelkan eksplisit

- **Status**: Accepted
- **Keputusan**: Pembulatan kembalian tunai (ke Rp100 terdekat sebagai default, dapat diatur) dicatat sebagai **akun/baris tersendiri** (selisih pembulatan), bukan diserap diam-diam.
- **Alasan**: tanpa ini setiap tutup shift akan tampak "selisih kas", dan alarm fraud kehilangan makna karena penuh noise.
- **Sumber**: `00-RINGKASAN-KRITIK.md` N-2

---

## D-012 — SLA, durabilitas, dan backup

- **Status**: Accepted (mengalahkan KPI 99,5% + RPO ≤24 jam di `01-product-critique.md` §7)
- **Keputusan**:
  1. Target uptime diganti: **MTTR ≤ 30 menit pada jam operasional** (bukan 99,5% 24/7 yang tidak mencerminkan jam buka).
  2. **RPO 0 untuk transaksi terkonfirmasi** (`synchronous_commit=on` + WAL/PITR), bukan ≤24 jam.
  3. Backup 3-2-1, terenkripsi di sisi klien, kunci di luar VPS, Object Lock/WORM. **Restore drill bulanan wajib dengan RTO terukur** — backup dianggap tidak ada sampai drill pertama lulus.
- **Konsekuensi**: `backup & recovery testing` TIDAK boleh ditunda ke fase akhir seperti di roadmap visi (§9 Phase 7).
- **Sumber**: `04-ops-critique.md` §2 (S1 #1, S1 #2), §3.1, §4 · `00-RINGKASAN-KRITIK.md` K-2, K-4

---

## D-013 — Pajak, retensi, dan PDP

- **Status**: Accepted — **dengan satu verifikasi yang masih tertunda**
- **Keputusan**:
  1. Tarif pajak **disimpan per transaksi sebagai snapshot** (`tax_scheme`, `tax_rate`, `tax_base`, `tax_amount`, `dpp_ratio`). Dilarang menghitung ulang dari aturan hari ini.
  2. Status PKP per tenant; non-PKP dilarang mencetak "PPN" pada struk. KONTER OS **tidak** menerbitkan faktur pajak — hanya adapter ekspor ke Coretax/e-Faktur.
  3. Retensi catatan transaksi & audit: **10 tahun** (kewajiban dokumen pembukuan). Hak hapus UU PDP dipenuhi dengan **pseudonimisasi identitas pelanggan**, bukan menghapus catatan finansial.
  4. `consent_records` + mekanisme hak subjek data (akses/koreksi/hapus/tarik) dengan tenggat 3×24 jam.
- **⚠️ Verifikasi tertunda**: tarif PPN yang berlaku saat implementasi (sumber primer: PMK 131/2024 + PMK 11/2025 → nominal 12%, efektif 11% via DPP 11/12) dan kewajiban teknis UU PDP/PP pelaksana. **Wajib dicek ke DJP & JDIH sebelum modul pajak dikerjakan.**
- **Sumber**: `03-security-critique.md` §9 · `01-product-critique.md` §7 · `00-RINGKASAN-KRITIK.md` K-3, K-6

---

## D-014 — Navigasi (IA) 7 item + 1 utility

- **Status**: Accepted
- **Keputusan**: Nav final = Ringkasan · Kasir · Transaksi · Produk & Stok · Pelanggan · Keuangan · Laporan, plus **Pengaturan sebagai utility** (bukan item utama). Menggantikan 10 item di visi §7.
- **Alasan**: Products vs Inventory, Purchases vs Finance, Transactions vs Reports tumpang tindih. Satu entitas data, banyak tampilan.
- **Konsekuensi**: rute final `/dashboard`, `/pos`, `/transactions`, `/products`, `/customers`, `/finance`, `/reports`, `/settings`. Sidebar kasir hanya 4 item teratas; menu lain **disembunyikan**, bukan disabled.
- **Sumber**: `06-uiux-critique.md` §3

---

## D-015 — Struk: MVP share/PDF, ESC/POS ditunda

- **Status**: Accepted
- **Keputusan**: MVP = cetak lewat share/PDF + layout 58/80mm sudah ditentukan; aturan cetak ulang berjejak audit dari awal. Driver ESC/POS langsung ke printer thermal dan struk pajak masuk **Tier 2**, setelah status PKP diputuskan.
- **Sumber**: `01-product-critique.md` §4.2, G-22 · `06-uiux-critique.md` §11

---

## D-016 — Governance & definition of done

- **Status**: Accepted
- **Keputusan**:
  1. **Gate 1**: koding DILARANG dimulai sebelum `SPEC.md` + `DECISION_LOG.md` disetujui.
  2. Setiap AC wajib punya angka + cara verifikasi. AC tanpa angka tidak sah.
  3. DoD global: (a) AC Given/When/Then lolos; (b) happy path + ≥1 error path diuji nyata; (c) data termutasi diverifikasi lewat query/screenshot; (d) audit log tercatat bila menyentuh uang/stok; (e) 4 state UI ada; (f) review independen (bukan self-review) lulus; (g) ADR diperbarui bila ada keputusan.
  4. Change control: usul fitur → `@product-manager` nilai dampak → SPEC v2 → approval sebelum koding.
  5. Klaim pasar/regulasi/harga tanpa URL = klaim kosong.
- **Sumber**: `01-product-critique.md` C-11 §2.3 · `00-RINGKASAN-KRITIK.md` §7

---

## D-017 — Versi PostgreSQL: pin ke 18

- **Status**: Accepted (2026-11-25, Orchestrator — menyelesaikan KI-02)
- **Konteks**: `database-design.md` memakai `uuidv7()` native (baru ada di PG18), sementara catatan ops menyebut container `postgres:17`. Dua dokumen tidak boleh bertentangan saat DDL dibekukan.
- **Keputusan**: pin **`postgres:18`** (image resmi) di `docker-compose.yml`, CI, dan target produksi. Dilarang memakai tag mengambang.
- **Bukti**: `docker manifest inspect postgres:18` berhasil resolve (OCI index, `linux/amd64` terdaftar) pada 2026-11-25. Ketersediaan image **terverifikasi**; ketersediaan fungsi `uuidv7()` **belum diuji runtime** — diuji di Gate 2 sebagai bagian `verify.ps1`.
- **Konsekuensi**: host produksi wajib PG18. Bila ternyata tidak bisa (mis. penyedia kelola versi lain), strategi ID harus diganti ke ekstensi `pg_uuidv7` atau generator aplikasi — dan keputusan ini harus di-*supersede*, bukan diam-diam diubah.
- **Catatan lingkungan**: Docker daemon lokal sedang **tidak berjalan** saat verifikasi. Ini item preflight Gate 2, bukan kegagalan.

---

## D-018 — Tanpa connection pooler di topologi awal

- **Status**: Accepted (2026-11-25, Orchestrator — menyelesaikan KI-03)
- **Konteks**: RLS bergantung pada `SET LOCAL app.tenant_id` per transaksi. Koneksi pooled bisa membocorkan tenant context antar request bila mode pooler salah. Audit keamanan menandai ini risiko kebocoran data antar tenant.
- **Keputusan**: topologi awal (Tier A2, 1 VPS, 1 konter) **tanpa PgBouncer**. Laravel terhubung langsung ke PostgreSQL via jaringan Docker internal. Tenant context tetap di-set dengan `SET LOCAL` di dalam transaksi sebagai kebiasaan wajib — supaya aman kalau pooler ditambahkan nanti.
- **Alternatif ditolak**: memasang pooler "untuk berjaga-jaga" → menambah permukaan konfigurasi yang salah satunya bisa membocorkan data, tanpa beban yang perlu dipecahkan pada skala 1 konter.
- **Konsekuensi**: bila jumlah koneksi jadi masalah (multi-tenant), tambahkan PgBouncer **transaction mode** dan buktikan dengan `RlsBypassTest` pada konfigurasi pooler nyata sebelum dipakai produksi.
- **Sumber**: `03-security-critique.md` §7.2 lapis 3 · `database-design.md` §F

---

## D-019 — Sumber tunggal parameter angka & rekonsiliasi ambang antar dokumen

- **Status**: Accepted (2026-11-25, Orchestrator)
- **Konteks**: Tiga dokumen kanonik ditulis paralel oleh lane berbeda dan menghasilkan ambang angka yang tidak sama. Kalau dibiarkan, implementer akan memilih satu secara acak dan gate `PermissionMatrixTest` / `ApprovalBypassTest` tidak sinkron dengan SPEC.
- **Keputusan**:
  1. **Sumber tunggal parameter operasional = `docs/01_PRODUCT/spec.md` §6.16** (cut-off, pembulatan, window, idle, batas keras).
  2. **Sumber tunggal aturan approval = `docs/02_SYSTEM_DESIGN/permissions.md` §D**, dan angka di dalamnya **wajib sama** dengan SPEC §6.16.
  3. Nilai yang direkonsiliasi (mengikat):
     - **Cut-off tutup buku = 03:00 WIB** (menggantikan default 23:00 di `database-design.md`; `[ASUMSI A-7]`, dikonfirmasi ke konter pilot).
     - **Reversal**: tanpa approval bila ≤ Rp50.000 **dan** ≤ 15 menit setelah transaksi; manager > Rp50.000; owner > Rp500.000 / di luar window / shift sudah ditutup. **Batas keras 7 hari bisnis** — setelah itu reversal tidak diizinkan sistem sama sekali.
     - **Diskon**: kasir ≤ 5% (≤ Rp20.000) · manager ≤ 15% (≤ Rp200.000) · owner sampai **batas keras 30%**. Tidak ada role yang boleh melewati 30% (mengalahkan "owner tanpa batas" di `permissions.md` versi awal).
     - **Selisih kas**: alasan wajib sejak selisih Rp1; approval **manager > Rp10.000**; approval **owner > Rp100.000**; approver ≠ kasir penutup.
  4. Perubahan angka apa pun wajib mengubah **kedua** dokumen dalam satu perubahan + memperbarui entri ini. Angka yang berbeda antara SPEC dan `permissions.md` dianggap **defect**, bukan preferensi.
- **Konsekuensi**: `PermissionMatrixTest` + `ApprovalBypassTest` membaca ambang dari satu konfigurasi/seeder yang diturunkan dari tabel ini, bukan dari nilai yang ditulis ulang di kode.
- **Semua angka di atas berstatus `[ASUMSI A-4]`** sampai pilot selesai; revisi wajib lewat DECISION_LOG.

---

## Asumsi terbuka (belum fakta — dilarang dipakai sebagai dasar klaim)

| # | Asumsi | Cara ditutup |
|---|---|---|
| A-1 | Owner mau input data harian | Pilot 14 hari (D-004) |
| A-2 | Profit akurat adalah alasan membayar | Pilot + WTP setelah pilot |
| A-3 | Kasir bisa pakai tanpa pelatihan | Task test prototipe (5 partisipan) |
| A-4 | Angka target NFR (p95, RPO/RTO, threshold selisih kas) | Ukur saat pilot, revisi di DECISION_LOG |
| A-5 | Reach RICE & estimate dev-week | Data pilot |
| A-6 | Tarif PPN berlaku & kewajiban PDP teknis | Verifikasi DJP + JDIH (D-013) |
| A-7 | Jam operasional 08:00–21:00 & cut-off tutup buku | Konfirmasi ke konter pilot |
| A-8 | Pasar: 321k–642k konter (estimasi 0,5–1% UMKM) | Riset sensus; jangan dikutip sebagai fakta |
| A-9 | Churn 5–8%/bulan | Setelah ada pelanggan berbayar |
