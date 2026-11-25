# 04 — Ops, Deploy & Reliability Critique (KONTER OS)

> Jenis dokumen: kritik adversarial + rencana minimal eksekutabel.
> Sasaran pembaca: 1 developer + AI agent yang akan membangun & mengoperasikan sistem ini.
> Tanggal: 2026-11-25.
> Sumber yang dikritik: `docs/00_DISCOVERY/vision-input.md` (repo saat audit hanya berisi file ini).
> Kerangka audit: git-clone repo → `Get-ChildItem -Recurse` (1 file), lalu baca §8 Technical Architecture, §9 Roadmap (Phase 3 & 8), §11 Critical Business Rules, §12 KPI.

**Konvensi angka di dokumen ini**

- Harga bersumber URL primer → ditulis apa adanya + URL + tanggal akses.
- Turunan Rupiah → memakai **[ASUMSI kurs USD 1 ≈ Rp16.500; EUR 1 ≈ Rp18.000, 2026-11-25]** lalu diberi label `[turunan]`.
- Apa pun yang tidak bisa diverifikasi → label `[ASUMSI]` eksplisit.

---

## 1. Verdict ringkas (skor 1-10 + 5 kalimat)

**Skor kesiapan operasional saat ini: 3/10.**

1. Vision menyebut "Deployment: Docker + VPS" dan "Backup dan restore" di daftar modul, tanpa satu pun angka RPO/RTO, tanpa target MTTR, tanpa uji restore — jadi *operasionalitas* belum dirancang, hanya disebut.
2. Satu VPS tanpa redundansi adalah *single point of failure* total: seluruh konter berhenti bertransaksi saat VPS mati, dan Node hidup-mati VPS adalah hukum fisika yang tidak bisa dilawan proses (hanya bisa diperkecil MTTR-nya).
3. Target 99,5% (≈3,6 jam/bulan) **bisa dicapai di atas kertas** pada single VPS yang dipelihara ketat, tetapi angka itu menyesatkan: yang membunuh konter bukan rata-rata 12 menit/bulan, melainkan satu insiden ekor 4-8 jam pada jam sibuk (Sabtu 09:00-13:00) yang tidak ditutup mekanisme apa pun di rencana sekarang.
4. Kesenjangan paling berbahaya bukan uptime, tetapi **durabilitas transaksi**: tanpa WAL archiving + uji restore terjadwal, "backup" di roadmap adalah file yang belum pernah dibuktikan bisa dipulihkan — persis yang dilarang §11 vision sendiri ("Backup bisa dipulihkan, bukan hanya berhasil dibuat").
5. Kesimpulan tegas: untuk **1 konter** pakai **Tier A** (1 VPS + snapshot offsite otomatis + PITR + monitor luar + alert Telegram) — cukup, realistis, murah; jalur **multi-tenant** pindah ke **Tier B** (2 app node + Postgres terkelola) yang dipicu ambang eksplisit di §3.

Diagnostik Release-It! (8 baris) untuk kondisi sekarang: **1/8** — hanya "health check" disebut sebagai konsep, tanpa timeout terukur, tanpa breaker, tanpa pool isolasi, tanpa deploy zero-downtime, tanpa telemetri terkorelasi, tanpa uji beban, tanpa failure injection.

---

## 2. Kesiapan operasional: temuan kritis

Severity: **S1** = mematikan bisnis / kehilangan data; **S2** = gangguan besar; **S3** = risiko menengah; **S4** = higiene.

| # | Severity | Bukti (section vision) | Dampak hari-H | Perbaikan konkret |
|---|---|---|---|---|
| 1 | **S1** | §8 "Deployment: Docker + VPS"; §9 Phase 3 & 8. Tidak ada redundansi apa pun. | VPS/host mati, disk penuh, atau Docker daemon crash → **seluruh konter tidak bisa jualan** (POS, kas, struk) sampai dipulihkan manual. | Terima single-node untuk Tahap 1, tapi ikat dengan: (a) `restart: unless-stopped` + healthcheck, (b) auto-reboot watchdog (systemd/OOM), (c) alert Telegram dari **luar** VPS dengan interval 60 s, (d) runbook 5 menit. |
| 2 | **S1** | §8 "Security (RBAC, audit trail, backups)" — "backups" tanpa detail; §9 Phase 7 "backup & recovery testing" baru di minggu 12-13. | Backup dibuat tapi **belum pernah direstore** → saat DB corrupt, baru ketahuan dump rusak/terenkripsi tanpa kunci/ada di disk yang sama. | Wajib PITR (WAL archiving) + object storage offsite + **restore drill bulanan terjadwal** dengan bukti angka RTO nyata (§4). Jangan tunda ke minggu 12. |
| 3 | **S1** | §11 "Tidak ada perubahan histori transaksi secara diam-diam" + §6 Workflow C ledger. Tidak ada strategi transaksi DB-level yang dijabarkan. | Human error (kasir/owner salah hapus / salah tutup buku) tidak bisa direkonstruksi; laporan keuangan tidak bisa dipertanggungjawabkan. | `synchronous_commit = on`, ledger append-only (jangan `UPDATE`/`DELETE` di tabel `financial_entries`), reversal sebagai entri baru, + PITR sebagai jaring pengaman terakhir. |
| 4 | **S2** | §8 "Redis (cache/queue)"; §5 tahap 2 "integrasi API provider ... callback, status check, idempotency". | Redis default (RDB) → job antrean **hilang** saat restart; worker mati tengah malam → tutup buku harian & reminder piutang tidak jalan, tidak ada yang tahu sampai owner komplain. | Redis `appendonly yes`; Laravel queue `retry_after > timeout`; `failed_jobs` + alert; scheduler cron 1 menit; job harian idempotent + `withoutOverlapping`. |
| 5 | **S2** | §8 Auth "Laravel Sanctum"; tidak ada penyimpanan secret yang dirancang. | `.env` mentah di VPS bocor ke `docker inspect`, shell history, log CI, atau backup yang ikut ter-upload → kredensial provider pulsa & DB bocor. | Rahasia di Docker secret / file `600` root, bukan `.env` git-tracked; `.env.example` sinkron; secret-scan di CI. |
| 6 | **S2** | §9 Phase 8 "deployment ... DB backup, monitoring"; tidak ada strategi rilis. | Deploy setengah jalan (container baru up, migrasi gagal) → aplikasi menyajikan schema tidak cocok → 500 massal, dan tidak ada rollback cepat. | Expand/contract migration + health check gate + rollback 1 perintah (§5). |
| 7 | **S2** | §4 modul 08 "backup & restore" diperlakukan sebagai *fitur* di dalam aplikasi. | Owner awam menganggap "ada menu Backup" = aman; tidak ada yang menguji bahwa restore dari menu itu benar. | Backup = otomasi infrastruktur (cron + WAL), bukan tombol di UI. Tombol manual (opsional) hanya *trigger* backup, tetap divalidasi drill. |
| 8 | **S2** | §12 KPI "Ketersediaan sistem 99,5% setelah stabil" tanpa definisi jam operasional. | Pengukuran uptime 24/7 padahal konter buka 08:00-21:00 → angka terlihat bagus walau mati di jam sibuk. | Definisikan SLA pada **jam operasional** (13 jam × 30 = 390 jam/bulan): 99,5% → 1,95 jam/bulan; alert & uji beban dijadwalkan di luar jam buka. |
| 9 | **S3** | §8 "Object Storage (struk, gambar, dokumen)" tanpa backend konkret. | Struk/gambar menumpuk di disk VPS → disk penuh → DB tidak bisa menulis → outage. | Object storage eksternal (R2/B2), lifecycle policy, dan alert disk VPS pada 80%. |
| 10 | **S3** | §8 "Backup" tidak menyebut enkripsi. | Dump DB (berisi data pelanggan + piutang) tersimpan plaintext di bucket → kebocoran data pribadi. | Enkripsi at-rest via penyimpanan + enkripsi dump di sisi klien (kunci di luar bucket). |
| 11 | **S3** | §11 "Dua kasir jual stok terakhir → locking / atomic stock validation" tapi tidak ada strategi pool/DB koneksi. | Pool koneksi habis / locking salah → POS lambat atau deadlock, tepat saat dua kasir sibuk. | Tentukan ukuran pool dari konkurensi terukur; `SELECT ... FOR UPDATE` pada baris stok; batasi `LIMIT` semua list endpoint. |
| 12 | **S3** | §9 Phase 4-6 timeline 1 developer. Tidak ada CI sampai Phase 3. | Bug LOLOS ke produksi karena tidak ada gerbang otomatis; regresi ditemukan oleh kasir, bukan CI. | CI minimal sejak commit pertama (§5), < 10 menit, wajib hijau sebelum merge. |
| 13 | **S4** | §8 "Deployment: Docker + VPS" hanya 1 environment. | Tidak ada staging → migrasi destruktif diuji langsung di produksi. | Minimal 3 environment (dev lokal Docker Compose, staging, prod) walau staging = container kedua di VPS kecil yang sama (sementara). |
| 14 | **S4** | §13 struktur repo `frontend/ backend/ infrastructure/ tests/` (satu repo). | Baik — tapi tidak ada `scripts/`/gerbang verifikasi maupun aturan port. | Monorepo (lihat §5.6), `scripts/verify.ps1` exit 0 sebagai gerbang, larangan hardcode port. |

