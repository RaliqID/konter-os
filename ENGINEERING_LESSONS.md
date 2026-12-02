# ENGINEERING_LESSONS.md — KONTER OS

> Log pelajaran kegagalan permanen. Tujuan: agent tidak mengulang kesalahan yang sudah terbukti.
> Aturan: entri hanya masuk bila kegagalan sudah **terbukti** dari artefak review atau pilot nyata — bukan prediksi.
> Setiap entri: **Judul | Gejala | Akar masalah | Aturan pencegah | Cara verifikasi**.
> Hasil pilot 14 hari (D-004) wajib dicatat di sini, bukan dibiarkan lisan.

Status entri: `Terbukti dari review` (dapat ditambahkan `Dikonfirmasi pilot` setelah uji lapangan).
Tanggal seed: 2026-11-25.

---

## L-01 — Ledger single-entry tidak bisa direkonsiliasi

- **Gejala**: saldo kas, piutang, dan laba tidak pernah menutup; tutup buku mustahil; audit pajak gagal.
- **Akar masalah**: `financial_entries` single-entry tanpa pasangan debit/kredit → tidak ada trial balance; saldo hanya agregat yang tidak dapat direkonsiliasi ke sumbernya.
- **Aturan pencegah**: semua pergerakan nilai dicatat sebagai `journal_entries` + `journal_lines` (double-entry); semua modul (POS, pembelian, pengeluaran, piutang, utang, digital) memposting jurnal di transaksi DB yang sama; jurnal tidak balance = COMMIT gagal (deferred constraint trigger), bukan diam-diam salah.
- **Cara verifikasi**: `SUM(debit) == SUM(credit)` per `journal_entry` diuji mekanis sebagai invariant gate; trial balance menutup untuk setiap periode tutup buku.
- **Rujukan**: `DECISION_LOG.md` D-005 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §2 C, §1 arsitektur.

---

## L-02 — `stock_movements` tanpa `unit_cost` per movement membuat HPP drift

- **Gejala**: HPP aksesoris melenceng terhadap kenyataan; laba terlihat benar di awal lalu terakumulasi salah; diskon/penjualan parsial tidak bisa dialokasikan.
- **Akar masalah**: cost layer tidak menempel pada pergerakan stok; unit cost rata-rata bergerak menyimpan nilai pecahan (7 unit @ Rp1.500.000 = Rp214.285,714/unit) yang hilang saat dibulatkan per baris tanpa jejak.
- **Aturan pencegah**: tiap movement stok menyimpan `unit_cost` sendiri (`numeric(19,4)`); metode costing = MAC (perpetual moving average) untuk aksesoris/consumable dan specific identification per IMEI/serial untuk device; LIFO dilarang.
- **Cara verifikasi**: rekonstruksi HPP dari `stock_movements` harus sama dengan saldo akun HPP di jurnal; `MoneyTypeTest` menolak kolom FLOAT/DOUBLE dan menuntut `SUM(items) == total`.
- **Rujukan**: `DECISION_LOG.md` D-006 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` K-1.

---

## L-03 — Menunda `tenant_id`/RLS membuat retrofit mahal

- **Gejala**: bila isolasi tenant ditambahkan setelah ada data produksi, muncul backfill primary key + policy di puluhan tabel berisi data nyata → risiko data loss.
- **Akar masalah**: skema ditulis single-tenant-dulu lalu "ditambah tenant nanti"; kolom tenant dan policy RLS tidak ada sejak migration pertama.
- **Aturan pencegah**: satu database, shared schema, `tenant_id` di **setiap** tabel (bukan `store_id`) + `branch_id` di tabel operasional; RLS `FORCE` aktif sejak migration pertama; empat lapis (middleware tenant sebelum route binding → Eloquent global scope fail-closed → RLS → unique index komposit).
- **Cara verifikasi**: `TenantIsolationTest` + `RlsBypassTest` hijau sebelum fitur apa pun; route baru tanpa entri matriks isolasi = test gagal.
- **Rujukan**: `DECISION_LOG.md` D-007 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §2 D, K-5.

---

## L-04 — Audit log yang bisa diedit admin = dekorasi

- **Gejala**: admin bisa mengubah atau menghapus riwayat; semua bukti fraud hilang; klaim "tidak ada perubahan histori transaksi secara diam-diam" bohong.
- **Akar masalah**: `audit_logs` diperlakukan sebagai tabel biasa (bisa `UPDATE`/`DELETE`) tanpa hash chain dan tanpa anchor di luar database.
- **Aturan pencegah**: `audit_logs` append-only — `REVOKE UPDATE, DELETE` + trigger `RAISE EXCEPTION` + hash chain + anchor harian ke object storage WORM **di luar** VPS; setiap aksi yang menyentuh uang/stok wajib menghasilkan baris audit.
- **Cara verifikasi**: uji mencoba `UPDATE`/`DELETE` pada `audit_logs` → harus gagal; verifikasi hash chain utuh; keberadaan anchor harian di object storage.
- **Rujukan**: `DECISION_LOG.md` D-008 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §2 E · `docs/07_REVIEW/03-security-critique.md` §5.

---

## L-05 — Backup yang belum pernah direstore bukan backup

- **Gejala**: saat DB corrupt baru ketahuan dump rusak / terenkripsi tanpa kunci / tersimpan di disk yang sama.
- **Akar masalah**: backup diperlakukan sebagai fitur/otomasi yang "selesai dibuat", bukan sebagai kemampuan pemulihan yang diuji; restore test ditunda ke minggu 12–13.
- **Aturan pencegah**: backup 3-2-1 terenkripsi di sisi klien (kunci di luar VPS) + Object Lock/WORM; **backup dianggap tidak ada sampai restore drill pertama lulus**; drill bulanan dengan RTO terukur; backup & recovery testing tidak boleh ditunda ke fase akhir.
- **Cara verifikasi**: laporan drill bulanan dengan angka RTO dan RPO nyata, plus 5 query integritas + 1 skenario POS end-to-end pada DB hasil restore.
- **Rujukan**: `DECISION_LOG.md` D-012 · `docs/07_REVIEW/04-ops-critique.md` §4.4 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §2 F.

---

## L-06 — RLS tembus oleh superuser & owner tabel tanpa FORCE

- **Gejala**: policy RLS aktif tetapi data tenant lain tetap terlihat; isolasi tenant lolos tes manual namun bocor di produksi.
- **Akar masalah**: `ROW LEVEL SECURITY` tanpa `FORCE` tidak berlaku untuk pemilik tabel; superuser (dan role dengan `BYPASSRLS`) melewati policy sepenuhnya.
- **Aturan pencegah**: RLS wajib `FORCE ROW LEVEL SECURITY`; `SET LOCAL app.tenant_id` per transaksi (bukan `SET` sesi) karena connection pool; aplikasi tidak memakai role superuser/owner tabel; batas RLS diuji eksplisit.
- **Cara verifikasi**: `RlsBypassTest` (query lintas tenant harus gagal di semua jalur: middleware, Eloquent scope, RLS) hijau sebelum fitur apa pun.
- **Rujukan**: `DECISION_LOG.md` D-007 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` D11.

