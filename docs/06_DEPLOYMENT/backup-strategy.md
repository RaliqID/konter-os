# Strategi Backup, PITR, dan Restore Drill KONTER OS

Dokumen ini menetapkan prosedur pencadangan, enkripsi, penyimpanan offsite, pemulihan Point-in-Time Recovery (PITR), serta uji restore bulanan KONTER OS pada topologi Tier A2. Seluruh ketentuan merujuk `DECISION_LOG.md` (D-005, D-008, D-012, D-013, D-017), `AGENTS.md` (§2 dan §3.3), `docs/07_REVIEW/04-ops-critique.md` (§4), `infrastructure/docker-compose.yml`, dan `infrastructure/.env.example`.

## 1. Prinsip mengikat dan target RPO/RTO

Empat aturan berikut berlaku tanpa pengecualian:

1. **Backup yang belum pernah diuji restore dianggap tidak ada (D-012).** Operator wajib menjalankan restore drill pertama sebelum go-live dan mengulanginya setiap bulan dengan angka RTO tercatat.
2. **RPO 0 untuk transaksi terkonfirmasi (D-012).** Penjualan yang sudah dikonfirmasi tidak boleh hilang. Jaminan ini berasal dari durabilitas PostgreSQL 18 (`synchronous_commit=on` dan `--data-checksums` pada `infrastructure/docker-compose.yml`), bukan dari dump harian. WAL archiving kontinu menutup risiko korupsi disk dan kehilangan VPS dengan batas RPO bencana <= 5 menit.
3. **Aturan salinan 3-2-1.** Pertahankan minimal 3 salinan data di 2 media berbeda dengan 1 salinan offsite di akun dan penyedia yang terpisah dari penyedia VPS. Pada Tier A2: 1 salinan aktif di volume VPS + salinan backup logis & WAL offsite di object storage (beda penyedia/akun) + snapshot volume terpisah.
4. **Backup berjalan di lapisan infrastruktur, bukan tombol UI.** Proses pencadangan dieksekusi oleh cron host, pgBackRest, dan skrip infrastruktur agar tidak berhenti diam-diam saat worker Redis mati.

### 1.1 Larangan keras

- Dilarang menyimpan dump harian hanya pada disk VPS yang sama dengan PostgreSQL.
- Dilarang menyimpan kunci dekripsi (`age` private key / passphrase pgBackRest) di dalam VPS produksi atau di dalam bucket S3 yang sama dengan berkas backup.
- Dilarang menganggap snapshot penyedia VPS sebagai satu-satunya backup karena snapshot berada di akun penyedia yang sama (akan hilang jika akun dibekukan atau dibajak).
- Dilarang memakai `archive_command = '/bin/true'` di lingkungan produksi karena menandai segmen WAL "terarsip" padahal tidak tersimpan di mana pun.

### 1.2 Matriks RPO dan RTO per skenario bencana

| Skenario | Target RPO | Target RTO terukur | Mekanisme pemulihan |
|---|---|---|---|
| Crash proses / restart VPS normal | **0 transaksi terkonfirmasi** | <= 5 menit (dalam batas MTTR <= 30 menit jam buka) | WAL lokal PostgreSQL 18 (`synchronous_commit=on`) + `restart: unless-stopped` |
| Korupsi database (page/index corrupt) | <= 5 menit | 30-60 menit | PITR memakai base backup + arsip WAL offsite ke instance bersih lalu promosi |
| Human error (tabel terhapus atau data rusak massal) | <= 5 menit | 30-90 menit | PITR ke LSN/waktu tepat sebelum kesalahan, ekstrak baris terdampak, gabungkan kembali |
| VPS hilang total / region mati | <= 5 menit (WAL offsite) | 1-4 jam (batas lulus keras < 4 jam) | Provisi VPS baru, restore base backup + WAL offsite (atau `pg_dump` terbaru), arahkan DNS; kasir memakai form kertas selama outage |
| Ransomware atau akun VPS dibajak | <= 24 jam (atau <= 5 menit bila WAL terkunci) | 4-24 jam | Restore dari bucket offsite dengan Versioning + Object Lock (WORM) yang tidak bisa dihapus penyerang |
| Kasir salah input 1 transaksi | 0 (bukan skenario DR) | Hitungan menit | Gunakan fitur reversal resmi berjejak audit di aplikasi (D-008), bukan restore DB |

