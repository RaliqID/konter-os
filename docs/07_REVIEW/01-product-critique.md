# 01 — Product Critique (KONTER OS)

> Reviewer: Product Manager (adversarial review)
> Sumber yang dikritik: `docs/00_DISCOVERY/vision-input.md` (368 baris, 2026-11-25)
> Tujuan: menilai apakah dokumen ini layak dijadikan PRD/kontrak kerja. Bukan pujian.
> Aturan bukti: setiap temuan merujuk section/baris `vision-input.md`. Setiap klaim eksternal (pasar/regulasi/kompetitor) yang butuh data luar ditandai **[PERLU RISET]** dengan URL. Tidak ada angka pasar/kompetitor yang dikarang.
> Angka yang tidak bisa diverifikasi dari dokumen ditandai *(asumsi)*.

---

## 1. Verdict ringkas

**Skor: 5/10.**

1. Dokumen ini kuat sebagai **visi dan pemetaan domain**: tesis "omzet bukan keuntungan" (§2 baris 42–44), workflow A–C (§6), serta kesadaran idempotency dan transaksi atomik (§5 baris 90, §11) menunjukkan pemahaman operasional konter yang jarang ada di dokumen awal.
2. Namun sebagai **PRD ia gagal di empat titik penentu**: "MVP" Tier 1 berisi 11 modul (§10 baris 256–257), acceptance criteria tiap fase tidak falsifiable (§9 baris 239–248), tidak ada metode prioritisasi (§10 hanya tier), dan peran hanya 3 baris tanpa pemisahan tugas (§3 baris 48–54).
3. Yang paling fatal secara operasional: **tidak ada model shift kasir, tutup buku harian, ledger keuangan formal, maupun NFR** — padahal itu isi klaim nilai utama "kas bisa dipertanggungjawabkan" (§15 baris 368). Tanpa shift + ledger, sistem mencatat penjualan tetapi tidak bisa mempertanggungjawabkan uang.
4. **Roadmap 12–16 minggu untuk 1 developer + AI agent tidak realistis** untuk 8 modul + finance/BI + security audit; fase 2, 4, 5, dan 7 adalah kandidat melar terbesar (§9 baris 241–246).
5. Enam keputusan strategis §15 masih terbuka, jadi dokumen ini **belum boleh menjadi basis desain atau koding**; nilai tertingginya saat ini adalah daftar masalah — bukan kontrak.

**Catatan JTBD (skill jobs-to-be-done).** Job saat ini dirumuskan product-first ("sistem manajemen konter"). Reframe yang benar (tanpa menyebut produk):
"Ketika toko tutup dan saya tidak tahu untung hari ini dan kenapa uang di laci tidak cocok, saya ingin tahu angka pastinya per penjualan dan per orang yang pegang kas, supaya saya bisa mempercayai bisnis ini dan mengambil keputusan tanpa menebak."
Kompetisi non-obvious bukan cuma POS lain, tetapi: buku tulis manual, WhatsApp ke supplier pulsa, screenshot mutasi bank, ingatan, dan **non-consumption** (membiarkan tidak terukur). Dokumen belum memetakan keempat forces (Push/Pull/Anxiety/Habit) maupun competitor non-obvious — §2 hanya product-first.

Skor diagnostic (skill): JTBD statement ada (baris ini), tetapi forces belum dipetakan, kompetitor non-obvious belum dipetakan, emotional/social dimension belum ada. **JTBD score dokumen: 3/10.**

---

## 2. Temuan Kritis

Severity: **BLOCKER** = project gagal/tidak layak jalan tanpa diselesaikan. **MAJOR** = bisa jalan tapi berisiko mahal. **MINOR** = kualitas.