---

## L-07 — PWA yang men-cache data keuangan bocor antar kasir

- **Gejala**: di PC kasir bergantian, data kasir sebelumnya terlihat oleh kasir berikutnya.
- **Akar masalah**: service worker men-cache response berisi data keuangan, dan cache tidak dibersihkan saat logout.
- **Aturan pencegah**: data keuangan **dilarang** masuk cache service worker; logout wajib purge cache + IndexedDB; cache hanya untuk aset statis dan data baca non-sensitif.
- **Cara verifikasi**: setelah logout, inspeksi cache storage & IndexedDB kosong dari data keuangan; login user berbeda tidak melihat sisa data pengguna sebelumnya.
- **Rujukan**: `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §2 M, §7 aturan 10 · `DECISION_LOG.md` D-003.

---

## L-08 — `numeric` vs `float` & `Number` JavaScript

- **Gejala**: off-by-one-sen permanen di seluruh laporan; `0.1 + 0.2` tidak sama dengan `0.3`; total keranjang tidak sama dengan jumlah baris.
- **Akar masalah**: uang disimpan/diyumlah sebagai `float`/`double`, dan JSON nominal diparsing JS menjadi `Number` tanpa decimal library.
- **Aturan pencegah**: uang `numeric(19,2)`, unit cost `numeric(19,4)`, qty `numeric(18,3)`; pembulatan half-up ke 2 desimal saat posting jurnal; uang lintas API = **string**; frontend wajib decimal lib; dilarang `float`/`double` di kolom cache dan payload JSON.
- **Cara verifikasi**: `MoneyTypeTest` — tidak ada kolom FLOAT/DOUBLE di skema, dan `SUM(items) == total` — masuk gate rilis.
- **Rujukan**: `DECISION_LOG.md` D-006 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` K-1.

---

## L-09 — Idempotency harus constraint DB, bukan cek aplikasi

