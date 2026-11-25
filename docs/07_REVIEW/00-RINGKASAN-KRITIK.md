# 00 — RINGKASAN KRITIK & REKONSILIASI (KONTER OS)

> Disusun: Orchestrator · 2026-11-25 · Enam lane selesai.
> Sumber: `docs/00_DISCOVERY/vision-input.md` (input mentah owner)
> Artefak lane: `01-product-critique.md` · `02-architecture-critique.md` · `03-security-critique.md` · `04-ops-critique.md` · `05-business-gtm-critique.md` · `06-uiux-critique.md`
> Dokumen ini = rekonsiliasi. Kalau ada konflik antara dokumen ini dan artefak lane, **yang mengikat adalah keputusan owner** (lihat §4).

---

## 1. Skor agregat

| Lane | Skor | Satu kalimat vonis |
|---|---|---|
| Produk (@product-manager) | 5/10 | Visi & pemetaan domain kuat; sebagai PRD gagal (MVP = 11 modul, AC tak falsifiable, tanpa shift/EOD/ledger/NFR). |
| Arsitektur & data (@oracle) | 4/10 | Model keuangan cacat fundamental (single-entry); tanpa cost layer HPP drift; belum siap multi-tenant. |
| Keamanan (@security-reviewer) | 5/10 | Sadar insider risk, tapi RBAC/audit/isolasi masih kata benda tanpa isi. |
| Ops (@devops) | 3/10 | Masalahnya bukan uptime — durabilitas & restore yang belum pernah diuji. |
| Bisnis (@growth-engineer) | 3/10 | Pasar padat & sensitif harga; dokumen ini lebih mirip rencana portfolio daripada rencana bisnis. |
| UI/UX (@designer) | 4/10 | Arsitektur jaringan senior, lapisan UI/UX masih 0 persen — dan itu yang dilihat kasir 8 jam sehari. |

**Rata-rata: 4,0/10.** Angka ini bukan vonis mati; ini posisi normal untuk dokumen visi. Yang menentukan adalah apa yang dilakukan pada 8 temuan lintas-lane di §2.

---

## 2. Temuan lintas-lane (paling kuat — ditemukan independen oleh ≥2 lane)

Temuan yang muncul sendiri di dua lane atau lebih bukan opini satu spesialis. Ini prioritas nol.