| ID | Severity | Temuan | Bukti (section/baris) | Dampak | Perbaikan konkret |
|---|---|---|---|---|---|
| C-01 | BLOCKER | "MVP" Tier 1 = 11 modul penuh. Itu v1 utuh (bahkan lebih), bukan MVP. | §10 baris 256–257 | MVP jadi 12–16 minggu; tidak ada validasi sebelum capek; waste besar (skill lean-startup: MVP = max validated learning, least effort). | Redefinisi MVP jadi vertical slice "core loop 1 hari kerja" (§4). Batasi MVP ke fitur yang diperlukan untuk 1 konter jalan 14 hari + rekonsiliasi kas Rp0. |
| C-02 | BLOCKER | AC tiap fase tidak terukur. Contoh AC Phase 1: "tidak ada workflow kritis yang belum didefinisikan" — tidak falsifiable (tak ada cara membuktikan "belum didefinisikan"). | §9 baris 239–248 | Gate review subjektif; "selesai" ditentukan perasaan, bukan bukti; fase berikutnya dibangun di atas lubang. | Ganti semua AC jadi Given/When/Then atau metrik numerik + cara verifikasi (§5). |
| C-03 | BLOCKER | Tidak ada metode prioritisasi (RICE/WSJF/Kano). Hanya 3 tier kualitatif. | §10 baris 256–265 | Semua fitur "penting"; tidak ada dasar memangkas saat waktu habis; scope creep tak terhindarkan. | Terapkan RICE 26 fitur dengan dependency override (§6). |
| C-04 | BLOCKER | Peran hanya 3 baris; tidak ada separation of duties, otoritas void/refund, approval diskon, edit harga modal, akses lintas cabang. | §3 baris 48–54 | Ini sumber utama kebocoran (fraud kasir) yang justru jadi tujuan produk. RBAC tanpa SoD = kosmetik. | Permission matrix penuh + aturan SoD (creator ≠ approver) (§8.1, finding fix di bawah). |
| C-05 | BLOCKER | Tidak ada model shift kasir (buka/tutup laci, opening float, selisih kas per shift) walau tabel `shifts` dan "rekonsiliasi kas" sudah disinggung. | §8 baris 215; §4 modul 05 baris 68; §6 workflow C baris 144 | Selisih kas tidak bisa di-atribusi ke kasir/shift mana; tujuan "kas bisa dipertanggungjawabkan" gagal. | Modelkan state machine shift + cash drawer + expected vs counted (§3 tabel, §4). |
| C-06 | BLOCKER | Tidak ada tutup buku harian / period lock / end-of-day closing. | tidak ada di seluruh dokumen | Tidak bisa "menutup hari"; data lama bisa diubah; laporan tidak bisa dibekukan/audit. | EOD closing + period lock + tunjukkan selisih rekonsiliasi (§3, §4, §5). |
| C-07 | BLOCKER | Model keuangan tidak formal: sebut "ledger" (§6 baris 138) tapi tidak ada chart of accounts, double-entry, equity owner vs pinjaman pribadi, prive/draw. | §5 baris 68; §6 baris 130–148; DB §8 baris 220 | Profit salah; setoran/kredit pribadi owner mengacaukan P&L; tidak bisa diaudit. | Definisikan ledger + COA + equity/loan/draw + period lock (AC Phase 5, §5). |
| C-08 | BLOCKER | §15 (6 keputusan strategis) terbuka, tapi dokumen sudah mengunci stack & arah SaaS. Kontradiksi: keputusan diambil tapi tidak dicatat sebagai keputusan. | §15 baris 357–366 vs §8 baris 179–208, §14 baris 349–351 | Gate 1 tidak lolos; arsitektur dibangun di atas asumsi; rework saat keputusan berubah. | Putuskan 6 pertanyaan dengan rekomendasi tegas + konsekuensi (§8). Catat di `DECISION_LOG.md`. |
| C-09 | MAJOR | Roadmap tidak realistis untuk 1 dev + AI: Phase 2 (desain system + 8 modul UI + prototype) 2 minggu; Phase 4 (7 modul inti) 3 minggu; Phase 5 (finance/BI) 2 minggu; Phase 7 (QA+security+perf+backup test) 2 minggu. | §9 baris 241–246 | Melar berantai; launch mundur; kualitas terpotong di fase akhir. | Re-baseline: MVP-first, tiap fase punya buffer 30%, security masuk Phase 4 (bukan akhir) (§5, §10). |
| C-10 | MAJOR | KPI §12 tanpa baseline, tanpa cara ukur, tanpa owner; sebagian bukan KPI ("Rekonsiliasi keuangan: Bisa ditelusuri sepenuhnya"). | §12 baris 310–321 | Tidak bisa tahu sukses/gagal; vanity. | KPI terukur dengan baseline/target/method/owner/frekuensi (fix di bawah). |
| C-11 | MAJOR | Tidak ada Definition of Done per modul, change control, ADR, risk register, stakeholder & decision owner. | §13 baris 325–342 (daftar dokumen, bukan governance) | Perubahan scope tak terkendali; keputusan hilang; risiko tak dikelola. | Governance artifacts (fix di bawah). |
| C-12 | MAJOR | NFR hampir tidak ada: performance per endpoint, concurrency, RPO/RTO, auditability, i18n/locale, batas device (PC kasir vs HP owner), print. | §8 baris 210–233 (hanya prinsip DB); §12 baris 319 hanya availability 99,5% | Sistem bisa benar secara fungsi tapi lambat/tak aman/tak bisa dipulihkan. | Tulis NFR lengkap dengan angka + cara verifikasi (§7). |
| C-13 | MAJOR | Fitur operasional konter inti hilang (shift, EOD, saldo/markup supplier pulsa, tier harga, settlement, garansi servis, retur, transfer stok, price floor, approval diskon, AP aging, saldo awal/import, multi-user 1 device, struk pajak, modal owner). | §3–§6, §10 | Tidak dipakai konter nyata; produk kalah dari buku + WhatsApp. | Tabel gap fitur (§3). |
| C-14 | MAJOR | Produk digital (pulsa) terlalu tipis: tak ada saldo supplier/H2H, markup per tier/nominal, settlement, atau spec idempotency konkret di level requirement (hanya peringatan). | §5 baris 78–91; §11 baris 279 | Transaksi pulsa = inti konter; tanpa saldo+settlement, pencatatan tidak menutup modal digital. | Model digital: provider → saldo → harga tier → transaksi (pending/success/failed) → settlement/ledger (§3, §4, AC Phase 6). |
| C-15 | MAJOR | Tidak ada kepemilikan data, ekspor saat berhenti, privacy notice pegawai/pelanggan. | tidak ada di seluruh dokumen | Risiko hukum & kepercayaan; nasabah/kasir data pribadi tercatat tanpa dasar. | Klausul data ownership + export + privacy notice (§7 NFR compliance, §8). |
| C-16 | MAJOR | Prinsip "jangan hapus transaksi finansial" (§8 baris 231) bertabrakan dengan fitur "kembalikan stok"/"reversal" (§11 baris 274) tanpa model state & otorisasi. | §8 baris 231; §11 baris 273–274 | Void/reversal tanpa otoritas + audit = celah fraud. | Definisikan void/reversal + otorisasi + audit append-only (finding fix, AC Phase 4). |
| C-17 | MAJOR | Inkonsistensi scope tier: modul 08 (audit trail, backup & restore) ada di §4 tapi TIDAK masuk Tier 1 §10; "bagikan struk" di modul 02 tapi WhatsApp baru Tier 3. | §4 baris 74 vs §10 baris 257; §4 baris 62 vs §10 baris 263 | Fitur kritikal (backup, audit) dianggap "bukan MVP" padahal tanpa itu data bisa hilang. | Pindahkan audit + backup + export ke MVP (§4, §6). |
| C-18 | MINOR | §12 "Simulasi Konter ABC" adalah skrip demo build, bukan validasi pasar. | §12 baris 297–308 | Menguji sistem, bukan kemauan pakai/bayar. | Ganti dengan 3 eksperimen validasi (§9). |
| C-19 | MINOR | Persona tidak nyata (3 baris), tanpa JTBD statement, forces, atau konteks situasi. | §3 baris 48–54 | Desain tanpa understanding mengapa user mau pakai. | Tulis JTBD per persona + forces (§1, §8). |
| C-20 | MINOR | Kompetitor/market tidak dipetakan; "majoo.id" muncul ambigu sebagai nama/tiruan. Nama produk "KONTER OS" belum dicek merek. | §1 baris 11–16 | Positioning salah; risiko hukum merek. | Peta kompetitor + non-consumption **[PERLU RISET]**; cek merek **[PERLU RISET]** (§10 langkah 1). |

### 2.1 Fix C-04 — Permission matrix + Separation of Duties (minimum)

Peran: **Owner**, **Kasir**, **Staff**. Aksi = baris; sel = izin.

| Aksi | Owner | Kasir | Staff |
|---|---|---|---|
| Buat penjualan (barang/jasa/digital) | Ya | Ya | Tidak |
| Catat pembayaran | Ya | Ya | Tidak |
| Diskon ≤ threshold (mis. ≤5%) | Ya | Ya | Tidak |
| Diskon > threshold | **Approve** | **Request** | Tidak |
| Void / refund | **Approve** | **Request** | Tidak |
| Ubah harga jual | Ya | Tidak | Tidak |
| Ubah harga modal / COGS | Ya | Tidak | Tidak |
| Stock adjustment | Ya (approve) | Request | Request |
| Stock opname | Ya | Ya (hitung) | Ya (hitung) |
| Buka/tutup shift sendiri | Ya | Ya | Tidak |
| Tutup shift dgn selisih > threshold | **Approve (PIN)** | Tidak | Tidak |
| Tutup buku harian (EOD) / period lock | Ya | Tidak | Tidak |
| Buat PO / terima barang | Ya | Tidak | Tidak |
| Catat pengeluaran | Ya | Ya (butuh bukti) | Tidak |
| Lihat laporan keuangan | Ya | Tidak | Tidak |
| Kelola user & role | Ya | Tidak | Tidak |
| Export data | Ya | Tidak | Tidak |