- **Gejala**: double-click dan retry queue menghasilkan stok ganda, transaksi ganda, uang tidak cocok; job panjang dieksekusi dua kali.
- **Akar masalah**: proteksi duplikat berupa pengecekan aplikasi ("sudah diproses?") yang rentan race condition; `retry_after` queue lebih kecil dari `timeout` job.
- **Aturan pencegah**: `idempotency_keys` dengan `UNIQUE(tenant_id, scope, key)` — enforcement di DB; klien mengirim key per aksi logis, duplikat mengembalikan hasil asli; callback provider diverifikasi signature raw-body + `UNIQUE(provider, event_id)`; `retry_after` (Redis) wajib > `--timeout` job.
- **Cara verifikasi**: test mengirim dua request dengan key sama secara paralel → hanya satu baris tertulis, kedua respons identik; test memastikan job yang sama tidak menulis dua kali.
- **Rujukan**: `DECISION_LOG.md` D-008 · `docs/07_REVIEW/04-ops-critique.md` §7.1 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §2 I.

---

## L-10 — Definisi "jumlah debit = kredit" harus diuji mekanis, bukan dipercaya

- **Gejala**: jurnal yang tidak balance lolos ke produksi karena "sudah dicek manual" atau "kode seharusnya benar".
- **Akar masalah**: invariant akuntansi tidak dijadikan gerbang otomatis; kebenaran ledger bergantung pada disiplin manusia/agent.
- **Aturan pencegah**: invariant dijalankan sebagai harness otomatis (INV-1..INV-10) di CI **sebelum** fitur keuangan ditambahkan; jurnal tidak balance gagal di COMMIT sebagai deferred constraint trigger.
- **Cara verifikasi**: harness invariant hijau di CI; build gagal bila ada satu `journal_entry` dengan `SUM(debit) != SUM(credit)`.
- **Rujukan**: `DECISION_LOG.md` D-005 · `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §6 langkah 8 · `docs/07_REVIEW/02-architecture-critique.md` §10.

### L-11 | Penerimaan uang salah akun | Terbukti dari review + query

| Aspek | Isi |
|---|---|
| **Gejala** | Saldo Kas Laci di buku lebih besar daripada uang fisik; tutup shift melaporkan selisih yang tidak bisa dijelaskan |
| **Akar masalah** | Penjualan selalu mendebit akun kas laci ('1101') apa pun metode bayarnya, sehingga QRIS/transfer ikut masuk laci |
| **Aturan pencegah** | Pemetaan metode ke akun WAJIB lewat satu sumber (App\Support\PaymentRouting). Tunai ke register kas laci; QRIS/e-wallet ke '1111'; transfer ke '1110'. Metode baru wajib menambah pemetaan + test |
| **Cara verifikasi** | Test: penjualan QRIS mendebit '1111' dan '1101' = 0. Query: saldo '1101' sama dengan uang fisik laci |

### L-12 | Jurnal DEFERRED + pemanggil tanpa transaksi | Terbukti dari error runtime

| Aspek | Isi |
|---|---|
| **Gejala** | Error Postgres: journal entry must have at least 2 lines (found 0), padahal baris jurnal jelas ditulis |
| **Akar masalah** | Constraint trigger keseimbangan bersifat DEFERRED (dinilai saat COMMIT). Pemanggil tanpa transaksi membuat setiap statement autocommit, sehingga trigger menilai header sebelum barisnya masuk |
| **Aturan pencegah** | Operasi yang menyentuh ledger WAJIB membungkus dirinya dalam transaksi (JournalPoster::post melakukannya), bukan mengandalkan pemanggil |
| **Cara verifikasi** | Panggil post dari skrip/CLI/seeder tanpa transaksi luar, harus sukses |

### L-13 | Token UI yang tidak terdefinisi | Terbukti dari screenshot

| Aspek | Isi |
|---|---|
| **Gejala** | Tombol tampil blok hitam tanpa teks; kartu kehilangan garis; badge tampil kotak kosong |
| **Akar masalah** | Komponen memakai utility (text-primary-foreground, bg-card, border-border, text-muted-foreground) yang tidak ada di blok @theme, sehingga CSS-nya kosong dan warna jatuh ke nilai warisan |
| **Aturan pencegah** | Sebelum memakai token baru, pastikan token ada di @theme; 'muted' hanya untuk LATAR, teks abu-abu memakai 'muted-foreground' |
| **Cara verifikasi** | Pemetaan otomatis token dipakai vs token terdefinisi harus kosong; screenshot QA menunjukkan tombol terbaca |

### L-14 | Rekonsiliasi berbasis penanda itu rapuh | Terbukti dari data demo

| Aspek | Isi |
|---|---|
| **Gejala** | Satu jurnal koreksi ter-posting berulang; angka demo menyimpang |
| **Akar masalah** | Skrip sekali-jalan memakai penanda deskripsi; ketika patch guard gagal diterapkan, penanda tidak dicek dan koreksi berulang |
| **Aturan pencegah** | Untuk menyeimbangkan angka, pakai rekonsiliasi KONVERGEN: hitung selisih terhadap target, posting hanya selisihnya. Berhenti sendiri saat sudah sesuai, tidak butuh penanda |
| **Cara verifikasi** | Jalankan seeder dua kali: jumlah jurnal tidak bertambah dan saldo tetap pada target |

### L-15 | Aturan app dan constraint DB tidak sinkron -> pengguna melihat 500 | Terbukti dari layar pengguna

| Aspek | Isi |
|---|---|
| **Gejala** | Klik "Buka Shift" di /pos memunculkan `SQLSTATE[23505] ... uq_cash_shifts_one_open_per_cash_account` mentah di UI |
| **Akar masalah** | `openShift` hanya menolak "user ini sudah punya shift", sedangkan constraint DB menolak "laci ini sudah punya shift". Aturan berbeda, jadi jalur cek app lolos lalu constraint meledak jadi QueryException yang tidak ditangkap controller -> 500 |
| **Aturan pencegah** | Setiap invariant yang ditegakkan DB WAJIB punya cek eksplisit di service (pesan manusia), DAN constraint tetap jadi lapis kedua; tangkap pelanggaran constraint (SQLSTATE 23505 + nama constraint) lalu ubah ke exception domain. Error lain jangan ditelan |
| **Cara verifikasi** | Test: buka shift di laci terpakai -> 409 + pesan memuat nama laci & pembuka, tanpa baris baru; E2E HTTP nyata `scripts/e2e-shift.ps1` |

### L-16 | Harness QA yang hanya membaca status tidak menutup alur aksi | Terbukti dari klaim "19/19 PASS"

| Aspek | Isi |
|---|---|
| **Gejala** | QA dilaporkan hijau, tetapi aksi utama (buka shift) tetap 500 saat dipakai manusia |
| **Akar masalah** | QA hanya memanggil `GET /shifts/current` (membaca status) dan merender halaman; tidak pernah MENJALANKAN aksi tulis yang gagal |
| **Aturan pencegah** | Untuk setiap alur utama, harness wajib melakukan aksi tulis nyata (buka shift, buat penjualan, tutup shift) dan menegaskan hasilnya. "Halaman terbuka" bukan bukti fitur bekerja |
| **Cara verifikasi** | `scripts/e2e-shift.ps1` menjalankan open/close/reopen lewat HTTP nyata; dijalankan dua kali untuk membuktikan idempoten |

### L-17 | Test yang berbagi DB dev jadi flaky karena data menumpuk | Terbukti dari kegagalan bergantian

| Aspek | Isi |
|---|---|
| **Gejala** | Test yang sama kadang lulus kadang gagal (`expected shift id` vs `actual`), tanpa perubahan kode terkait |
| **Akar masalah** | Fixture membuat laci di cabang bersama tiap run, sehingga "laci milik user" jadi ambigu; resolusi yang memilih "shift open terbaru di cabang" bergantung data sisa run sebelumnya |
| **Aturan pencegah** | Fixture test WAJIB terisolasi (cabang + laci unik per run), dan query resolusi tidak boleh menebak di antara banyak kandidat (pilih milik sendiri, selain itu hanya kalau tunggal, selain itu null) |
| **Cara verifikasi** | Jalankan seluruh suite dua kali berturut-turut tanpa perubahan kode; keduanya harus 0 gagal |

### L-18 | `npm run build` mematikan dev server yang sedang jalan | Terbukti dari kejadian nyata

| Aspek | Isi |
|---|---|
| **Gejala** | Setelah menjalankan gate penuh, halaman dev yang tadinya hidup mendadak `ERR_CONNECTION_REFUSED` |
| **Akar masalah** | `next dev` dan `next build` memakai direktori `.next` yang sama; menjalankan `build` saat dev hidup menimpa artefak dev dan mematikan servernya |
| **Aturan pencegah** | Jangan menjalankan `verify.ps1`/`npm run build` sementara `next dev` untuk proyek yang sama berjalan. Urutan benar: uji build di DB/lingkungan terpisah, atau hentikan dev dulu lalu jalankan dev lagi |
| **Cara verifikasi** | Setelah gate selesai, `GET /login` harus 200; kalau tidak, nyalakan ulang dengan `scripts/start-dev.ps1` |