## 2. Arsitektur lapisan backup dan retensi 7/30/90

KONTER OS menggabungkan dua jalur backup database (fisik via pgBackRest/WAL dan logis via `pg_dump -Fc` terenkripsi `age`), ditambah anchor audit harian dan snapshot infrastruktur.

### 2.1 Tabel lapisan backup dan jadwal retensi

| Lapisan | Alat / format | Jadwal eksekusi (WIB) | Kebijakan retensi | Lokasi penyimpanan |
|---|---|---|---|---|
| Dump logis terenkripsi | `pg_dump -Fc` -> pipa enkripsi `age` | Harian 01:00 (di luar jam buka 08:00-21:00) | **7 harian / 30 mingguan / 90 bulanan** (7 hari terakhir, 4 mingguan mencakup 30 hari, 3 bulanan mencakup 90 hari) | Offsite S3-compatible (Cloudflare R2 / Backblaze B2) + Object Lock |
| WAL archiving kontinu (PITR) | PostgreSQL 18 `archive_mode=on` + pgBackRest | Kontinu per segmen WAL 16 MB atau `archive_timeout=300s` (5 menit) | 7-30 hari (sinkron dengan base backup aktif) | Offsite S3-compatible + Versioning + Object Lock |
| Base backup fisik | pgBackRest (full + diff, repo terenkripsi) | Full setiap Minggu 01:30; diferensial harian 01:15 | 4 backup full (mencakup ~30 hari PITR) | Offsite S3-compatible + Object Lock |
| Anchor harian `audit_logs` (D-008) | Ekspor hash kepala harian `audit_logs` + tanda tangan | Harian 03:05 (setelah cut-off 03:00 WIB) | Sesuai kewajiban retensi pembukuan 10 tahun (D-013) | Offsite S3-compatible WORM (prefix terpisah `audit-anchors/`) |
| Snapshot volume VPS | Snapshot penyedia VPS | Harian | 7 hari | Akun penyedia VPS (pelengkap pemulihan cepat, bukan backup utama) |
| Aset struk & gambar | Object storage terpisah | Saat unggah | Lifecycle policy sesuai kebutuhan operasional | Object storage terpisah dari disk VPS |

Catatan pembeda retensi: retensi **7 harian / 30 mingguan / 90 bulanan** berlaku untuk berkas backup pemulihan bencana (DR). Data transaksi, jurnal, dan `audit_logs` di dalam database produksi tetap disimpan selama **10 tahun** sesuai kewajiban dokumen pembukuan (D-013); permintaan penghapusan data pribadi UU PDP dipenuhi dengan pseudonimisasi identitas pelanggan, bukan penghapusan catatan finansial.

### 2.2 Penamaan berkas dan struktur prefix bucket offsite

Pisahkan prefix di dalam bucket agar aturan lifecycle dan Object Lock mudah diaudit:

```text
s3://<BACKUP_S3_BUCKET>/
  pgbackrest/                      # Base backup fisik + segmen WAL terenkripsi pgBackRest
  pg-dump/
    daily/konter-YYYYMMDD-HHMM.dump.age       # Retensi 7 hari
    weekly/konter-YYYYMMDD.dump.age           # Diambil tiap Minggu, retensi 30 hari
    monthly/konter-YYYYMM.dump.age            # Diambil tiap tanggal 1, retensi 90 hari
  audit-anchors/
    YYYY/MM/audit-anchor-YYYYMMDD.json        # Hash rantai harian audit_logs (D-008), WORM
```

## 3. Penyimpanan offsite, Object Lock (WORM), dan enkripsi klien `age`

### 3.1 Konfigurasi bucket S3-compatible (WORM)