**Aturan SoD wajib (AC, §5):**
- **Creator ≠ approver**: pihak yang membuat penjualan tidak boleh meng-approve void/refund/diskon di atas threshold untuk transaksi itu.
- **Tidak ada hard delete** baris finansial; hanya reversal dengan alasan + audit.
- Kasir hanya melihat shiftnya sendiri untuk rekonsiliasi.
- **Multi-user 1 device**: shared terminal, PIN cepat, atribusi transaksi per user, auto-lock idle (mis. 2 menit).
- **Pegawai lintas cabang**: di luar MVP; butuh scope `store_id` di setiap baris sejak awal (lihat §8 keputusan 3).
- **Kasbon karyawan**: Tier 2 (lihat §3).

### 2.2 Fix C-10 — KPI §12 diukur ulang

| KPI | Baseline | Target | Cara ukur | Owner | Frekuensi |
|---|---|---|---|---|---|
| Penjualan tercatat di POS | 0 (greenfield) | 100% transaksi harian konter pilot, 14 hari | Hitung manual vs baris POS | Kasir + Owner | Harian |
| Selisih kas per shift | tak diketahui | median abs selisih ≤ Rp5.000 *(asumsi)*; 0 selisih tak dijelaskan > Rp50.000 | Tutup shift: counted vs expected | Kasir, di-audit Owner | Per shift |
| Akurasi stok | tak diketahui | ≥98% pada opname sampel 30 SKU | Opname | Owner | Mingguan |
| Waktu transaksi 3 item | tak diketahui | p95 ≤ 15 detik | Telemetri/stopwatch | Dev | Mingguan |
| Akurasi profit | tak diketahui | delta Rp0 vs recompute independen pada sampel 20 transaksi/hari | Recompute SQL independen | Owner | Harian |
| Job completion (tutup buku) | 0 | ≥13 dari 14 hari ada EOD closing | Log EOD | Owner | Harian |
| Ketersediaan sistem | tak diketahui | ≥99,5% bulanan setelah stabil | Uptime monitor | Dev | Bulanan |
| Adoption (Little Hire) | 0 | ≥80% hari penjualan punya entri POS | Query harian | Owner | Harian |

Catatan: "Rekonsiliasi keuangan: Bisa ditelusuri sepenuhnya" dihapus dari KPI — itu properti desain, bukan metrik. Diganti baris "Akurasi profit" + "Selisih kas".

### 2.3 Fix C-11 — Governance artifacts yang wajib dibuat sekarang

| Artefak | Isi minimum | Gate |
|---|---|---|
| `DECISION_LOG.md` (ADR) | 6 keputusan §15 + konsekuensi, tanggal, decision owner | Sebelum Phase 1 |
| Risk register | ≥10 risiko (data loss, fraud, integrasi provider, adopsi, hukum) + owner + mitigasi + status | Sebelum Phase 1 |
| Stakeholder & decision owner | Owner produk = approver scope; 1 pilot konter = validasi; dev = implementer. Satu orang pemilik keputusan akhir. | Sebelum Phase 0 selesai |
| Change control | Setiap usul fitur → @product-manager nilai dampak → SPEC v2 → approval sebelum koding | Selamanya |
| Definition of Done (global) | Lihat template di bawah | Per task |
| Traceability matrix | User story → AC → test → bukti | Per fase |

**Template Definition of Done (global):**
1. User story punya ≥1 AC Given/When/Then yang lolos test otomatis/manual.
2. Happy path + minimal 1 error path diuji nyata (bukan mock).
3. Data termutasi terverifikasi (SELECT/cur screenshot).
4. Audit log mencatat aksi bila menyentuh uang/stok.
5. 4 state UI (loading/empty/error/success) ada pada layar terkait.
6. Review independen (bukan self-review) lulus.
7. Dokumentasi/ADR diperbarui bila ada keputusan.

---

## 3. Gap Fitur yang Hilang

Kriteria kolom "MVP/Tier2/Tier3" mengikuti redefinisi di §4, bukan tier lama §10. "Bukti/alasan" merujuk doc atau logika domain. Tidak ada klaim kompetitor.