**Temuan paling menentukan:** #1 dan #2. Semua temuan lain bisa ditunda (minggu), dua ini tidak.

---

## 3. Topologi deployment: Tier A (1 konter) vs Tier B (SaaS) + konsekuensi biaya

### 3.1 Hitungan jujur: bisakah 99,5% dicapai pada single VPS?

**Aritmetika target.** 99,5% × 30 hari × 24 jam = **3,6 jam/bulan** (`[turunan]`). Pada jam operasional 13 jam/hari × 30 = 390 jam → anggaran gagal **1,95 jam/bulan** `[turunan]`.

**Anggaran downtime realistik, single VPS tanpa redundansi** (asumsi ops rapi: auto-restart, patching terjadwal, rollback cepat):

| Penyebab | Frekuensi asumsi `[ASUMSI]` | Durasi tiap kejadian | Total/bulan |
|---|---|---|---|
| Reboot patch kernel/OS | 1×/bulan | 2-4 menit | 2-4 menit |
| Container restart (crash + healthcheck) | 2×/bulan | 10-60 detik | ≈1-2 menit |
| Deploy gagal → rollback | 1×/2 bulan | 10-30 menit | 5-15 menit |
| Insiden host/network penyedia | tidak tentu | 0-2 jam (bulan buruk) | 0-120 menit |
| Human error (disk penuh, cert, salah `docker down`) | 1×/3 bulan | 10-60 menit | 3-20 menit |
| **Bulan normal** | | | **± 11-40 menit → 99,90-99,97%** |
| **Bulan buruk (insiden penyedia + restore lambat)** | | | **2-8 jam → 99,0-99,7%** |

**Kesimpulan jujur.** 99,5% **secara statistik bisa dicapai** pada single VPS dengan disiplin ops, karena rata-rata bulan normal jauh di bawah anggaran. Tetapi:

- Angka itu **bukan jaminan**: satu insiden penyedia 2 jam + satu restore 2 jam sudah memakan > 100% anggaran bulan itu.
- SLA penyedia bukan jaminan tersedia: Hetzner menawarkan SLA **99,9%** dengan kredit kompensasi, bukan pemulihan instan (`https://www.hetzner.com/cloud/`, akses 2026-11-25). Contabo mengiklankan **99,9% uptime** (`https://contabo.com/en/vps/`, akses 2026-11-25). Kredit ≠ uang kembali ≠ konter bisa transaksi.
- **99,5% adalah metrik yang salah untuk dijanjikan.** Yang bernilai bagi pemilik konter: (a) **MTTR di jam buka** ≤ 30 menit, (b) **RPO transaksi = 0** (tidak ada penjualan hilang), (c) prosedur kertas yang jelas saat mati.

**Rekomendasi tegas.** Jangan janjikan SLA 99,5% ke dirimu sendiri sebagai target angka; janjikan **MTTR ≤ 30 menit pada jam buka** dan **RPO transaksi = 0**, lalu ukur keduanya.

### 3.2 Tier A — untuk 1 konter nyata (PILIH INI)

```
Internet → Cloudflare (DNS + proxy + WAF basic, gratis)
             → 1 VPS (region Asia bila latensi penting)
                ├─ Caddy/Nginx (TLS Let's Encrypt otomatis, HTTP→HTTPS)
                ├─ app: PHP-FPM/Laravel + Octane (container)
                ├─ app: Next.js (container)
                ├─ PostgreSQL 17 (container, volume terpisah, WAL archiving ON)
                ├─ Redis (appendonly yes, container)
                ├─ worker (queue:work) + scheduler (schedule:run)
                └─ docker compose (dev = sama, staging = compose kedua di VPS yang sama)
     Offsite (WAJIB, beda penyedia/akun):
        ├─ snapshot VPS harian → object storage
        ├─ WAL archiving kontinu → object storage (PITR)
        └─ dump logis harian terenkripsi, retensi 7/30/90
     Monitor LUAR: UptimeRobot (60 s) → webhook → Telegram bot
```

Karakteristik: 1 titik gagal, tapi MTTR kecil; biaya rendah; cukup untuk 1-5 konter.

### 3.3 Tier B — jalur SaaS multi-tenant

```
Internet → Cloudflare → Load Balancer / DNS round-robin
   ├─ App node #1 (VPS kecil)  ─┐
   └─ App node #2 (VPS kecil)  ─┴→ Postgres TERKELOLA (PITR harian, replica)
                                    ├─ Redis terkelola
                                    ├─ Object storage (tenant-scoped bucket)
                                    └─ Queue worker terpisah dari web
```