Pilih penyedia object storage yang **berbeda akun dan penyedia** dari VPS produksi (misalnya Cloudflare R2 atau Backblaze B2). Terapkan pengaturan berikut saat membuat bucket:

1. **Aktifkan Bucket Versioning** sebelum mengunggah objek pertama.
2. **Aktifkan Object Lock (WORM) dalam mode Compliance** (atau Governance untuk tahap staging) dengan periode retensi bawaan mengikuti klasifikasi prefix (minimal 7 hari untuk `pg-dump/daily/`, 30 hari untuk `pg-dump/weekly/`, 90 hari untuk `pg-dump/monthly/`, dan retensi jangka panjang pada `audit-anchors/`).
3. **Prinsip hak minimal kredensial VPS.** Buat access key khusus VPS (`BACKUP_S3_ACCESS_KEY_ID` dan `BACKUP_S3_SECRET_ACCESS_KEY` pada `infrastructure/.env.example`) yang hanya memiliki izin `PutObject`, `GetObject`, dan `ListBucket`. **Cabut izin `DeleteObject`, `DeleteObjectVersion`, dan `PutBucketLifecycleConfiguration`** dari kredensial yang berada di VPS agar penyerang yang mengambil alih VPS tidak dapat menghapus backup lama.
4. **Aturan lifecycle di tingkat akun storage.** Hapus objek kedaluwarsa secara otomatis lewat kebijakan lifecycle yang dikonfigurasi dari konsol akun storage (dilindungi MFA), bukan lewat skrip `rm` dari VPS.

### 3.2 Manajemen kunci enkripsi klien `age`

Enkripsi dilakukan di sisi klien sebelum berkas meninggalkan VPS menggunakan `age` (enkripsi kunci publik asimetris) sehingga VPS dapat mengenkripsi dump tanpa pernah menyimpan kunci dekripsi:

1. **Buat pasangan kunci di mesin offline operator (BUKAN di VPS produksi):**
   ```bash
   age-keygen -o konter-backup-identity.txt
   ```
   Perintah ini menghasilkan dua komponen:
   - `public key: age1...` (recipient) -> dimasukkan ke variabel `BACKUP_AGE_RECIPIENT` di VPS produksi.
   - `AGE-SECRET-KEY-1...` (private key / identity) -> **dilarang keras disalin ke VPS produksi maupun diunggah ke bucket S3**.
2. **Simpan private key di dua lokasi terpisah di luar VPS:**
   - Salinan utama: brankas password manager terenkripsi milik owner/operator (dengan MFA).
   - Salinan darurat fisik: cetak di kertas tahan lama dan simpan di lokasi fisik terkunci (brankas owner).