| # | Fitur hilang | Kenapa krusial untuk konter | MVP/Tier2/Tier3 | Bukti/alasan |
|---|---|---|---|---|
| G-01 | Buka/tutup shift kasir (opening float, cash drawer, expected vs counted, selisih) | Tanpa ini, uang siapa yang kurang tidak bisa dijawab; tujuan utama "kas dipertanggungjawabkan" gagal | **MVP** | `shifts` disinggung §8 baris 215 tapi tanpa perilaku; §6 baris 144 sebut rekonsiliasi tanpa model |
| G-02 | Tutup buku harian (end-of-day) + period lock | Membekukan angka harian, mencegah edit retroaktif, dasar audit | **MVP** | Tidak ada di seluruh doc |
| G-03 | Retur/refund barang (kembali ke stok, refund tunai vs kredit, kondisi barang) | Pelanggan konter sering retur aksesoris; tanpa ini stok & kas salah | **MVP** | §11 baris 280 hanya 1 baris tanpa alur, otorisasi, atau state |
| G-04 | Otorisasi void/refund + audit (creator ≠ approver) | Void tanpa jejak = celah fraud terbesar di POS | **MVP** | §11 baris 274, 282 sebut audit tapi tanpa aturan izin |
| G-05 | Saldo supplier pulsa/H2H (deposit, mutasi saldo, harga modal per supplier, markup) | Modal digital konter ada di saldo supplier; tanpa saldo, profit digital salah | **MVP** (versi manual) | §5 baris 78–91 hanya transaksi; tak ada saldo |
| G-06 | Harga jual pulsa per tier/denominasi (price list 5k/10k/25k/50k/100k, per provider) | Harga jual beda per nominal & provider; input manual per transaksi = lambat & salah | **MVP** | §5 baris 87 hanya "catat harga", bukan master harga |
| G-07 | Status pending/settlement saldo digital | Pending tidak boleh dihitung profit; settlement menentukan kas | **MVP-lite** (status saja), Tier2 (rekonsiliasi saldo penuh) | §11 baris 279 "jangan dianggap sukses/gagal" tanpa model status |
| G-08 | Saldo awal & migrasi data lama (import Excel produk & pelanggan, opening balance) | Konter existing punya stok & piutang berjalan; tanpa import, adopsi mustahil | **MVP** | Phase 8 baris 247 sebut "initial data import" tapi tak ada fitur/format |
| G-09 | Pencatatan modal owner (equity) vs pinjaman pribadi (owner loan) vs prive/draw | Uang owner keluar-masuk toko; tanpa pemisahan, profit & kas salah | **MVP** | §5 baris 68 sebut "modal" tapi tidak ada akun equity/loan |
| G-10 | Multi-user 1 device (PIN switch, atribusi, auto-lock) | 1 PC kasir dipakai bergantian; tanpa ini audit trail bohong | **MVP** | §3 baris 54 hanya RBAC; tak ada skenario 1 device |
| G-11 | Approval diskon (threshold + alasan) | Diskon liar = kebocoran margin; tanpa approval, owner tak tahu | **MVP** (threshold dasar) | §4 baris 62 sebut "diskon" tanpa otoritas/limit |
| G-12 | Backup + restore teruji + export data | Data hilang = bisnis hilang; backup tanpa restore = ilusi | **MVP** | Modul 08 baris 74 ada, tapi TIDAK masuk Tier 1 baris 257 (inkonsistensi) |
| G-13 | Audit trail append-only (uang & stok) | "Siapa ubah ini?" harus bisa dijawab | **MVP** | Modul 08 baris 74 ada, tapi tidak masuk Tier 1 |
| G-14 | Piutang: jatuh tempo, aging, reminder | Piutang terlupakan = kerugian langsung | **MVP-lite** (due date + aging list) | §4 baris 70 sebut jatuh tempo; aging tidak ada |
| G-15 | Limit harga jual / price floor proteksi margin | Kasir jual di bawah modal tanpa sadar | **Tier2** | Tidak ada di doc |
| G-16 | Hutang supplier jatuh tempo & aging (AP) | Salah kelola AP = supplier stop kirim / denda | **Tier2** | §4 baris 66 sebut "utang supplier" tanpa aging |
| G-17 | Garansi servis & tracking klaim | Servis HP: pelanggan kembali klaim; tanpa tracking, konflik & reputasi | **Tier2** | §5 baris 84 sebut jasa tanpa garansi |
| G-18 | Serial/IMEI tracking penuh | Wajib bila jual HP; tanpa ini stok HP tak terlacak per unit | **Tier2** | §4 baris 64 & §10 baris 260 sudah Tier2 (konsisten), tapi wajib jika target = konter HP lengkap |
| G-19 | Transfer stok antar cabang | Multi-cabang tanpa transfer = stok fiktif | **Tier3** | §14 baris 349 multi-cabang; tak ada transfer |
| G-20 | Kasbon / pinjaman karyawan | Praktik umum konter; memengaruhi kas & piutang karyawan | **Tier2** | Tidak ada di doc |
| G-21 | Struk pajak / PPN (field NPWP, PKP vs non-PKP) | Bila konter PKP, struk harus pajak | **Tier2** [PERLU RISET] | §4 baris 74 sebut "pengaturan pajak" tanpa fitur; regulasi **[PERLU RISET]** (lihat §7) |
| G-22 | Cetak thermal (58/80mm) + fallback share/PDF | Printer thermal = standar kasir; tanpa spec, print gagal di lapangan | **Tier2** (MVP: share/PDF) | §4 baris 62 "cetak/bagikan" tanpa device spec |
| G-23 | Rekonsiliasi QRIS/e-wallet settlement | Non-tunai konter via QRIS; settlement beda hari | **Tier2** | §8 baris 220 `cash_accounts` tanpa rekonsiliasi bank/e-wallet |
| G-24 | Absensi / jadwal shift karyawan | Mengaitkan siapa bekerja kapan ke shift kas | **Tier3** | Tidak ada di doc |
| G-25 | Customer deposit / DP (servis, pesan HP) | DP umum di konter; tanpa pencatatan, uang muka hilang | **Tier2** | Tidak ada di doc |
| G-26 | Offline queue (write) | Koneksi konter bisa putus; POS mati = omzet hilang | **Tier3** (MVP: online-first + retry baca) | §10 baris 263 offline-first Tier3 (konsisten), tapi konsekuensi harus eksplisit (§8 keputusan 4) |

Catatan konsistensi: G-12, G-13 ada di modul §4 tapi absen dari Tier 1 §10 → **kontradiksi scope** (C-17). Wajib masuk MVP.

---

## 4. MVP Redefinisi

**Definisi MVP yang dipakai (lean-startup):** versi terkecil yang memaksimalkan validated learning dengan usaha paling sedikit — bukan "v1 tanpa beberapa fitur", melainkan kendaraan belajar untuk menguji asumsi paling berisiko.

**Asumsi paling berisiko (leap-of-faith), urut risiko:**
1. Owner mau **input & maintain data setiap hari** (value hypothesis).
2. **Rekonsiliasi kas per shift** benar-benar mengurangi kebocoran / menambah kepercayaan (value hypothesis).
3. **Profit akurat** (bukan omzet) adalah alasan owner membayar (monetization hypothesis).
4. Kasir mau **pakai konsisten** tanpa pelatihan (retention/Little Hire).

MVP harus cukup untuk menguji #1–#4 pada **1 konter nyata selama 14 hari**, bukan untuk jadi produk lengkap.

### 4.1 MVP IN (harus ada sebelum uji konter)

| Kapabilitas | Alasan masuk MVP | Gap terkait |
|---|---|---|
| Auth + 3 role + permission matrix + SoD minimal + multi-user 1 device (PIN) | Tanpa otorisasi & atribusi, audit & kas tak bermakna | C-04, G-10 |
| Katalog produk (barang, jasa, produk digital) + SKU/barcode opsional | Fondasi semua transaksi | — |
| Inventory: stock in, stock out, adjustment, opname-lite, low-stock | Akurasi stok = klaim nilai inti | — |
| POS: cart, diskon + approval threshold, tunai/non-tunai/sebagian, void/refund ber-otorisasi, struk (share/PDF) | Core loop penjualan | C-16, G-03, G-04, G-11 |
| Shift kasir: buka (float), tutup (expected vs counted, selisih), approval owner jika selisih > threshold | Menjawab "uang siapa yang kurang" | C-05, G-01 |
| Tutup buku harian (EOD) + period lock | Membekukan & mengaudit hari | C-06, G-02 |
| Ledger keuangan: cash accounts, expense, cash movement, profit = revenue − COGS − expense, equity/loan/draw owner | Profit benar & kas bisa dipertanggungjawabkan | C-07, G-09 |
| Piutang: customer, pembayaran sebagian, due date, aging list | Piutang = kerugian langsung bila lupa | G-14 |
| Produk digital mode manual: provider, nominal, harga modal, harga jual per tier, status pending/success/failed, referensi, saldo supplier sederhana | Inti konter; tanpa ini bukan konter | C-14, G-05, G-06, G-07 |
| Laporan harian: penjualan, profit, stok, kas, piutang + export CSV/PDF | Owner butuh angka harian | — |
| Audit trail append-only untuk uang & stok | "Siapa ubah ini?" | G-13 |
| Backup terjadwal + **restore teruji** + export data penuh | Data hilang = bisnis hilang | G-12, C-15 |
| Saldo awal + import Excel produk/pelanggan/piutang + rekonsiliasi awal | Tanpa migrasi, konter existing tak bisa pindah | G-08 |
| Onboarding first-run + data contoh + empty state edukatif | Little Hire menang/kalah di menit pertama | — |