Tambahan wajib saat multi-tenant (tidak opsional):
- **Isolasi tenant**: satu DB + `tenant_id` + Row-Level Security Postgres, atau schema-per-tenant; **setiap query wajib difilter tenant** (vision §11 "semua endpoint memvalidasi kepemilikan toko").
- **Connection pooling** (PgBouncer) karena jumlah koneksi tumbuh dengan jumlah tenant.
- **Backup per-tenant restore** (bukan hanya restore seluruh cluster) — ini yang paling sering dilupakan saat SaaS.
- **Cursor/offset pagination**, index per `tenant_id`, dan dashboard usage per tenant.

### 3.4 Perbandingan opsi & biaya (konsekuensi)

| Opsi | Downtime realistis/bulan `[ASUMSI]` | Biaya/bulan | Kapan masuk akal |
|---|---|---|---|
| **A1. VPS + snapshot** (tanpa WAL) | 15-40 menit normal; 2-8 jam buruk; **RPO s/d 24 jam** | termurah (lihat §9) | Jangan — RPO 24 jam = 1 hari penjualan bisa hilang. |
| **A2. VPS + snapshot + WAL/PITR offsite** | 11-40 menit; RPO ≤ 5 menit | +Rp50-150k | **✅ Rekomendasi untuk 1 konter.** |
| **A3. Managed Postgres + 1 app VPS** | app tetap SPOF; DB lebih andal; RPO 5 menit-1 hari tergantung tier | +$25-125 | Bagus bila tim malas urus DB; tapi masih 1 app node. |
| **B. Dua VPS + LB + Postgres terkelola** | 1-10 menit (failover app); DB tidak SPOF | ~Rp2,5-4 jt | ✅ Jalur SaaS (≥ ± 10-20 tenant atau multi-cabang). |

**Pemicu pindah A→B (ambang eksplisit, jangan pindah sebelum ini):**
1. Jumlah tenant aktif > 10, **atau**
2. Waktu mati sekali > 2 jam yang menyebabkan > 1 tenant komplain, **atau**
3. Owner mulai menjual langganan (uang masuk bergantung pada uptime), **atau**
4. Jumlah transaksi serentak > kapasitas 1 VPS (uji beban membuktikan), **atau**
5. Kebutuhan multi-cabang serentak (Stage 2 vision §14).

---

## 4. Backup & DR

### 4.1 Prinsip

1. **Backup yang tidak diuji restore = bukan backup.** (Vision §11 sendiri.)
2. **3-2-1**: 3 salinan, 2 media, 1 offsite. Di budget kecil: 1 salinan di VPS (working), 2 salinan offsite (beda provider/akun).
3. **RPO transaksi = 0**: tidak boleh kehilangan penjualan yang sudah dikonfirmasi. Ini dipenuhi **durability Postgres** (`synchronous_commit = on`), bukan oleh backup. Backup mengatasi korupsi penghapusan, bukan kehilangan penulisan terakhir.
4. **Immutable**: object storage dengan versioning + object lock (mencegah ransomware & akun provider dibajak).

### 4.2 Strategi konkret (Tier A)

| Lapisan | Isi | Frekuensi | Retensi | Lokasi |
|---|---|---|---|---|
| Dump logis | `pg_dump -Fc` (custom, terkompresi) | Harian 01:00 di luar jam buka | 7 harian, 4 mingguan, 3 bulanan (7/30/90) | Offsite (R2/B2) |
| WAL archiving | `archive_mode=on`, `archive_command` → pgBackRest | Kontinu (setiap segmen 16 MB) | 7-30 hari | Offsite + versioning |
| Base backup fisik | pgBackRest full + diferensial | Full mingguan, diff harian | 4 full | Offsite |
| Snapshot VPS | Snapshot volume penyedia | Harian | 7 | Penyedia VPS (offsite relatif) |
| Object storage file | Struk/gambar | saat dibuat | sesuai kebijakan | R2/B2 (lifecycle) |
| Enkripsi | Enkripsi repo pgBackRest (passphrase) + TLS | — | — | Kunci **di luar** bucket (di mesin operator) |

> pgBackRest mendukung full/diff/incremental, WAL archive, kompresi paralel, **enkripsi repo**, dan **restore dari object storage berversi ke titik waktu** (dokumentasi resmi: `https://pgbackrest.org/`, akses 2026-11-25). Ini yang dipakai, bukan `cp` manual.

### 4.3 RPO/RTO usulan per skenario

| Skenario | RPO | RTO target | Mekanisme |
|---|---|---|---|
| **DB corrupt** (page corruption, index rusak) | ≤ 5 menit | 30-60 menit | PITR ke titik sebelum korupsi (WAL + base backup). Jalankan ke instance baru, promosikan. |
| **VPS hilang total** (terminate, region down) | ≤ 5 menit (jika WAL sampai penyimpanan otomatis) / ≤ 24 jam (jika hanya snapshot) | 1-4 jam | Provision VPS baru (IaC), restore base backup + WAL sampai transaksi terakhir, arahkan DNS. |
| **Human error** (drop table, hapus 1 hari transaksi) | ≤ 5 menit | 30-90 menit | PITR ke sebelum perintah; ekstrak baris yang hilang; gabungkan kembali. |
| **Ransomware / akun provider dibajak** | ≤ 24 jam | 4-24 jam | Restore dari object storage versioned + object lock (salinan immutable tak bisa dihapus penyerang). |
| **Kasir salah input 1 transaksi** | 0 (bukan skenario DR) | menit | Reversal/audit trail di aplikasi, bukan restore DB. |

Catatan penting: **RTO 1-4 jam untuk kehilangan VPS berarti konter tutup/transaksi kertas selama itu.** Susun prosedur kertas (§10) agar RTO teknis ≠ RTO bisnis.

### 4.4 Langkah restore drill (jalankan nyata, bukan dibaca)

Jadwal: **bulanan** (otomatis via cron/CI cron), durasi target < 60 menit, hasil dicatat sebagai angka.

```
DRILL RESTORE — bukti wajib

0. Siapkan: VPS/container sementara (JANGAN production), kunci enkripsi repo, kredensial object storage.
1. Ambil manifest terakhir:  pgbackrest --stanza=app info
   → Catat timestamp backup terakhir & checkpoint WAL terakhir.

2. Restore base terbaru ke direktori baru:
   pgbackrest --stanza=app --delta --type=immediate \
     --target-action=promote restore
   (atau pg_restore -d konter_restore app_last.dump)

3. Verifikasi integritas (WAJIB, 5 query):
   a) SELECT count(*) FROM transactions WHERE created_at >= now() - interval '1 day';
   b) SELECT sum(amount) FROM financial_entries WHERE entry_date = current_date;  -- cocokkan saldo kas
   c) SELECT max(created_at) FROM transactions;                                    -- selisih dgn produksi = RPO nyata
   d) SELECT count(*) FROM failed_jobs;                                            -- antrean tergantung skema historis
   e) Bandingkan 10 transaksi terakhir (id, total) dengan produksi secara manual.

4. Ukur & catat: waktu mulai, waktu DB siap menerima koneksi = RTO nyata.
   Ukur selisih max(created_at) vs produksi = RPO nyata.

5. Uji fungsional: jalankan 1 skenario POS end-to-end pada DB restore
   (buka shift → jual 1 produk → cek stok berkurang → cek kas naik).

6. Simpan laporan: muat ke catatan drill bulanan.
   Jika drill gagal → STOP, perbaiki backup sebelum menyatakan sistem siap.

KRITERIA LULUS: DB restore membuka, 5 query benar, skenario POS berjalan,
                RTO diukur < 4 jam, tidak ada error integritas.
```