3. **Alur eksekusi dump harian terenkripsi (cron host pukul 01:00 WIB):**
   ```bash
   set -euo pipefail
   TS=$(date +%Y%m%d-%H%M)
   TMP_FILE="/tmp/konter-${TS}.dump.age"

   docker exec konter-postgres pg_dump -U konter_migrator -d konter -Fc --no-owner --no-acl \
     | age -r "${BACKUP_AGE_RECIPIENT}" -o "${TMP_FILE}"

   aws --endpoint-url "${BACKUP_S3_ENDPOINT}" s3 cp "${TMP_FILE}" \
     "s3://${BACKUP_S3_BUCKET}/pg-dump/daily/konter-${TS}.dump.age"

   rm -f "${TMP_FILE}"
   ```
   Perintah di atas memverifikasi `set -euo pipefail`: bila `pg_dump`, `age`, atau unggah S3 gagal, exit code non-nol memicu alert Telegram (metrik #11: tidak ada backup sukses > 26 jam).
4. **Enkripsi repo pgBackRest.** Selain `age` untuk dump logis, aktifkan `repo1-cipher-type=aes-256-cbc` dan `repo1-cipher-pass` pada konfigurasi pgBackRest, dengan passphrase disimpan di Docker secret terpisah serta salinan cadangan di brankas operator di luar bucket.

## 4. Aktivasi WAL archiving dan override produksi (`docker-compose.prod.yml`)

Bagian ini menjadi rujukan langsung dari komentar `infrastructure/docker-compose.yml` baris 26. Pada berkas dev (`infrastructure/docker-compose.yml`), `archive_mode` sengaja belum diaktifkan agar pengembang lokal tidak menulis `archive_command=/bin/true` yang menciptakan rasa aman palsu.

### 4.1 Parameter wajib PostgreSQL 18 untuk produksi PITR

Tambahkan parameter berikut pada berkas override produksi `infrastructure/docker-compose.prod.yml` untuk service `postgres`:

```yaml
services:
  postgres:
    command:
      - postgres
      - -c
      - synchronous_commit=on
      - -c
      - wal_level=replica
      - -c
      - archive_mode=on
      - -c
      - archive_command=pgbackrest --stanza=konter archive-push %p
      - -c
      - archive_timeout=300
      - -c
      - max_connections=100
      - -c
      - idle_in_transaction_session_timeout=60s
      - -c
      - statement_timeout=30s
```

Penjelasan parameter kunci:
- `synchronous_commit=on`: transaksi tidak dilaporkan selesai ke aplikasi sebelum WAL tertulis ke disk (jaminan RPO 0 transaksi terkonfirmasi, D-012).
- `wal_level=replica`: syarat minimal WAL archiving dan PITR.
- `archive_mode=on` + `archive_command=pgbackrest --stanza=konter archive-push %p`: mengirim setiap segmen WAL 16 MB secara kontinu ke bucket offsite terenkripsi.
- `archive_timeout=300`: memaksa rotasi segmen WAL maksimal setiap 5 menit saat trafik konter sepi sehingga RPO bencana tetap <= 5 menit.

### 4.2 Referensi konfigurasi stanza pgBackRest (`/etc/pgbackrest/pgbackrest.conf`)

```ini
[global]
repo1-type=s3
repo1-path=/pgbackrest
repo1-s3-endpoint=<BACKUP_S3_ENDPOINT>
repo1-s3-bucket=<BACKUP_S3_BUCKET>
repo1-s3-region=auto
repo1-s3-uri-style=path
repo1-s3-key=<dari_docker_secret>
repo1-s3-key-secret=<dari_docker_secret>
repo1-cipher-type=aes-256-cbc
repo1-cipher-pass=<dari_docker_secret>
repo1-retention-full=4
repo1-retention-diff=7
process-max=2
start-fast=y

[konter]
pg1-path=/var/lib/postgresql/18/docker
```

Catatan jalur PG18: periksa direktori aktual cluster di dalam container `postgres:18` sebelum membuat stanza (`docker exec konter-postgres psql -U konter_migrator -d konter -tAc "SHOW data_directory;"`) lalu sesuaikan `pg1-path` dengan keluaran eksak tersebut.

### 4.3 Verifikasi aktivasi WAL archiving

Setelah `docker-compose.prod.yml` diterapkan, jalankan:

```bash
docker exec konter-postgres pgbackrest --stanza=konter stanza-create
docker exec konter-postgres pgbackrest --stanza=konter check
docker exec konter-postgres pgbackrest --stanza=konter --type=full backup
docker exec konter-postgres psql -U konter_migrator -d konter -c \
  "SELECT archived_count, last_archived_wal, failed_count, last_failed_wal FROM pg_stat_archiver;"
```

Kriteria sehat: `pgbackrest check` mengembalikan exit code 0, `archived_count > 0`, dan `failed_count = 0`.

## 5. Checklist pelaksanaan restore drill bulanan

Restore drill wajib dijalankan **setiap bulan** (alert tiket aktif jika umur drill terakhir > 45 hari). Target durasi drill rutin pada lingkungan sementara/staging adalah **< 60 menit**, dengan batas lulus keras pemulihan penuh **< 4 jam**.

### 5.1 Otomatisasi drill lokal/staging lewat `scripts/restore-drill.ps1`

Untuk uji rutin dump-dan-restore otomatis pada host Windows/staging, jalankan skrip gerbang repositori:

```powershell
powershell -ExecutionPolicy Bypass -File scripts\restore-drill.ps1
```

Skrip `scripts/restore-drill.ps1` (antrean Gate 2 item B-11, diverifikasi keberadaannya oleh `scripts/verify.ps1` baris 116) bertugas mengambil dump dari PostgreSQL, memulihkannya ke database sementara bernama unik, menjalankan query verifikasi jumlah baris, membersihkan DB sementara, dan mencetak durasi RTO nyata dalam detik.

### 5.2 Checklist bernomor restore drill penuh bulanan (offsite + PITR)

Jalankan 10 langkah berikut secara berurutan pada VPS sementara atau staging (**dilarang menjalankan restore langsung di atas container produksi**):

1. [ ] **Siapkan lingkungan uji terisolasi dan catat waktu mulai (`T_START`).**
   Siapkan container/VPS sementara dengan image `postgres:18`, ambil kunci dekripsi `age` (`konter-backup-identity.txt`) dari brankas offline operator dan kredensial baca S3. Catat `T_START` (format ISO-8601 WIB).

2. [ ] **Periksa manifest backup terakhir di bucket offsite.**
   Jalankan `pgbackrest --stanza=konter info` dan daftar berkas `pg-dump/daily/` terbaru di S3. Catat timestamp backup penuh terakhir, segmen WAL terakhir, serta ukuran berkas dump terenkripsi.

3. [ ] **Uji jalur A: dekripsi dan restore `pg_dump` terenkripsi `age` (atau jalankan `scripts/restore-drill.ps1`).**
   Unduh berkas dump harian terbaru dari bucket offsite, dekripsi dengan private key `age`, lalu pulihkan ke database uji bernama unik (misalnya `konter_drill_YYYYMMDD`):
   ```bash
   age -d -i /mnt/offline-key/konter-backup-identity.txt konter-latest.dump.age \
     | pg_restore -h 127.0.0.1 -p 5433 -U konter_migrator -d konter_drill_YYYYMMDD --clean --if-exists --no-owner
   ```
   Pastikan `pg_restore` selesai tanpa error fatal.

4. [ ] **Uji jalur B: restore PITR dari pgBackRest (base backup + WAL).**
   Pada direktori data uji kosong, jalankan pemulihan PITR:
   ```bash
   pgbackrest --stanza=konter --delta --type=immediate --target-action=promote restore
   ```
   Nyalakan instance PostgreSQL 18 uji dan tunggu hingga `pg_isready` mengembalikan exit code 0.

5. [ ] **Catat waktu siap (`T_READY`) dan hitung RTO nyata.**
   Hitung `RTO_AKTUAL = T_READY - T_START`. Pastikan durasi berada di bawah target drill **< 60 menit** (dan tidak melampaui batas lulus keras **< 4 jam**).

6. [ ] **Jalankan 5 query verifikasi integritas pada DB hasil restore (skema kanonik `database-design.md`).**
   ```sql
   -- 1. Jumlah transaksi terkonfirmasi 24 jam terakhir
   SELECT count(*) AS tx_24h
   FROM transactions
   WHERE confirmed_at >= now() - interval '1 day';

   -- 2. Invarian keseimbangan double-entry (WAJIB tepat 0.00 sesuai D-005 / INV-1)
   SELECT COALESCE(SUM(debit) - SUM(credit), 0) AS trial_balance_diff
   FROM journal_lines;

   -- 3. Stempel transaksi & audit terakhir (bandingkan dengan produksi untuk mengukur RPO nyata)
   SELECT
     (SELECT max(confirmed_at) FROM transactions) AS last_tx_at,
     (SELECT max(created_at) FROM audit_logs)     AS last_audit_at;

   -- 4. Integritas jumlah tabel & rantai audit
   SELECT count(*) AS audit_rows, max(seq) AS last_audit_seq
   FROM audit_logs;

   -- 5. Cek 10 transaksi terakhir (doc_no, total, business_date) dan cocokkan manual dengan produksi
   SELECT doc_no, business_date, lifecycle, payment_status, total
   FROM transactions
   ORDER BY confirmed_at DESC NULLS LAST
   LIMIT 10;
   ```
   Periksa juga jumlah baris pada tabel `failed_jobs` dan pastikan seluruh tabel publik tetap memiliki RLS aktif (`relrowsecurity = t` dan `relforcerowsecurity = t`) serta owner `konter_migrator`.

7. [ ] **Hitung RPO nyata.**
   Bandingkan `last_tx_at` pada DB hasil restore dengan `max(confirmed_at)` pada produksi pada saat backup diambil. Catat selisihnya sebagai `RPO_AKTUAL` (target <= 5 menit untuk PITR; <= 24 jam untuk dump harian).

8. [ ] **Jalankan uji fungsional 1 skenario POS end-to-end pada instance uji.**
   Arahkan instance backend staging ke DB hasil restore (memakai role `konter_app`), lalu uji 1 siklus: buka shift -> jual 1 produk -> pastikan stok berkurang di `stock_movements` -> pastikan jurnal balance di `journal_lines` -> tutup shift.

9. [ ] **Hapus DB sementara dan bersihkan kunci dekripsi dari host uji.**
   Hapus database uji (`DROP DATABASE IF EXISTS konter_drill_YYYYMMDD WITH (FORCE);`), hapus file dump sementara di `/tmp`, dan lepaskan/hapus salinan sementara `konter-backup-identity.txt` dari mesin uji.

10. [ ] **Catat hasil drill ke log bulanan dan tentukan status PASS/FAIL.**
    Simpan catatan berformat tetap (tanggal drill, operator, jalur yang diuji, `RTO_AKTUAL`, `RPO_AKTUAL`, hasil 5 query, hasil uji POS, status `PASS`/`FAIL`).

### 5.3 Kriteria lulus drill dan tindakan saat gagal

Drill dinyatakan **PASS** hanya jika seluruh kondisi berikut terpenuhi:
- Instance PostgreSQL 18 hasil restore menyala bersih tanpa error WAL atau checksum.
- `trial_balance_diff` tepat `0.00` (jurnal seimbang).
- 10 transaksi terakhir cocok dengan data produksi pembanding.
- Skenario uji POS end-to-end berjalan sukses memakai role `konter_app` dengan RLS aktif.
- `RTO_AKTUAL` terukur di bawah 60 menit untuk drill rutin (batas lulus keras < 4 jam untuk simulasi provisi penuh) dan `RPO_AKTUAL` sesuai matriks §1.2.

Jika satu saja kriteria di atas gagal: **status = FAIL**. Hentikan rencana rilis fitur baru, catat akar masalah ke `KNOWN_ISSUES.md` / `ENGINEERING_LESSONS.md`, perbaiki pipeline backup, dan ulangi drill hingga berstatus **PASS**.

## 6. Status implementasi saat Gate 2

Saat dokumen ini disusun pada Gate 2, komponen yang sudah siap dan yang masih dalam antrean adalah:

| Komponen | Status | Rujukan |
|---|---|---|
| PostgreSQL 18 dengan `synchronous_commit=on`, `wal_level=replica`, `--data-checksums` | Sudah aktif di `infrastructure/docker-compose.yml` | D-012, D-017 |
| 5 variabel backup offsite (`BACKUP_S3_*`, `BACKUP_AGE_RECIPIENT`) | Sudah terdaftar di `infrastructure/.env.example` | `scripts/verify.ps1` langkah 4 |
| Skrip `scripts/restore-drill.ps1` | Antrean Gate 2 (item B-11) | `HANDOFF.md` §3, `scripts/verify.ps1` baris 116 |
| Override produksi `infrastructure/docker-compose.prod.yml` (WAL archiving + pgBackRest) | Dibuat sebelum provisi VPS produksi | §4 dokumen ini |
| Bucket S3-compatible offsite + Object Lock + pasangan kunci `age` | Dibuat oleh owner/operator saat provisi produksi | §3 dokumen ini |