### 4.2 MVP OUT (eksplisit, dengan alasan)

| Fitur | Kenapa ditunda | Kapan dipertimbangkan |
|---|---|---|
| Multi-cabang + transfer stok | Kompleksitas tenancy & stok; belum ada bukti 1 konter jalan | Setelah 1 konter stabil ≥1 bulan |
| API H2H / payment gateway otomatis | Mahal, butuh kontrak provider; versi manual sudah menguji kebutuhan | Setelah pull dari user nyata |
| Offline-first write + sync | Konflik sinkronisasi, 3x kompleksitas; bukan asumsi paling berisiko | Bila pilot menunjukkan koneksi putus > X kali/hari |
| WhatsApp notifikasi otomatis | Bukan blocker core loop; share struk manual cukup | Tier2 |
| Advanced analytics / forecasting / AI | Premature; tidak menguji asumsi inti | Setelah data ≥3 bulan |
| Serial/IMEI penuh | Hanya jika jual HP; bisa lite nanti | Tier2 |
| Payroll/absensi, kasbon | Bukan core loop kas | Tier2/Tier3 |
| Loyalty, promo engine | Belum ada bukti retensi butuh ini | Tier3 |
| Struk pajak/PPN | Bergantung status PKP **[PERLU RISET]** | Tier2 setelah status pajak diputuskan |
| Supplier portal, PO approval berlapis | 1 owner = approver tunggal cukup | Tier3 |

### 4.3 Exit gate MVP (definisi "MVP selesai" — terukur)

MVP dinyatakan selesai **hanya jika** semua berikut terpenuhi:
1. Dijalankan **14 hari berturut-turut** di 1 konter nyata dengan data nyata.
2. **≥13/14 hari** ada EOD closing; selisih kas tercatat & bisa dijelaskan untuk **100% shift**.
3. Profit harian laporan = recompute independen (**delta Rp0**) pada sampel 20 transaksi/hari.
4. **0 kehilangan data**; restore teruji dari backup berhasil (RTO ≤ 4 jam).
5. Owner menyatakan mau lanjut/ bayar (Level 4–5 Validation Ladder), bukan sekadar "bagus".

---

## 5. AC Ulang per Fase (terukur)

Prinsip: **setiap AC harus punya (a) kondisi, (b) hasil yang bisa diamati, (c) cara verifikasi + angka.** AC lama di kutip verbatim dari §9. Kolom "AC baru" menulis ulang.

| Fase | AC lama (verbatim, §9) | AC baru (measurable) | Cara verifikasi |
|---|---|---|---|
| Phase 0 — Discovery | "kebutuhan & alur bisnis disepakati" | **Given** 5 wawancara owner konter nyata selesai (Mom-Test, pertanyaan perilaku masa lalu), **When** catatan diolah, **Then** ≥3/5 responden menyebut pain yang sama di 2 teratas; ≥1 owner menandatangani komitmen pilot 14 hari. | Spreadsheet wawancara (kutipan verbatim + fakta), LOI/persetujuan pilot. |
| Phase 1 — PRD & Design | "tidak ada workflow kritis yang belum didefinisikan" | **Given** SPEC v1, **When** audit traceability, **Then** 100% user story P0 punya ≥1 AC Given/When/Then; permission matrix mencakup 100% aksi tulis; ERD mencakup 100% entitas MVP; 6 keputusan §15 = 0 terbuka. | Traceability matrix (0 baris kosong), review checklist. |
| Phase 2 — UI/UX | "alur bisa diuji lewat prototype" | **Given** prototype interaktif, **When** 5 orang (2 owner, 2 kasir, 1 non-user) menjalankan skrip "jual 3 barang + catat pulsa + tutup shift", **Then** ≥4/5 sukses tanpa bantuan; median waktu ≤10 menit; 0 kebingungan kritis pada tutup shift. | Catat task success, time-on-task, error; rekam sesi. |
| Phase 3 — Foundation | "FE, BE, DB terhubung & diuji" | **Given** environment bersih, **When** jalankan `verify.ps1` + uji RBAC, **Then** exit code 0; 100% sel permission matrix diuji (kasir → endpoint owner = 403); login p95 < 2 detik; migrasi naik/turun bersih di DB kosong. | Log terminal exit 0, hasil test otorisasi, metrik p95. |
| Phase 4 — Core Modules | "satu siklus penjualan & pembelian berhasil dari UI sampai DB" | **Given** data seed, **When** jalankan 20 skenario (sale, partial, void, refund, purchase, opname, shift close), **Then** 20/20 lolos; tiap sale menulis atomic ke `transaction + stock_movement + payment + ledger + profit`; injeksi kegagalan DB di tengah transaksi → **0 state parsial / 0 orphan row**. | Test suite, query hitung baris, failure-injection test. |
| Phase 5 — Finance & BI | "laporan bisa direkonsiliasi dengan transaksi & saldo kas" | **Given** 1 hari transaksi, **When** buka laporan, **Then** Σ ledger = saldo kas sistem = hasil hitung fisik dalam Rp0 (selisih harus eksplisit & terjelaskan); profit = revenue − COGS − expense, cocok dengan recompute independen pada 20 sampel. | Recompute SQL terpisah, cocokkan dengan hitung manual. |
| Phase 6 — Specialized | "tiap jenis transaksi punya workflow & perhitungan benar" | **Given** transaksi pulsa **pending**, **When** tanpa konfirmasi/callback, **Then** status tetap pending & TIDAK masuk profit; **Given** submit ganda (double-click/retry), **When** diproses, **Then** tepat 1 transaksi (idempotency key), 0 duplikat. | Test idempotency (kirim 10x paralel), cek count = 1. |
| Phase 7 — QA & Security | "alur kritis lulus, tidak ada bug blocker" | **Given** build kandidat, **When** audit, **Then** 0 Critical/High OWASP; 0 bug blocker/critical; p95 endpoint sesuai NFR §7; **restore drill**: backup → restore ke titik waktu dalam RTO ≤ 4 jam, RPO ≤ 24 jam; 0 secret di repo. | Scan keamanan, test performa, ukur waktu restore aktual. |
| Phase 8 — Launch | "bisa dipakai konter sungguhan dengan data sungguhan" | **Given** konter pilot, **When** 14 hari operasi, **Then** ≥13/14 hari EOD closing; 0 kehilangan data; 100% shift punya catatan selisih; owner sign-off tertulis. | Log EOD, rekonsiliasi harian, tanda tangan owner. |
| Phase 9 — Post-launch | "masalah nyata ditangani berdasarkan feedback" | **Given** 30 hari pasca-launch, **When** ukur, **Then** error rate < 1% request; ≥80% hari penjualan punya entri POS; ticket kritis direspons < 24 jam; 1 keputusan pivot/persevere berbasis data. | Monitoring, tiket, review retrospektif. |