**Larangan:** jangan menaruh dump harian di disk VPS yang sama; jangan simpan kunci enkripsi di bucket yang sama; jangan menganggap snapshot penyedia = backup (snapshot hidup di akun yang sama, mati bila akun bermasalah).

---

## 5. CI/CD & rilis

### 5.1 Pipeline CI (wajib, < 10 menit, blokir merge)

Kerangka dari skill `ci-cd-and-automation` + `deploy-check`. Urutan gate (Shift Left):

```
PR dibuka
  ├─ Lint            : Pint (PHP), ESLint + Prettier (TS)
  ├─ Type check      : PHPStan/Larastan level ≥ 5, tsc --noEmit
  ├─ Unit test       : Pest / PHPUnit (fast, no DB)
  ├─ Format rules    : visi §11 rules (snapshot harga, status vs payment terpisah)
  ├─ Integration     : Pest + Postgres service container → jalankan migrasi → test
  ├─ Migration check : migrate:fresh + migrate:rollback (pastikan down() jalan) + cek destructive
  ├─ Build           : build Next.js + composer install --no-dev --optimize-autoloader
  ├─ Security        : composer audit / npm audit --audit-level=high + secret scan
  ├─ E2E (opsional)  : Playwright alur POS (1 kasus: jual → stok → kas)
  └─ Semua hijau → boleh merge
```

GitHub Actions: cache `composer.lock` + `package-lock.json`; jalankan job paralel (lint/type/unit terpisah) supaya < 10 menit. Postgres sebagai *service container* untuk integration test:
`image: postgres:17`, `--health-cmd pg_isready`.

### 5.2 Zero-downtime migration: expand/contract

Aturan (skill `migration-safety`): **aditif dulu, destruktif terakhir**; kode lama & baru harus koeksis selama deploy.

```
FASE A (expand, deploy migrasi sendirian):
  ADD COLUMN new_col NULL DEFAULT ...     -- nullable/default, tidak lock lama
  CREATE INDEX CONCURRENTLY               -- JANGAN index biasa di tabel besar

FASE B (deploy kode baru):
  kode menulis ke kolom lama + baru (dual write), baca dari keduanya

FASE C (backfill):
  backfill bertahap (batch 5.000 baris, jeda), idempotent, bisa lanjut dari titik terakhir

FASE D (contract, setelah kode lama 100% tidak berjalan):
  SET NOT NULL (setelah terbukti terisi penuh)
  DROP COLUMN lama
```

Aturan lookup yang tidak boleh dilanggar:
- **Dilarang** `ADD COLUMN ... NOT NULL` tanpa `DEFAULT` pada tabel aktif (lock + gagal).
- **Dilarang** `ALTER COLUMN ... TYPE` yang menulis ulang tabel pada jam buka (lakukan jendela pemeliharaan).
- **Wajib** `CREATE INDEX CONCURRENTLY` untuk tabel besar.
- **Wajib** `down()` teruji di CI (`migrate:rollback` pada salinan).
- **Migration lock**: bungkus dengan `pg_advisory_lock` (atau flag `app:migrate --lock` di file `/var/lock/konter-migrate.lock`) agar dua proses (deploy + scheduler) tidak menjalankan migrasi bersamaan.
- **Destructive** (drop/rename) → butuh persetujuan pemilik + backup terverifikasi sebelum eksekusi.

### 5.3 Urutan rilis tanpa downtime (Tier A, di luar jam buka)

```
1. CI hijau + image di-build & di-tag (lihat 5.5).
2. Backup terverifikasi (catat checkpoint terakhir) SEBELUM migrasi.
3. Jalankan migrasi (expand) → tunggu sukses.
4. Pull image baru; healthcheck container baru;
   Docker Compose: start instance baru → tunggu /healthz 200 → baru stop instance lama
   (blue-green sederhana dengan Caddy upstream failover, atau `docker compose up -d` + `restart: unless-stopped` bila downtime detik dapat diterima).
5. Smoke test 5 alur: login, buka shift, jual 1 produk, tutup shift, lihat laporan.
6. Pantau error rate + log 15 menit.
7. Jika gagal → rollback (5.4). Jangan "perbaiki cepat-cepat di produksi".
```

Waktu rilis: **di luar 08:00-21:00**, idealnya 01:00-03:00, jangan Jumat malam tanpa cadangan waktu.

### 5.4 Rollback

- **Kode**: tag image sebelumnya tetap ada; `docker compose up` dengan tag sebelumnya = rollback 1 perintah (< 5 menit). *Immutable*: jangan `docker exec` tambal container hidup.
- **Migrasi**: karena expand/contract, kode lama tetap kompatibel dengan schema baru → rollback kode **tidak butuh** down-migration. Down-migration hanya untuk expand-nya (drop kolom baru) dan itu **opsional/lambat**; simpan kolom baru sampai aman.
- **Data**: rollback kode ≠ rollback data. Bila data rusak → PITR (§4).
- **Feature flag**: fitur berisiko di balik flag → matikan flag, bukan deploy ulang (detik, bukan menit). Umur flag wajib diberi tanggal hapus (hindari utang teknis).

### 5.5 Image & environment versioning

- Tag image = `app:<git-sha>` **dan** `app:<semver>`; jangan pakai `latest` di produksi.
- Rilis: `release-it`-style — naikkan semver, changelog otomatis dari commit, tag git, tandai image. Produksi selalu menunjuk tag eksplisit.
- `.env.example` sinkron (setiap variabel baru wajib masuk), `.env` **tidak** pernah masuk git.
- Rahasia: Docker secret / file ber-permission `600`; kalau memungkinkan, secret manager penyedia (DO/Hetzner secret) bukan plaintext.
- **Health check**: `/healthz` (liveness: proses hidup) dan `/readyz` (readiness: DB, Redis, queue, disk terhubung). Jangan satu endpoint untuk dua peran.

### 5.6 Repo, environment, seeding, gerbang verifikasi (item #10)