| # | Temuan | Lane yang menemukannya | Kenapa ini prioritas nol |
|---|---|---|---|
| A | **"MVP" Tier 1 = 11 modul = v1 utuh.** Roadmap 12–16 minggu untuk 1 dev + AI tidak realistis | produk (C-01, C-09), ops (temuan 12–13), arsitektur (R10) | Tidak ada validasi sebelum capek; 6 dari 11 P0 bahkan tidak ada di Tier 1 |
| B | **Shift kasir + tutup buku harian (EOD) + period lock tidak ada sama sekali** | produk (C-05, C-06, G-01, G-02), keamanan (V-07 `shift_closings`), arsitektur (`period_closes`), ops (job tutup buku), desain (state tutup shift) | Tanpa ini klaim nilai utama ("kas bisa dipertanggungjawabkan") bohong. Selisih kas tidak bisa diatribusi ke siapa |
| C | **Ledger keuangan tidak formal; `financial_entries` single-entry** | produk (C-07, G-09 equity/loan/draw), arsitektur (R1, ADR-001), keamanan (cash ledger) | Saldo kas, piutang, laba tidak akan pernah menutup. Tutup buku mustahil |
| D | **Isolasi tenant harus ada sejak migration pertama** | produk (§15.3 `store_id` tiap baris), arsitektur (R2, ADR-003), keamanan (§7 empat lapis) | Retrofit setelah ada data produksi = backfill PK + policy di puluhan tabel, berisiko data loss |
| E | **Audit trail harus append-only & tamper-evident, bukan tabel biasa** | produk (G-13), keamanan (§5 hash chain + anchor eksternal), ops (S1 #3) | Tanpa ini semua bukti fraud hilang, dan admin bisa mengedit sejarah |
| F | **Backup tanpa restore drill = ilusi** | produk (G-12), ops (S1 #2, roadmap menaruh recovery test di minggu 12–13), keamanan (lampiran) | Melanggar aturan vision sendiri (§11 "backup bisa dipulihkan, bukan hanya berhasil dibuat") |
| G | **Produk digital (pulsa) terlalu tipis: tanpa saldo supplier, tanpa master harga per tier, tanpa rekonsiliasi status** | produk (C-14, G-05, G-06, G-07), arsitektur (§5 HPP digital, §6c state machine, §7c callback), keamanan (V-03, V-09) | Modal konter ada di saldo supplier. Tanpa ini, profit digital salah dan potensi fraud markup terbuka |
| H | **Uang tidak boleh float; harga wajib snapshot per transaksi** | produk (§8 keputusan tambahan), arsitektur (R3, R4, ADR-002), keamanan (`MoneyTypeTest`), desain (aturan Rupiah tabular-nums) | Salah sekali di tipe data = off-by-one-sen permanen di seluruh laporan |
| I | **Idempotency & state machine: `pending` bukan sukses, bukan gagal** | produk (AC Phase 6), arsitektur (§7b `idempotency_keys` UNIQUE), keamanan (V-09) | Double-click & retry = stok ganda, transaksi ganda, uang tidak cocok |
| J | **RBAC 3 role + tanpa separation of duties = kosmetik** | produk (C-04, §2.1 SoD), keamanan (§4 matriks 37 aksi) | Fraud kasir adalah tujuan produk ini diselesaikan, bukan efek samping |
| K | **Import data lama + saldo awal = syarat adopsi, bukan fitur tambahan** | produk (G-08), ops (§8 cut-over & verifikasi saldo awal) | Konter existing punya stok & piutang berjalan. Tanpa import, mereka tidak bisa pindah |
| L | **IA 10 menu tumpang tindih** (Produk vs Stok, Pembelian vs Keuangan, Transaksi vs Laporan) | desain (§3), produk (pemetaan modul) | Satu entitas data, banyak tampilan — bukan satu menu per tabel database |
| M | **PWA yang men-cache data keuangan = kebocoran antar kasir di PC bergantian** | keamanan (§8.10), desain (state offline/partial), arsitektur (ADR-006) | PC kasir dipakai bergantian; cache = data kasir sebelumnya terlihat kasir berikutnya |

**Konvergensi yang menguatkan (dua lane menghitung arah pasar secara terpisah):**
- Produk (§8 §15.1) merekomendasikan **konter HP kecil 1–2 pegawai: aksesoris + pulsa + servis ringan**.
- Bisnis (§7.1) menskoring **konter device + aksesoris + servis ≥1 pegawai = 25/30**, mengalahkan konter pulsa murni (20/30) — karena margin pulsa hanya 1–2%, tidak cukup membayar langganan.
- Dua lane, dua metode, satu kesimpulan. Ini sinyal paling kuat di seluruh review.

---

## 3. Kontradiksi antar-lane + resolusi

Ini bagian yang tidak muncul kalau lane dijalankan sekuensial. Enam kontradiksi nyata:

### K-1. Tipe data uang — integer rupiah vs `numeric`

- Produk (§8): "simpan uang sebagai integer rupiah (hindari float)".
- Arsitektur (ADR-002): `numeric(19,2)` uang, `numeric(19,4)` unit cost, `numeric(18,3)` qty; uang lintas API = **string**.

**Resolusi (Orchestrator): pakai ADR-002 arsitektur, tolak formulasi "integer rupiah".**
Alasan konkret: **unit cost rata-rata bergerak tidak bulat.** Produk dibeli 7 unit Rp1.500.000 → unit cost Rp214.285,714. Kalau unit cost dipaksa integer, HPP error terakumulasi dan penjualan parsial tidak bisa dialokasikan. Integer minor unit tetap benar secara prinsip, tapi butuh skala ×10⁴ di semua kolom biaya, bukan "integer rupiah" polos — lebih mahal dirawat, tidak lebih aman.
**Yang tetap berlaku dari produk:** tidak boleh float di mana pun, uang lintas-wire sebagai string, dan JS tidak boleh parse nominal jadi `Number` tanpa decimal lib.

### K-2. RPO — ≤24 jam (target ≤1 jam) vs 0

- Produk (§7): RPO ≤24 jam, target ketat ≤1 jam.
- Ops (§4): **RPO 0 untuk transaksi terkonfirmasi** (WAL/PITR + `synchronous_commit=on`); janji uptime diganti **MTTR ≤30 menit di jam buka**.

**Resolusi: pakai ops.** Konter bisa kehilangan satu hari penjualan tanpa kemampuan merekonstruksi = bisnis tidak bisa diaudit. Angka "≤24 jam" tidak boleh ada di dokumen mana pun sebagai janji.

### K-3. Retensi data — ≥5 tahun vs 10 tahun

- Produk (§7): ≥5 tahun `[PERLU RISET]`.
- Keamanan (§9.2): **UU KUP Pasal 28 ayat (11) = 10 tahun** untuk buku/catatan/dokumen dasar pembukuan; bertabrakan dengan hak hapus UU PDP → **pseudonimisasi identitas, bukan hapus catatan finansial**.

**Resolusi: 10 tahun untuk catatan transaksi & bukti; identitas pelanggan dianonimkan** bila subjek data meminta dan tidak ada kewajiban retensi lain. Konflik retensi ini harus diputuskan eksplisit di `DECISION_LOG.md`, bukan diserahkan ke implementer.

### K-4. KPI ketersediaan — 99,5% vs MTTR

- Produk (§2.2) tetap memakai 99,5% bulanan + uptime monitor.
- Ops (§2 #8, §3.1): 99,5% **mungkin** di 1 VPS untuk bulan normal, tapi **target yang salah** — satu insiden penyedia 2 jam + restore 2 jam menjebol anggaran tanpa terlihat di angka bulanan. Ganti: **MTTR ≤30 menit di jam buka + RPO 0**.

**Resolusi: pakai ops.** KPI yang diukur 24/7 padahal konter buka 08:00–21:00 adalah vanity.

### K-5. Jumlah role — 3 vs 5

- Produk (§2.1): owner, kasir, staff + approval.
- Keamanan (§4): owner, **manager**, kasir, staff, **auditor**.

**Resolusi: skema mendukung 5 role (tabel `permissions` + `role_permissions` + scope cabang), seed 4: owner, manager, kasir, staff; auditor ditunda.** Untuk pilot 1 konter, role `manager` bisa dipegang owner. Yang tidak boleh ditunda: **pemisahan `product.cost_price.view` dari `product.update.cost_price`** dan **aturan creator ≠ approver**.

### K-6. Pajak — 11% (blog) vs `[PERLU RISET]` vs 12% nominal

- Bisnis (§6): PPN "11% efektif" dari sumber blog.
- Produk (§7): `[PERLU RISET]`, jangan tulis tarif tanpa verifikasi.
- Keamanan (§9.3): **nominal 12%, tarif efektif 11% untuk non-mewah via DPP nilai lain 11/12** (PMK 131/2024 + PMK 11/2025); PKP bila peredaran bruto > Rp4,8 M/tahun.

**Resolusi: pakai keamanan (sumber primer), dan tetap wajib diverifikasi ke DJP sebelum implementasi.** Konsekuensi desain yang mengikat sekarang: `tax_scheme`, `tax_rate`, `tax_base`, `tax_amount`, `dpp_ratio` **disimpan per transaksi sebagai snapshot**; status PKP per tenant; KONTER OS **tidak** menerbitkan faktur pajak, hanya adapter ekspor.

---

## 4. Keputusan yang harus dikunci owner sebelum satu baris kode (Gate 1)

Tiap baris punya rekomendasi tegas dan konsekuensi bila salah. Sumber: produk §8, arsitektur §3, keamanan §11, ops §3, bisnis §6–§7, desain §3.

| ID | Keputusan | Rekomendasi | Konsekuensi bila salah |
|---|---|---|---|
| D1 | Target konter | Konter HP kecil 1–2 pegawai: aksesoris + pulsa/paket data + servis ringan. Bukan "semua jenis konter" | Terlalu luas → POS generik, scope meledak. Terlalu sempit (pulsa saja) → bersaing dengan app H2H gratis, WTP rendah |
| D2 | Platform | Web responsive-first + PWA installable. **Tanpa offline-first di MVP** | Offline-first lebih awal → konflik sinkronisasi, 2–3× kompleksitas, MVP mundur berbulan-bulan |
| D3 | Pengguna awal | 1 konter nyata (pilot), **single-tenant secara logis** tapi kolom `tenant_id` + `branch_id` + RLS aktif sejak migration 1 | SaaS-first → waktu habis di billing/isolasi sebelum ada PMF. Single-tenant hardcoded → rewrite skema mahal |
| D4 | Koneksi | Online-first. Tulis = online only; baca = cache; semua tulis retry idempoten | Koneksi pilot sering putus → POS macet → offline write jadi wajib dalam 3 bulan (batas keputusan eksplisit) |
| D5 | Tujuan project | **Satu** tujuan utama: produk nyata dipakai 1 konter (dogfood), arsitektur siap-SaaS. Portfolio/SaaS = intent sekunder, bukan driver keputusan | Portfolio-only → fitur dibuat untuk tampilan, tanpa feedback; SaaS-first → bangun billing sebelum nilai terbukti |
| D6 | Kebutuhan khusus MVP | (1) multi-user 1 device + PIN, (2) import Excel produk/pelanggan/piutang + saldo awal, (3) struk share/PDF, (4) spec layout struk 58/80mm siap, (5) barcode sebagai input keyboard (scan wedge) | Tanpa import → konter existing tidak bisa pindah. Tanpa printer/share → kasir kembali manual |
| D7 | Model keuangan | Double-entry (`journal_entries` + `journal_lines`) + COA + akun equity/loan/draw owner + period lock | Single-entry → tidak ada trial balance, tutup buku mustahil, audit pajak gagal |
| D8 | Metode biaya | MAC (rata-rata bergerak) untuk aksesoris, specific identification per IMEI untuk device | Salah pilih lalu ganti setelah produksi = rebuild cost layer + re-post jurnal historis |
| D9 | IA navigasi | 7 item utama + 1 utility (desain §3.2), bukan 10 item vision §7 | Rute berubah setelah PRD & kode jadi = kerja ulang; sekarang gratis |
| D10 | Tipe uang | `numeric(19,2)` uang, `numeric(19,4)` unit cost, `numeric(18,3)` qty, wire = string | Lihat K-1 |
| D11 | Model tenant | `tenant_id` (bukan `store_id`) di setiap tabel + `branch_id` di tabel operasional + RLS **FORCE** | Penamaan campur = kebingungan permanen; RLS tanpa FORCE = owner tabel tetap tembus |
| D12 | Role & SoD | 4 role seed (owner/manager/kasir/staff) + matriks izin + approval berjenjang + creator ≠ approver | Tanpa SoD, audit trail ada tapi tidak mencegah apa pun |
| D13 | SLA & durabilitas | MTTR ≤30 menit di jam buka; RPO 0 transaksi terkonfirmasi; restore drill bulanan dengan RTO terukur | Lihat K-2 dan K-4 |
| D14 | Retensi & PDP | 10 tahun catatan transaksi; pseudonimisasi identitas pelanggan; consent_records + mekanisme hak subjek data | Konflik hukum: denda UU PDP s.d. 2% pendapatan, atau sengketa pajak |
| D15 | Struk & pajak | MVP: share/PDF + layout 58/80mm siap. ESC/POS driver & struk pajak = Tier 2, setelah status PKP diputuskan | Membangun ESC/POS lebih awal = waktu habis di driver hardware |

---

## 5. Yang belum dicakup siapa pun (gap review, bukan gap dokumen owner)

Jujur: enam lane tidak menutup seluruh permukaan. Ini yang gua temukan belum ada di artefak mana pun dan harus masuk SPEC.

| # | Gap | Kenapa penting | Siapa yang harus menangani |
|---|---|---|---|
| N-1 | **Definisi "tanggal bisnis" (business date) + cut-off jam tutup buku** | Konter buka sampai 22:00; transaksi 23:30 masuk hari yang mana? Shift yang melewati tengah malam milik tanggal bisnis mana? Tanpa ini, EOD & laporan harian salah hari secara sistematis | oracle (desain) + product-manager (aturan bisnis) |
| N-2 | **Pembulatan kembalian tunai (ke Rp100/Rp500)** | Praktik nyata konter: kembalian dibulatkan. Ini **sumber selisih kas yang sah** — kalau tidak dimodelkan sebagai akun sendiri (selisih pembulatan), setiap tutup shift akan tampak "selisih" dan alarm fraud jadi noise | product-manager + oracle |
| N-3 | **Nomor dokumen: invoice/struk per tenant + cabang + periode, tanpa lompatan** | Audit pajak mempertanyakan nomor yang bolong. Aturan penomoran & larangan reuse belum ada di lane mana pun | oracle |
| N-4 | **Penerimaan barang parsial / backorder (PO sebagian datang)** | Realita supplier: kiriman datang 2 kali. Kalau tidak dimodelkan, utang supplier & stok jadi salah | product-manager + oracle |
| N-5 | **Sengketa dengan provider pulsa: siapa menanggung kerugian pulsa gagal padahal saldo terpotong** | Ini kejadian rutin. Butuh aturan, bukti (payload callback tersimpan), dan akun kerugian | product-manager + security-reviewer |
| N-6 | **Kas kecil / petty cash + float awal shift sebagai akun terpisah** | Uang laci bukan uang kas besar. Kalau dicampur, rekonsiliasi selalu selisih | oracle |
| N-7 | **Matriks perangkat keras yang didukung** (printer thermal merek apa, scanner sebagai keyboard wedge, layar minimum) | Tanpa daftar ini, tim support akan menghabiskan hari-hari pertama pilot menebak. Design sudah spec layout struk, ops belum daftar hardware | devops + designer |
| N-8 | **Dedup pelanggan & kunci identitas** (nomor HP dipakai bersama keluarga) | Kalau nomor HP jadi kunci unik, satu keluarga tidak bisa punya 2 pelanggan; piutang menempel ke orang yang salah | product-manager |
| N-9 | **Dukungan & SLA pelanggan (siapa menjawab jam 20:00 saat kasir macet)** | Owner tunggal sedang melayani pembeli, dia juga yang harus jaga server. Belum ada model dukungan maupun batas kewajiban | ops + bisnis |
| N-10 | **Rencana ekspor data penuh saat konter berhenti (data ownership & exit)** | Kepercayaan untuk pindah sistem. Produk menyebut klausul, tapi belum ada format ekspor & uji "data bisa dibawa pergi" | product-manager + oracle |

---

## 6. Urutan eksekusi yang disetujui lintas-lane

Digabung dari produk §10 (10 langkah) + arsitektur §11 + ops §11 + keamanan §11, dengan dependency yang benar:

**Gate 1 — Kontrak (1–2 minggu). Dilarang koding sebelum selesai.**
1. Kunci D1–D15 → `DECISION_LOG.md` (ADR + konsekuensi).
2. Jalankan E-1 (concierge uji 3 konter) + 5 wawancara Mom-Test → bukti pain & komitmen pilot.
3. Jalankan E-3 (task test prototipe: jual 3 barang → catat pulsa → tutup shift, 5 partisipan).
4. Tulis `SPEC.md` v1: user story P0 + AC Given/When/Then + traceability 100%.
5. Tulis permission matrix + SoD + state machine shift/EOD (produk §2.1 + keamanan §4).
6. Tulis desain ledger + COA + period lock (arsitektur ADR-001 + produk C-07).

**Gate 2 — Fondasi (2–3 minggu).**
7. Skema + migrasi dengan `tenant_id`/`branch_id`/RLS FORCE sejak awal + `journal_lines` + `stock_movements` + `audit_logs` append-only.
8. Harness invariant INV-1..INV-10 (arsitektur §10) + security gate (keamanan §10) masuk CI **sebelum** fitur keuangan.
9. CI minimal sejak commit pertama (<10 menit): lint, typecheck, Pest, build, secret scan (ops §5.1).
10. Backup + PITR + **restore drill pertama** dengan RTO terukur (ops §4.4). Jangan tunda ke akhir.

**Gate 3 — Vertical slice core loop (2–3 minggu).**
11. Auth + katalog + POS + stok + ledger + struk, atomik dalam satu transaksi DB + idempotency.
12. Shift + EOD + rekonsiliasi kas; laporan harian; import Excel + saldo awal.
13. Pilot 14 hari di 1 konter nyata dengan exit gate terukur (produk §4.3).

---

## 7. Aturan yang mengikat semua lane berikutnya

Diturunkan dari temuan; ini bukan nasihat, ini kontrak.

1. **Dilarang float untuk uang.** Wire format string. `MoneyTypeTest` lulus.
2. **Dilarang `UPDATE`/`DELETE` pada catatan finansial & audit.** Koreksi = baris reversal baru.
3. **Setiap aksi yang menyentuh uang/stok wajib punya baris audit** (actor, waktu, before/after, alasan bila void/diskon/adjust).
4. **Setiap endpoint memvalidasi tenant + role + aksi (Policy)**, bukan hanya "authenticated".
5. **Setiap fitur baru wajib lulus `TenantIsolationTest`** dan terdaftar di matriks route; route baru tanpa entri matriks = test gagal.
6. **Setiap AC wajib punya angka + cara verifikasi.** AC tanpa angka tidak sah.
7. **Backup dianggap tidak ada sampai restore drill pertamanya lulus.**
8. **Setiap angka pasar/regulasi/harga wajib ber-URL, atau ditandai `[PERLU RISET]`.** Larangan mengarang.
9. **Kolom sensitif (harga modal, margin, profit) tidak dikirim ke klien** untuk peran tanpa izin — difilter di API, bukan disembunyikan CSS.
10. **Data keuangan dilarang masuk cache service worker.** Logout wajib purge cache + IndexedDB.