**Aturan AC (berlaku semua fase):** AC tanpa angka + cara verifikasi = tidak sah. Setiap AC dipetakan ke test case di dokumen test.

---

## 6. RICE / Prioritisasi 26 Fitur

**Metode.** RICE = (Reach × Impact × Confidence) / Effort.
Skala: **Reach** 1–10 = perkiraan proporsi transaksi/pengguna harian yang tersentuh di 1 konter pilot *(asumsi, karena belum ada data pasar)*. **Impact** 0,25/0,5/1/2/3. **Confidence** 0,5 (tebakan) / 0,8 (indikatif) / 1,0 (pasti). **Effort** dalam dev-week *(asumsi, 1 dev + AI agent)*.
**Override dependency:** beberapa fitur bernilai RICE menengah tapi wajib P0 karena jadi prasyarat fitur lain (ditandai ⊙). RICE bukan pengganti akal sehat — tanpa POS & inventory, tak ada yang bisa dinilai.

| Rank | Fitur (nyata dari dokumen/gap) | R | I | C | E (dev-wk) | RICE | Tier hasil |
|---|---|---|---|---|---|---|---|
| 1 | Profit calculation (snapshot COGS) ⊙ | 10 | 3 | 0,9 | 1,5 | **18,0** | P0 |
| 2 | Shift cash drawer + rekonsiliasi ⊙ | 10 | 3 | 0,9 | 2,0 | **13,5** | P0 |
| 3 | Backup + restore teruji + export ⊙ | 10 | 3 | 0,9 | 2,0 | **13,5** | P0 |
| 4 | Audit trail append-only ⊙ | 10 | 2 | 1,0 | 1,5 | **13,33** | P0 |
| 5 | EOD closing + period lock ⊙ | 10 | 2 | 0,9 | 1,5 | **12,0** | P0 |
| 6 | Expense + cash ledger (COA, equity/loan) ⊙ | 8 | 3 | 0,9 | 2,0 | **10,8** | P0 |
| 7 | Inventory + stock movement ⊙ | 10 | 3 | 1,0 | 3,0 | **10,0** | P0 |
| 8 | Saldo awal + import Excel + opening balance | 10 | 3 | 0,8 | 2,5 | **9,6** | P0 |
| 9 | Laporan harian (jual, profit, stok, kas, piutang) | 8 | 2 | 1,0 | 2,0 | **8,0** | P0 |
| 10 | Multi-user 1 device (PIN, atribusi, auto-lock) ⊙ | 8 | 1 | 1,0 | 1,0 | **8,0** | P0 |
| 11 | POS core (cart, bayar, struk) ⊙ | 10 | 3 | 1,0 | 4,0 | **7,5** | P0 (override: table-stakes) |
| 12 | Void/refund ber-otorisasi + audit | 4 | 2 | 1,0 | 1,5 | **5,33** | P1 |
| 13 | Produk digital pulsa (status manual) | 7 | 2 | 0,8 | 2,5 | **4,48** | P1 |
| 14 | Piutang (partial + due + aging) | 6 | 2 | 0,9 | 2,5 | **4,32** | P1 |
| 15 | Approval diskon (threshold) | 5 | 1 | 0,8 | 1,0 | **4,0** | P1 |
| 16 | Saldo supplier pulsa + markup | 5 | 2 | 0,8 | 2,0 | **4,0** | P1 |
| 17 | Price floor / margin guard | 5 | 1 | 0,7 | 1,0 | **3,5** | P1 |
| 18 | Cetak thermal (ESC/POS) | 6 | 1 | 0,8 | 1,5 | **3,2** | P1 |
| 19 | AP aging (hutang supplier) | 5 | 1 | 0,8 | 1,5 | **2,67** | P2 |
| 20 | Garansi servis + tracking klaim | 4 | 1 | 0,8 | 2,5 | **1,28** | P2 |
| 21 | Serial/IMEI tracking | 3 | 1 | 0,8 | 2,0 | **1,2** | P2 (P0 jika jual HP) |
| 22 | Kasbon karyawan | 3 | 1 | 0,6 | 1,5 | **1,2** | P2 |
| 23 | Offline-first write + sync | 6 | 2 | 0,4 | 6,0 | **0,8** | P3 |
| 24 | API H2H otomatis | 5 | 2 | 0,4 | 6,0 | **0,67** | P3 |
| 25 | Struk pajak/PPN | 2 | 1 | 0,5 | 2,0 | **0,5** | P3 (naik bila PKP) |
| 26 | Multi-cabang + transfer stok | 2 | 2 | 0,6 | 6,0 | **0,4** | P3 |

**Baca hasil:** 11 fitur teratas = **P0**, semuanya adalah "jalur uang & stok" (ledger, shift, audit, backup, stok, import). POS & inventory ber-RICE sedang tapi ⊙ dependency → tetap P0. Fitur "keren" yang biasanya dikejar (offline, API, multi-cabang, AI) justru skor terendah — konsisten dengan pesan penutup owner (§15 baris 368): dahulukan akurasi. Perhatikan bahwa 6 dari 11 P0 **hilang dari Tier 1 §10** (shift, EOD, ledger formal, audit, backup, import) — bukti bahwa tier lama salah.

---

## 7. NFR yang Harus Ditulis

Angka target = **target acuan**; sebagian ditandai *(asumsi)* dan harus dikonfirmasi saat Phase 0/1. Kolom verifikasi = cara mengukur, bukan opini.