- **Monorepo** — pilih ini. 1 developer + AI agent; `frontend/ backend/ infrastructure/ tests/ scripts/ docs/` dalam satu repo. Alasan: perubahan kontrak API FE↔BE harus atomik; CI tunggal; issue/PR tidak terbelah. Multi-repo menambah biaya overhead tanpa manfaat pada skala 1 orang. (Vision §13 sudah mengarah ke sini.)
- **Environment**:
  - `dev` — Docker Compose lokal, port dinamis, data seed.
  - `staging` — compose kedua (container di VPS yang sama dulu), DB terpisah, seed lebih kecil, dipakai untuk latihan migrasi & drill restore.
  - `prod` — VPS utama.
- **Seeding & fixture**: seeder deterministik untuk dev/staging (produk contoh, 1 owner, 1 kasir, shift terbuka). **Dilarang** seeder produksi mengisi data transaksi palsu. Fixture untuk pengujian berada di `tests/`.
- **Gerbang verifikasi wajib**: `powershell -ExecutionPolicy Bypass -File scripts/verify.ps1` → **exit 0**. Isi minimal: lint, typecheck, unit test, migrasi naik-turun pada DB sementara, build FE, cek tidak ada port hardcode, cek `.env.example` lengkap.
- **Port anti-collision (wajib)**: dilarang hardcode 3000/8080/5000. Server lokal: baca `PORT` dari env, tangkap `EADDRINUSE`, auto-naik (`PORT+1`), default di 4242+. Frontend: gunakan `/api/...` atau `window.location.origin`, jangan hardcode port backend. Port produksi hanya ditentukan di layer compose/Caddy, bukan di kode.
- **Konteks AI agent**: `AGENTS.md`, `TODO.md`, `DECISION_LOG.md`, `ENGINEERING_LESSONS.md`, `REJECTED_APPROACHES.md`, `KNOWN_ISSUES.md` di root repo (standar global). Ini yang menjaga agent tidak mengulang kesalahan.

---

## 6. Observability & alerting minimum

Prinsip: alert pada **gejala yang dirasakan pengguna**, bukan penyebab. Tiap alert = actionable + link runbook + kanal yang benar. Kanal utama: **Telegram** (gratis, `https://core.telegram.org/bots/api`), bukan hanya email (owner awam jarang cek email). WhatsApp opsional (biaya per pesan setelah 1.000 pesan layanan gratis/bulan/nomor — `https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing`, akses 2026-11-25).

### 6.1 Log & tracing minimum

- **Log terstruktur JSON**: nama event stabil (`sale_committed`, `digital_tx_pending`, `provider_callback_failed`), bukan string interpolasi.
- **Request ID** di setiap baris log + header `X-Request-ID` (dibuat di boundary, dipropagasi ke worker & job).
- **Entry point field** untuk job yang bisa dipicu dari > 1 sumber (scheduler / webhook / CLI) — tanpa ini, satu baris log tak bisa diatribusikan (§ observability skill).
- **Jangan pernah log**: token provider, nomor tujuan penuh, kredensial, isi request body mentah.
- Error tracking: Sentry Developer (1 user, gratis) cukup untuk Tahap 1 (`https://sentry.io/pricing/`).

### 6.2 Daftar metrik + threshold + kanal

| # | Metrik (gejala) | Threshold | Aksi/kanal |
|---|---|---|---|
| 1 | **Uptime `/readyz` dari luar** | gagal 2× berturut (interval 60 s) | **Page** → Telegram. Ini alert #1. |
| 2 | **Transaksi gagal** (`sale_failed` / `payment_failed` rate) | > 1% selama 5 menit | Page → Telegram + Sentry |
| 3 | **P95/P99 latency POS commit** | P95 > 2 s atau P99 > 5 s | Page (POS lambat = kasir ngamuk) |
| 4 | **Callback provider gagal** (status check pending basi) | ada transaksi digital `pending` > 15 menit | Ticket → Telegram ops harian |
| 5 | **Job queue menumpuk** | `queue_size` > 100 atau job tertua > 10 menit | Page |
| 6 | **Failed job** | `failed_jobs` > 0 baru | Ticket |
| 7 | **Saldo kas tidak balance** (reconcile harian) | selisih ≠ 0 pada tutup buku | Ticket mendesak → Telegram (ini masalah uang) |
| 8 | **Scheduler mati** (heartbeat) | tidak ada heartbeat `schedule:run` > 5 menit | Page |
| 9 | **Disk VPS** | > 80% | Ticket |
| 10 | **Koneksi DB / pool** | pool terpakai > 80% | Ticket |
| 11 | **Backup sukses** | tidak ada backup tercatat > 26 jam | Page (backup mati = buta) |
| 12 | **Drill restore terakhir** | > 45 hari lalu | Ticket (jaga kebutuhan uji) |
| 13 | **Sertifikat TLS** | kedaluwarsa < 14 hari | Ticket |
| 14 | **Metrik bisnis harian** | transaksi hari ini = 0 pada jam 10:00 di hari buka | Page (sistem mungkin mati tapi `/readyz` ok) |

Aturan: cukup **dua tingkat** (page = tindakan sekarang; ticket = minggu ini). Alert > 3 tingkat = noise → diabaikan. Setiap alert punya runbook 3 baris di `docs/runbooks/`.