| Kategori | Requirement | Angka target | Cara verifikasi |
|---|---|---|---|
| Performance — simpan transaksi | `POST sale` end-to-end | p95 ≤ 500 ms, p99 ≤ 1 s *(asumsi)* | Load test 100 req/detik, ukur p95/p99 |
| Performance — cari produk | Search katalog (5.000 SKU) | p95 ≤ 300 ms | Benchmark query + index |
| Performance — dashboard | Muat overview | p95 ≤ 1,5 s pada 4G | Lighthouse/TTFB + API timing |
| Concurrency | 3 kasir + 1 owner 1 toko; jual stok terakhir bersamaan | 1.000 permintaan paralel → **0 oversell**, 0 stok negatif | Test konkurensi atomic decrement |
| Idempotency | Submit ganda transaksi | Kirim 10x paralel → **1** transaksi | Test idempotency key |
| Availability | Uptime bulanan (setelah stabil) | ≥ 99,5% (selaras §12 baris 319) | Uptime monitor |
| Durability — RPO | Kehilangan data maksimum | ≤ 24 jam (target ketat: ≤ 1 jam via WAL) *(asumsi)* | Ukur titik backup terakhir saat restore |
| Recovery — RTO | Waktu pulih dari backup | ≤ 4 jam *(asumsi)* | Restore drill, ukur jam aktual |
| Auditability | Setiap tulis uang/stok tercatat | 100% aksi tulis punya actor, waktu (UTC + lokal), before/after, alasan (untuk void/diskon) | Query audit vs jumlah transaksi |
| Retention data | Retensi transaksi & audit | ≥ 5 tahun **[PERLU RISET]** (kewajiban arsip/pajak) | Policy + backup arsip |
| Security — auth | Hash, sesi, lockout | Argon2id/bcrypt; idle timeout 12 jam; lockout 5 gagal; TLS wajib | Review config + test |
| Security — RBAC | Cek izin server-side | 100% endpoint memvalidasi role + `store_id` (bukan hanya UI) | Test otorisasi matrix |
| Security — secrets | Tidak ada secret di repo | 0 temuan scanner | Secret scan di CI |
| i18n / locale | Bahasa & format | id-ID; IDR tanpa desimal tampil (simpan integer rupiah); zona Asia/Jakarta; tanggal dd/mm/yyyy | Cek string & formatter |
| Device — POS desktop | Layar kasir | ≥ 1366×768 tanpa scroll horizontal | Uji viewport |
| Device — tablet | Kasir cadangan | 768 px, grid adaptif | Uji viewport |
| Device — HP owner | Dashboard owner | 375 px, 0 scroll horizontal | Uji viewport (mandat global) |
| Print | Struk thermal | 58/80 mm ESC/POS; fallback share/PDF | Uji 1 printer fisik nyata |
| States | Tiap layar | 4 state: loading, empty, error, success | Checklist UI |
| Accessibility | Alur kasir | WCAG 2.1 AA jalur kritis; navigasi keyboard penuh | Audit aksesibilitas |
| Observability | Log & error | Structured log, error tracking, health check | Inspeksi dashboard |
| Data volume | Skala realistis 1 konter | ≤ 5.000 produk, ≤ 100.000 transaksi/tahun *(asumsi)* | Seed + benchmark |
| Compliance — data pribadi | Privacy notice pegawai/pelanggan, dasar pemrosesan, hak akses/hapus | Ada notice + mekanisme ekspor/hapus **[PERLU RISET]** | Review dokumen hukum |

**Catatan regulasi (dengan sumber):**
- Perlindungan data pribadi: Indonesia memiliki UU No. 27/2022 tentang Pelindungan Data Pribadi. Kewajiban spesifik pengendali data (notice, dasar pemrosesan, hak subjek) **[PERLU RISET]** — cek di JDIH Kementerian Sekretariat Negara: https://jdih.setneg.go.id/
- Kewajiban PPN atas penjualan pulsa/paket data dan status PKP konter **[PERLU RISET]** — cek https://jdih.setneg.go.id/ dan sumber DJP. Jangan tulis tarif/aturan tanpa verifikasi.

---

## 8. Rekomendasi 6 Keputusan Strategis §15

Format: **Rekomendasi (tegas) → Alasan → Konsekuensi jika salah pilih.**

**§15.1 Target konter**
- **Rekomendasi: konter HP skala kecil (1–2 pegawai) yang menjual aksesoris + pulsa/paket data + servis ringan. BUKAN "semua jenis konter modular".**
- Alasan: paling banyak pemain, data & modal paling kaya, tapi juga paling berantakan manual; value "kas & untung akurat" paling terasa di sini.
- Konsekuensi jika salah: (a) terlalu luas ("semua jenis") → POS jadi generik, kehilangan pembeda, scope meledak; (b) terlalu sempit (pulsa-digital saja) → bersaing langsung dengan app H2H yang sudah gratis/cepat, willingness to pay rendah. **[PERLU RISET]** validasi via wawancara (§9).

**§15.2 Platform**
- **Rekomendasi: web responsive-first + installable PWA. TANPA offline-first di MVP.**
- Alasan: 1 basis kode, deploy cepat, kasir pakai desktop; owner pakai HP via PWA.
- Konsekuensi jika salah: offline-first lebih awal → konflik sinkronisasi, ~2–3× kompleksitas, MVP mundur berbulan-bulan. Jika ternyata koneksi konter tidak stabil → POS tak bisa dipakai; mitigasi: online-first dengan retry baca + antrean tulis sebagai fase cepat berikutnya (§7 keputusan koneksi).

**§15.3 Pengguna awal**
- **Rekomendasi: 1 konter nyata dulu (pilot), single-tenant secara logis TAPI schema multi-tenant-ready (`store_id` di setiap baris sejak awal).**
- Alasan: hindari bug isolasi tenan & billing prematur; tetap siap SaaS tanpa migrasi menyakitkan.
- Konsekuensi jika salah: langsung SaaS multi-tenant → waktu habis di auth/isolasi/billing sebelum ada PMF; single-tenant hardcoded → migrasi ke multi-tenant = rewrite skema mahal.

**§15.4 Koneksi**
- **Rekomendasi: online-first. Tulis = online only di MVP; baca = cache; semua tulis punya retry idempoten.**
- Alasan: integritas kas/stok lebih penting dari ketersediaan; offline write cepat merusak konsistensi.
- Konsekuensi jika salah: jika konter pilot sering putus koneksi dan POS macet → kehilangan omzet → offline write jadi wajib dalam 3 bulan (batas keputusan eksplisit, bukan "nanti").

**§15.5 Tujuan project**
- **Rekomendasi: SATU tujuan utama = produk nyata dipakai 1 konter (dogfood), dibangun dengan arsitektur siap-SaaS. Portfolio & SaaS = intent sekunder, bukan driver keputusan.**
- Alasan: satu tujuan = satu kriteria sukses; dogfood memberi Level 4–5 validation.
- Konsekuensi jika salah: "portfolio-only" → fitur dibuat untuk tampilan, tanpa feedback nyata, vanity; "SaaS-first" → bangun billing/onboarding sebelum nilai terbukti.