Penting (#14): monitor **gejala bisnis**, bukan hanya pod hidup. "Pod hidup tapi tidak ada satu transaksi pun jam 10 pagi" adalah kejadian nyata yang tidak ditangkap health check biasa.

---

## 7. Queue, scheduler, job kritikal

### 7.1 Redis & queue

- Redis sebagai queue: **`appendonly yes`** (AOF) agar job tidak hilang saat restart. RDB saja tidak cukup.
- Konsumen: `php artisan queue:work --tries=3 --backoff=30 --timeout=90`.
- **`retry_after` (Redis, mis. 120 s) WAJIB > `--timeout` (90 s)** — kalau tidak, job panjang akan di-*release* dan **dieksekusi dua kali** → transaksi/penulisan ganda. Ini bug klasik yang langsung memukul akurasi (vision §11 "tidak ada pengurangan stok ganda akibat retry").
- **Idempotency wajib** untuk setiap job kritikal (kunci unik idempotency; cek "sudah diproses?" sebelum menulis).
- **`failed_jobs`** + alert (metrik #6). Jangan biarkan failed job menumpuk tak terlihat.
- Job panjang (laporan bulanan, export Excel besar) → queue terpisah/priority berbeda, jangan blokir antrean transaksi.

### 7.2 Job kritikal & apa yang terjadi bila worker mati tengah malam

| Job | Jadwal | Idempotent? | Kalau worker mati saat jadwal | Mitigasi |
|---|---|---|---|---|
| Tutup buku harian (rekap kas, saldo) | 23:55 tiap hari | **Wajib** (kunci per tanggal) | Rekap tidak jalan → saldo tidak terkunci → laporan pagi kosong | `withoutOverlapping`, kunci per-date, `queue` + retry; job **catch-up**: bila dijalankan siang karena telat, hitung ulang dari transaksi (jangan "hanya jalan sekali"). |
| Reminder piutang jatuh tempo | 08:00 harian | Wajib | Pemilik tidak dikabari piutang jatuh tempo | Cek idempotent + kirim yang belum terkirim (state per piutang), retry. |
| Backup DB (dump + verifikasi) | 01:00 harian | Wajib | Backup harian terlewat → celah RPO | Alert metrik #11 (> 26 jam tanpa backup = page). Backup sebaiknya bukan job di dalam app saja — jalankan juga cron host/CI agar tidak bergantung Redis hidup. |
| Laporan harian ke owner (ringkasan penjualan) | setelah tutup buku | Wajib | Owner tidak dapat ringkasan | Kirim ulang saat worker hidup; jangan kirim ganda. |
| Rekonsiliasi saldo kas | setelah tutup buku | Wajib | Selisih kas tak terdeteksi | Alert metrik #7. |
| Sinkron status transaksi digital pending | tiap 5 menit | Wajib | Transaksi digital menggantung sebagai pending | Job pengawasan: pending > 15 menit → alert (#4). |
| Retensi backup (hapus > 90 hari) | mingguan | Wajib | Bucket menumpuk/biaya naik | Aman untuk telat; alert bila gagal. |

### 7.3 Scheduler

- `schedule:run` dijalankan **tiap menit** (cron host atau container khusus). Jika host mati, jadwal tertinggal → semua job kritikal **harus** bisa mengejar (catch-up) dan idempotent.
- Heartbeat scheduler → monitor (metrik #8); scheduler mati harus **page**, bukan ticket, karena seluruh otomasi berhenti diam-diam.
- `onOneServer()` / `withoutOverlapping()` bila > 1 worker.

---

## 8. Onboarding & migrasi data konter nyata

### 8.1 Import data lama (Excel/produk existing)

1. **Template import** (CSV/XLSX) dengan kolom baku: SKU/barcode, nama, kategori, satuan, harga modal, harga jual, stok awal, stok minimum.
2. **Validasi berlapis** sebelum tulis DB: format angka, duplikat SKU, harga negatif, stok kosong → laporan error per baris, **jangan** separuh-jadi (all-or-nothing per batch atau dengan staging table).
3. **Preview + dry-run**: tampilkan 20 baris pertama + total per kategori sebelum commit. Owner awam harus bisa mengoreksi.
4. Proses di queue untuk file besar; beri progres; simpan file sumber untuk audit.

### 8.2 Verifikasi saldo awal (WAJIB sebelum go-live)

```
Saldo awal harus dihitung owner + diverifikasi sistem, bukan diasumsikan:
1. Hitung total modal stok awal = Σ (qty × harga modal).
2. Hitung saldo kas awal = uang tunai riil yang disetor ke laci/pemilik.
3. Input sebagai ENTRI PEMBUKA (opening balance), bukan sebagai penjualan/pengeluaran palsu.
4. Rekonsiliasi: total aset sistem (kas awal + nilai stok) harus = uang + stok fisik nyata.
5. Cetak & tanda tangan berita acara saldo awal oleh owner (bukti legal sederhana).
```

Jika langkah 5 tidak dilakukan, sengketa "uang tidak cocok" di minggu pertama tidak bisa diselesaikan.

### 8.3 Cut-over plan (paralel)

| Fase | Durasi | Mode | Kriteria lanjut |
|---|---|---|---|
| Shadow/paralel terbatas | 1-2 minggu | Sistem baru diisi **transaksi nyata**, tetapi pembukuan resmi **masih** cara lama (Excel/buku). Bandingkan total harian. | Selisih harian ≤ toleransi (mis. < 1%) selama 3 hari berturut. |
| Paralel penuh | 1 minggu | Sistem = sumber kebenaran; buku lama = pembanding. Kasir latih di jam sepi. | Nol selisih 3 hari; kasir nyaman tanpa pendampingan. |
| Cut-over | 1 hari | Nonaktifkan pembukuan lama (simpan sebagai arsip read-only). | Go-live resmi. |
| Rollback ke cara lama | bila gagal | Simpan data hari itu dari sistem → input ke buku lama | Rekonsiliasi setelah kembali ke sistem. |

**Jangan cut-over pada jam sibuk atau akhir pekan pertama.** Mulai pada hari kerja sepi, dengan 1 orang "pendamping" tersedia.

### 8.4 Training kasir

- 1 sesi 60 menit: buka shift → cari produk → jual tunai → jual utang → catat pulsa → cetak struk → tutup shift.
- 1 halaman cheat-sheet tertempel di meja kasir (langkah + nomor kontak saat error).
- Uji: kasir menjual 3 barang tanpa dibantu, **sebelum** cut-over.

### 8.5 Rollback ke cara lama

Selalu punya jalur pulang: buku/Excel terakhir tetap tersimpan; prosedur manual (§10) berlaku. Rollback data = ekstrak transaksi hari itu dari sistem (export) lalu input ke buku lama; jangan hapus data sistem (biarkan sebagai arsip).

---

## 9. Estimasi biaya bulanan

**Asumsi & catatan (WAJIB dibaca):**
- `[ASUMSI kurs]` USD 1 ≈ Rp16.500; EUR 1 ≈ Rp18.000; IDR 1 ≈ Rp20.000 (kurs IDR→USD dihitung dari sini). Tanggal asumsi 2026-11-25.
- Semua harga bersumber halaman resmi penyedia (URL + tanggal akses), tetapi harga promosi dapat berubah & biaya pajak/VAT bisa berlaku.
- Harga lokal (IDCloudHost) **tidak bisa diverifikasi**: `https://idcloudhost.com/vps/` menolak akses otomatis (Cloudflare challenge) saat audit 2026-11-25 → seluruh angka VPS lokal diberi label `[ASUMSI]`.

### 9.1 Sumber harga terverifikasi (primer)

| Layanan | Harga terverifikasi | URL (akses 2026-11-25) |
|---|---|---|
| DigitalOcean Droplet | 2 GB/1 vCPU/50 GB = **$12/bln**; 4 GB/2 vCPU/80 GB = **$24/bln**; snapshot **$0,06/GB/bln**; backup otomatis 20% (mingguan) / 30% (harian) dari biaya droplet | `https://www.digitalocean.com/pricing/droplets` |
| Supabase (managed Postgres) | Pro **dari $25/bln** (+kompute; Micro $10/bln termasuk). Backup harian 7 hari. **PITR $100/bln per 7 hari retensi** | `https://supabase.com/pricing` |
| Backblaze B2 | **$6,95/TB/bln**, 10 GB pertama gratis, egress gratis 3× storage | `https://www.backblaze.com/cloud-storage/pricing` |
| Cloudflare R2 | **$0,015/GB-bln**, free tier **10 GB** + 1 jt operasi kelas A + 10 jt kelas B, **egress gratis** | `https://developers.cloudflare.com/r2/pricing/` |
| Hetzner Cloud | **dari €5,49/bln** (Regular Performance, excl. VAT); SLA 99,9% | `https://www.hetzner.com/cloud/` |
| Contabo Core VPS | **€5,50/bln** (4 vCPU/8 GB/100 GB SSD, termasuk VAT, kontrak 24 bln) — setara €7,50/-ish untuk 6 vCPU/12 GB; iklan uptime 99,9% | `https://contabo.com/en/vps/` |
| UptimeRobot | Free **$0** (50 monitor, interval 5 menit); Solo **$9-10/bln** (interval 60 s, integrasi Telegram) | `https://uptimerobot.com/pricing/` |
| Sentry | Developer **$0** (1 user); Team **$26/bln** | `https://sentry.io/pricing/` |
| Domain (Rumahweb) | `.my.id` **Rp9.900/thn** (promo); `.biz.id` Rp9.900/thn; `.id` **Rp219.000/thn**; `.com` Rp137.000/thn (promo) | `https://www.rumahweb.com/domain/` |
| Telegram Bot API | **Gratis** | `https://core.telegram.org/bots/api` |
| WhatsApp Cloud API | 1.000 pesan layanan gratis/bulan/nomor, lalu tarif per pesan kategoris per pasar (rate card IDR tersedia) | `https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing` |
| pgBackRest | Open source (MIT), backup/PITR PostgreSQL | `https://pgbackrest.org/` |

### 9.2 Tier A — 1 konter (harga asli + Rp turunan)

| Item | Pilihan | Harga asli | Rp/bulan `[turunan]` |
|---|---|---|---|
| VPS (app+DB+Redis) | Contabo Core VPS 4 vCPU/8 GB | €5,50/bln | ≈ Rp99.000 |
| *alternatif* VPS | DigitalOcean 2 GB/1 vCPU | $12/bln | ≈ Rp198.000 |
| *alternatif* VPS | Hetzner Regular Performance | dari €5,49/bln | ≈ Rp99.000 |
| Backup offsite (dump+WAL) | Cloudflare R2 (masih < 10 GB free tier) | $0 | **Rp0** |
| Snapshot VPS (opsional) | DO snapshot 50 GB | $3/bln | ≈ Rp50.000 |
| Domain | `.my.id` | Rp9.900/thn | ≈ Rp825 |
| SSL | Let's Encrypt | $0 | Rp0 |
| Monitoring uptime | UptimeRobot Free (5 menit) | $0 | Rp0 |
| Error tracking | Sentry Developer (1 user) | $0 | Rp0 |
| Alert kanal | Telegram | $0 | Rp0 |
| Printer struk (amortisasi) | Thermal Bluetooth, one-off ≈ Rp500.000 `[ASUMSI]` | — | ≈ Rp42.000 |
| Kertas thermal (isi) | ≈ Rp150.000/bln `[ASUMSI]` | — | Rp150.000 |
| **TOTAL minimum** | | | **≈ Rp289.000** |
| **TOTAL "aman" (60 s monitor + sentry Team + snapshot + domain .id)** | +Solo $9 + Team $26 + snapshot $3 + domain Rp219k/thn | | **≈ Rp1.063.000** |

Catatan: **hostingnya sangat murah; produk ini tidak akan bangkrut karena VPS.** Biaya kritis sebenarnya adalah waktu 1 developer (bukan di tabel ini).

### 9.3 Tier B — SaaS multi-tenant (perkiraan awal)

| Item | Pilihan | Rp/bulan `[turunan]` |
|---|---|---|
| App node ×2 (HA) | DO 2 GB ×2 | ≈ Rp396.000 |
| Load balancer | DO LB | ≈ Rp198.000 |
| Postgres terkelola | Supabase Pro $25 + Small $15 | ≈ Rp660.000 |
| PITR (opsional, sangat disarankan) | Supabase PITR $100/bln/7 hari | ≈ Rp1.650.000 |
| Redis terkelola | ≈ $15 `[ASUMSI]` | ≈ Rp248.000 |
| Object storage | R2 100 GB | ≈ Rp25.000 |
| Monitoring | UptimeRobot Team $35 | ≈ Rp578.000 |
| Error tracking | Sentry Team $26 | ≈ Rp429.000 |
| Domain + SSL | | ≈ Rp20.000 |
| **TOTAL awal (tanpa PITR)** | | **≈ Rp2.550.000** |
| **TOTAL dengan PITR** | | **≈ Rp4.200.000** |
| WhatsApp API | bertambah sesuai volume tenant (per pesan) | variabel |

**Kapan biaya naik (dan kenapa):**
1. **Koneksi DB** — jumlah koneksi tumbuh linear dengan tenant → butuh PgBouncer + tier kompute lebih besar. Ini yang pertama menabrak batas, bukan CPU.
2. **Volume log** — Log Drain Supabase **$60/drain/bln** + $0,20/juta event (`https://supabase.com/pricing`).
3. **PITR** — lompatan biaya terbesar ($100/bln/7 hari); untuk Tier A tidak dipakai (pakai pgBackRest sendiri, lebih murah).
4. **Egress/penyimpanan file** bila struk/gambar disimpan lama → lifecycle policy + R2 (egress gratis) menekan ini.
5. **Worker** — job per tenant (laporan, reminder) tumbuh linear → pisahkan worker per prioritas.
6. **Domain & branding per tenant** (custom domain $10/domain/bln di Supabase) bila menawarkan white-label.

Biaya per tenant `[ASUMSI]`: ≈ Rp50.000-100.000/bulan pada kepadatan rendah, turun dengan kepadatan (efek skala). Model harga langganan harus di atas angka ini **termasuk** biaya waktu dukungan.

---

## 10. Rencana fallback manual saat sistem mati

Realitas yang harus diakui: **owner tunggal = dia juga "operator server"**. Tidak ada tim on-call. Karena itu rencana harus (a) meminimalkan kebutuhan teknis, (b) tidak bergantung pada orang yang sama untuk dua peran sekaligus (dia sedang melayani pelanggan saat sistem mati).

### 10.1 Klasifikasi & tanggung jawab

| Tingkat | Gejala | Siapa yang bertindak | Target respons |
|---|---|---|---|
| Darurat transaksi | Sistem mati, kasir tidak bisa jualan | Kasir (perhatikan panduan) + owner | **Langsung** aktifkan prosedur kertas |
| Pemulihan | Sistem mati total | Developer/agent via runbook; owner mengabari | MTTR ≤ 30 menit jam buka |
| Rekonsiliasi | Sistem hidup kembali | Owner + kasir | ≤ 24 jam |

### 10.2 Prosedur kertas (dicetak, ditempel di kasir, BUKAN di dalam sistem)

```
FORM TRANSAKSI MANUAL (1 baris per transaksi):
Tanggal | Jam | Nama produk/Jenis (pulsa/nominal) | Harga jual | Jumlah dibayar | Sisa/utang | Nama pelanggan | Kasir

Aturan:
- Setiap transaksi = 1 baris, ditulis DETIK itu, tidak ditunda.
- Pulsa/data: catat nomor tujuan + nominal + harga jual (modal boleh dicatat belakangan oleh owner).
- Uang disimpan terpisah dari kas sistem; hitung fisik saat tutup.
- Struk: tulis manual / pakai nota berkarbon.
```

### 10.3 Setelah pulih — rekonsiliasi (WAJIB, jangan dilewat)

```
1. Ambil form kertas periode mati.
2. Input ulang transaksi ke sistem dengan penanda SUMBER = "manual-recovery"
   (flag agar bisa diaudit & dibedakan dari transaksi normal).
3. Cocokkan: total kas fisik = kas sistem + transaksi manual.
4. Cek utang pelanggan yang tercatat kertas vs sistem → suplemen piutang.
5. Cek stok: kurangi stok manual yang dijual (stock adjustment bertanda alasannya).
6. Bila ada transaksi yang hilang (tidak tercatat di kertas) → jangan rekonstruksi
   dari ingatan; catat sebagai selisih kas (transparan).
7. Tutup rekonsiliasi dengan tanda tangan owner; simpan form kertas sebagai arsip minimal 3 bulan.
```

### 10.4 SLA & ekspektasi yang jujur

- **Tidak ada SLA komersial** pada Tier A (tidak ada yang bisa ditekan secara hukum). Yang ada: target internal (MTTR ≤ 30 menit jam buka, RPO ≤ 5 menit, drill bulanan).
- Tanggung jawab tidak boleh bertumpuk: owner tidak bisa memulihkan server **dan** melayani pelanggan. Karena itu prosedur kertas **harus bisa dijalankan kasir sendiri** tanpa menunggu owner/developer.
- Bila konter bergantung pada pembayaran digital otomatis (Tahap 2), mati = tidak ada pulsa terjual. Sediakan **mode manual: kasir pakai aplikasi/provider HP langsung**, catat di kertas, rekonsiliasi nanti. Vision §5 sudah menyatakan Tahap 1 = pencatatan manual — pertahankan jalur manual ini **selamanya sebagai fallback**, jangan dihapus saat Tahap 2 masuk.

---

## 11. 10 langkah kesiapan berikutnya (urut)

1. **Tetapkan definisi SLA pada jam operasional** (13 jam × 30 = 390 jam): target MTTR ≤ 30 menit, RPO transaksi = 0, dan tulis di `docs/06_DEPLOYMENT/operations-guide.md`.
2. **Pasang CI sejak commit pertama** (lint, typecheck, unit, integration Postgres, migration up+down, build, audit) < 10 menit; wajib `scripts/verify.ps1` exit 0 sebelum merge.
3. **Nyalakan PITR & backup offsite**: Postgres `archive_mode=on` + pgBackRest ke object storage berversi, retensi 7/30/90, dump harian terenkripsi, semua di luar VPS.
4. **Tulis & jalankan restore drill pertama** (§4.4) pada staging; catat RTO/RPO nyata. Ulang bulanan.
5. **Implementasikan zero-downtime migration + rollback 1 perintah**: expand/contract, `CREATE INDEX CONCURRENTLY`, migration lock, tag image eksplisit (tanpa `latest`), feature flag untuk fitur berisiko.
6. **Pasang observability minimum**: log JSON + request-id, `/healthz` + `/readyz`, Sentry, UptimeRobot 60 s dari luar VPS, dan alert Telegram untuk 14 metrik §6.2 (mulai dari #1, #2, #7, #11).
7. **Amankan Redis & queue**: `appendonly yes`, `retry_after > timeout`, idempotency key, failed-jobs alert, job kritikal idempotent + catch-up, heartbeat scheduler.
8. **Tetapkan prosedur fallback kertas + form rekonsiliasi** (§10), cetak, tempel di kasir, dan latih kasir menjalankannya.
9. **Siapkan onboarding nyata**: template import, verifikasi saldo awal (berita acara), cut-over paralel 2-3 minggu, cheat-sheet kasir, rencana rollback ke cara lama.
10. **Tetapkan ambang pindah ke Tier B** (§3.4) di ADR; tunda investasi HA sampai salah satu ambang terlewati. Dokumentasikan keputusan di `DECISION_LOG.md`.

---

## Lampiran A — Kesalahan hari-H yang paling mungkin (adversarial)

| Kejadian | Yang hancur pada setup sekarang | Pencegahan di dokumen ini |
|---|---|---|
| VPS mati jam 10:00 Sabtu | Konter tidak bisa transaksi; tidak ada failover | Alert §6, runbook, prosedur kertas §10 |
| `pg_dump` sukses tapi corrupt | Ketahuan saat butuh → data hilang | Drill restore §4.4 |
| Akun penyedia VPS kena kartu kedaluwarsa → server dihentikan | Seluruh data hilang (snapshot hidup di akun yang sama) | Backup offsite beda akun §4.2 |
| Deploy jam 20:00, migrasi gagal | 500 massal pada jam sibuk | Rilis di luar jam buka §5.3, expand/contract §5.2 |
| Worker mati tengah malam | Tutup buku & reminder tidak jalan, silent | Heartbeat scheduler + failed-job alert §7 |
| Dua kasir jual stok terakhir | Stok minus / penjualan ganda | `FOR UPDATE` + idempotency §2#11, §7.1 |
| Redis restart tanpa AOF | Job hilang, transaksi digital menggantung | `appendonly yes` §7.1 |
| Ransomware/akun dibajak | Backup ikut terhapus | Object lock + versioning §4.2 |
| Owner awam salah hapus data | Tidak bisa dipulihkan | PITR §4.3 + ledger append-only §2#3 |
| Disk penuh karena struk | DB tidak bisa menulis | Object storage + alert disk §2#9, §6.2#9 |

---

## Lampiran B — Ringkasan rekomendasi tegas

- **Untuk 1 konter nyata → pilih Tier A varian A2**: 1 VPS (Contabo/Hetzner/DO) + Postgres dengan WAL archiving + pgBackRest ke object storage berversi + snapshot VPS + UptimeRobot 60 s + alert Telegram + drill restore bulanan. Biaya ≈ Rp289.000-1.063.000/bulan `[turunan]`. **Jangan** tunggu HA.
- **Untuk multi-tenant → jalur Tier B** dengan pemicu eksplisit (§3.4): 2 app node + LB + Postgres terkelola (+PITR) + RLS/`tenant_id`. Biaya ≈ Rp2,55-4,2 juta/bulan `[turunan]` sebelum pertumbuhan volume.
- **Aturan yang tidak boleh dilanggar**: jangan janjikan 99,5% sebagai SLA; janjikan MTTR ≤ 30 menit jam buka + RPO transaksi 0; jangan pernah klaim backup aman tanpa drill; jangan rilis di jam buka; jangan simpan rahasia di `.env` mentah VPS.