**§15.6 Kebutuhan khusus**
- **Rekomendasi: kunci 5 kebutuhan konkret sebagai MVP-adjacent: (1) printer thermal struk, (2) multi-user 1 device (PIN), (3) import Excel produk/pelanggan/piutang, (4) share struk (WA/PDF), (5) barcode/scan input.**
- Alasan: semua muncul dari alur konter nyata; tanpa salah satunya, adopsi tersendat.
- Konsekuensi jika salah: mengabaikan import → konter existing tak bisa pindah (stok & piutang mundur ke nol); mengabaikan printer → kasir kembali manual.

**Keputusan tambahan yang wajib dicatat (tidak ada di §15 tapi mengunci desain):**
- Mata uang tunggal IDR; simpan uang sebagai integer rupiah (hindari float) — selaras §8 baris 228.
- Zona waktu tunggal Asia/Jakarta; simpan waktu UTC.
- Status pajak konter: PKP / non-PKP (menentukan struk pajak) **[PERLU RISET]**.
- Definition of Done & change control: lihat §2.3.

---

## 9. 3 Eksperimen Validasi Termurah

Prinsip (lean-startup + mom-test): uji **perilaku**, bukan opini; urut dari termurah → termahal; tetapkan **decision rule sebelum** eksperimen. Wawancara pakai pertanyaan masa lalu ("kapan terakhir…", "apa yang Anda lakukan saat itu"), bukan "mau pakai aplikasi X?".

| # | Hipotesis (leap-of-faith) | Eksperimen (termurah) | Metrik | Decision rule | Modal & durasi |
|---|---|---|---|---|---|
| E-1 | Owner mau **input data harian** & peduli "untung & kas cocok" (uji #1 & #2 §4). | **Concierge / shadow-run manual.** 3 konter. Isi template Sheets (jual, kas, tutup hari) + laporan harian via WhatsApp, semua dikerjakan manual oleh kita/ mereka. Tidak ada software. | (a) tingkat kepatuhan: hari data dilaporkan tanpa diingatkan; (b) retensi minat: konter yang mau lanjut minggu ke-3. | **Lanjut build** jika ≥2/3 konter lapor ≥12/14 hari **DAN** ≥1 bersedia deposit/komitmen. **Stop/pivot** jika <1 konter lapor konsisten. | ~Rp0 software; 2–3 minggu; waktu founder. |
| E-2 | Owner mau **bayar** (monetization hypothesis). | **Smoke test + deposit founding.** Landing 1 halaman (value: "tahu untung harian & kas cocok tiap tutup toko"), tawarkan harga founding dengan deposit dapat dikembalikan. Akuisisi: kunjungan langsung / grup WA konter lokal. | Konversi kunjungan berkualifikasi → deposit; jumlah deposit. | **Lanjut** jika ≥5 deposit dari ~50 kunjungan berkualifikasi (~10%) dalam 3 minggu. **Reposisi** jika <2. (Benchmark CAC **[PERLU RISET]**.) | Biaya landing kecil + iklan lokal; 3 minggu. |
| E-3 | Kasir bisa pakai **tanpa pelatihan** dan "tutup shift" tidak membingungkan (uji #4 §4). | **Task test prototype klik-able** (Balsamiq/Figma). 5 partisipan (2 owner, 2 kasir, 1 non-user). Skrip: jual 3 item → catat pulsa → tutup shift. | Task success rate; median time-on-task; jumlah error kritis di tutup shift. | **Kunci UX** jika ≥4/5 sukses, median ≤10 menit, 0 error kritis tutup shift. **Redesain** jika ada error kritis. | Hanya prototipe; 1 minggu. |

**Contoh pertanyaan wawancara (Mom-Test, E-1):**
- "Ceritakan hari terakhir Anda tutup toko. Bagaimana Anda tahu uang di laci cocok?"
- "Kapan terakhir Anda tidak tahu untung hari itu? Apa yang Anda lakukan?"
- "Sekarang Anda pakai apa untuk catat utang pelanggan? Tunjukkan."
- "Berapa yang Anda bayarkan (uang/waktu) untuk urusan catatan ini sebulan terakhir?"

**Larangan:** jangan tanya "mau pakai sistem seperti ini?"; jangan hitung pujian sebagai tiket.

---

## 10. 10 Langkah Berikutnya (urut, terukur)

| # | Langkah | Keluaran | Ukuran selesai (DoD) | Durasi |
|---|---|---|---|---|
| 1 | Kunci 6 keputusan §15 pakai rekomendasi §8 | `DECISION_LOG.md` berisi 6 ADR + 4 keputusan tambahan | 6/6 + 4/4 tercatat, ditandatangani owner produk | 1–2 hari |
| 2 | Jalankan E-1 + wawancara Mom-Test (5 owner) | Catatan fakta + update belief | ≥5 wawancara; ≥3/5 pain sama; ≥1 komitmen pilot | 1 minggu |
| 3 | Jalankan E-3 (task test prototype) | Laporan usability | ≥4/5 sukses, median ≤10 menit | 1 minggu |
| 4 | Tulis `SPEC.md` v1 berbasis §4 + §5 dokumen ini | Spec P0 user stories + AC G/W/T | 100% story P0 ber-AC; 0 pertanyaan terbuka; traceability 100% | 3–5 hari |
| 5 | Tulis permission matrix + SoD + state machine shift/EOD | `permissions.md` + state diagram | 100% aksi tulis terpetakan role; aturan creator≠approver terdokumentasi | 2 hari |
| 6 | Tulis desain ledger (COA, equity/loan/draw, period lock) | `business-rules.md` bagian keuangan | Setiap entri punya sumber; profit = revenue−COGS−expense terdefinisi | 2 hari |
| 7 | Desain teknis (@oracle): arsitektur, ERD, API, threat model | `architecture.md`, `erd.md`, `api-specification.md`, ADR | Review arsitek lulus; 0 user story tanpa jalur API | 1 minggu |
| 8 | Bangun vertical slice: auth+produk+POS+stok+ledger+struk (atomic) | Build jalan | 20/20 skenario Phase 4 lolos; 0 state parsial pada injeksi gagal | 2–3 minggu |
| 9 | Tambah shift+EOD+laporan+rekonsiliasi | Modul kas | EOD 1 hari rekonsiliasi Rp0 di test | 1,5–2 minggu |
| 10 | Pilot 14 hari di 1 konter nyata + dukungan harian | Data pilot + keputusan | 14/14 hari; ≥13 EOD; 0 kehilangan data; owner sign-off | 2 minggu |

**Total ke pilot: ~10–11 minggu** *(asumsi; buffer sudah termasuk)*, jauh lebih pendek dari 14–16 minggu untuk v1 utuh — karena lingkup dipangkas ke core loop, bukan 11 modul.

**Gate:** Langkah 1–4 = kontrak (Gate 1). Desain & koding (langkah 5+) DILARANG dimulai sebelum owner menyetujui `SPEC.md` + `DECISION_LOG.md`.


---
