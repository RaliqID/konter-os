# Panduan Deployment Produksi KONTER OS (Tier A2)

Dokumen ini menjadi panduan operasional bagi operator untuk memasang, merilis, dan memulihkan KONTER OS pada satu VPS (Tier A2). Seluruh spesifikasi di bawah mengikat keputusan arsitektur pada `DECISION_LOG.md` (D-002, D-005, D-007, D-012, D-017, D-018, D-019), `AGENTS.md`, `docs/07_REVIEW/04-ops-critique.md` (§3.2 dan §5), `infrastructure/docker-compose.yml`, serta `infrastructure/.env.example`.

## 1. Tujuan, target reliabilitas, dan larangan jendela rilis

KONTER OS berjalan pada satu VPS untuk satu konter nyata (dogfood, D-001) dengan skema siap multi-tenant (`tenant_id` dan RLS aktif sejak migrasi pertama, D-007).

### 1.1 Target reliabilitas resmi (D-012)

Operator dilarang menjanjikan SLA `99,5% 24/7`. Satu VPS memiliki titik kegagalan tunggal sehingga angka rata-rata 24/7 menutupi gangguan jam sibuk. Target operasional yang diukur pada Tier A2 adalah:

| Metrik | Target mengikat | Catatan pengukuran |
|---|---|---|
| MTTR pada jam buka | <= 30 menit | Diukur sejak alert gagal `/readyz` hingga POS menerima transaksi kembali |
| RPO transaksi terkonfirmasi | 0 transaksi | Dijamin oleh `synchronous_commit=on` pada PostgreSQL 18; WAL archiving memberi batas bencana <= 5 menit (lihat `backup-strategy.md`) |
| Jam buka konter | 08:00-21:00 WIB (13 jam/hari) | `[ASUMSI A-7]` wajib dikonfirmasi ke konter pilot |
| Jam cut-off tanggal bisnis | 03:00 WIB | D-019 `[ASUMSI A-7]` |

### 1.2 Larangan keras jendela rilis

Operator **dilarang keras menjalankan deployment, pembaruan image, atau migrasi skema pada jam buka konter (08:00-21:00 WIB)**.

Ketentuan waktu rilis:
- Jendela rilis resmi: di luar 08:00-21:00 WIB, ideal pukul 01:00-03:00 WIB setelah kasir menutup shift dan sebelum cut-off tanggal bisnis 03:00 WIB.
- Hindari rilis pada Jumat malam bila tidak ada operator yang siap menangani rollback hingga pagi berikutnya.
- Gangguan darurat pada jam buka ditangani lewat rollback 1 perintah (§6) atau prosedur transaksi kertas kasir (§7.3), bukan dengan menambal container hidup.

## 2. Topologi Tier A2 dan reverse proxy Caddy

Topologi produksi tahap 1 memakai Tier A2 (`04-ops-critique.md` §3.2): satu VPS dengan Docker Compose, PostgreSQL 18 tanpa PgBouncer (D-018), Redis 7 mode AOF, Caddy untuk terminasi TLS otomatis, backup offsite, dan pemantauan dari luar VPS.

```text
Internet
  -> Cloudflare (DNS, proxy, WAF dasar)
  -> VPS Tunggal (Tier A2, region Asia)
       -> Caddy (port 80/443 publik, TLS Let's Encrypt otomatis, redirect HTTP -> HTTPS)
            |-- /api/*, /sanctum/*  -> konter-api   (127.0.0.1:4242, internal 4242)
            |-- /*                  -> konter-web   (127.0.0.1:4243, internal 4243)
       -> Network Docker: konter_internal (bridge, egress aktif untuk API provider digital)
            |-- postgres (image: postgres:18, tanpa PgBouncer, host loopback 127.0.0.1:5433 -> 5432)
            |-- redis    (image: redis:7-alpine, appendonly yes, host loopback 127.0.0.1:6390 -> 6379)
            |-- api      (Laravel, port internal 4242, role DB: konter_app)
            |-- worker   (php artisan queue:work --tries=3 --backoff=30 --timeout=90)
            |-- scheduler(php artisan schedule:work)
            |-- web      (Next.js + TypeScript, port internal 4243)
  -> Offsite (wajib beda akun dan penyedia dari VPS):
       |-- S3-compatible object storage (Cloudflare R2 / Backblaze B2) dengan Object Lock (WORM)
       |-- WAL archiving kontinu + pg_dump terenkripsi age + anchor harian audit_logs
  -> Monitor Luar VPS:
       |-- UptimeRobot (interval 60 detik) -> webhook -> bot Telegram operator
```

### 2.1 Aturan komponen inti

1. **PostgreSQL 18 dipin eksak (D-017).** Gunakan image resmi `postgres:18` agar fungsi native `uuidv7()` tersedia. Dilarang memakai tag `latest` atau menurunkan versi image tanpa mengubah keputusan di `DECISION_LOG.md`.
2. **Mount volume PostgreSQL 18.** Image `postgres:18` mewajibkan mount volume pada `/var/lib/postgresql`, bukan `/var/lib/postgresql/data` (rujukan: `infrastructure/docker-compose.yml` dan `docker-library/postgres#1259`).
3. **Tanpa PgBouncer di Tier A2 (D-018).** Laravel terhubung langsung ke `postgres:5432` lewat network `konter_internal`. Setiap request tetap mengeksekusi `SET LOCAL app.tenant_id` di dalam transaksi DB agar aman saat PgBouncer mode transaksi ditambahkan pada Tier B.
4. **Redis 7 wajib AOF.** Container `redis:7-alpine` berjalan dengan `--appendonly yes`, `--appendfsync everysec`, `--save ""`, `--maxmemory-policy noeviction`, dan `--protected-mode yes`. Nilai `retry_after` Redis pada konfigurasi queue Laravel (120 detik) wajib lebih besar daripada `--timeout` worker (90 detik) agar job panjang tidak dilepas dan dieksekusi dua kali.
5. **Larangan port 3000, 8080, dan 5000 (`AGENTS.md` §3.3).** Seluruh service memakai port non-standar yang dibaca dari environment:
   - `api` (backend Laravel): `4242` (`BACKEND_BIND=127.0.0.1`)
   - `web` (frontend Next.js): `4243` (`FRONTEND_BIND=127.0.0.1`)
   - `postgres` (host loopback): `5433 -> 5432` (`POSTGRES_BIND=127.0.0.1`)
   - `redis` (host loopback): `6390 -> 6379` (`REDIS_BIND=127.0.0.1`)
6. **Caddy sebagai satu-satunya pintu publik.** Hanya port `80` dan `443` pada Caddy yang terbuka ke internet (atau dibatasi ke rentang IP Cloudflare di firewall host). Port `4242`, `4243`, `5433`, dan `6390` wajib terikat ke `127.0.0.1`.

### 2.2 Konfigurasi referensi Caddy

Simpan berkas ini di `/etc/caddy/Caddyfile` pada host VPS (atau container Caddy terpisah di depan `konter_internal`):

```caddyfile
app.domain-konter.id {
    encode zstd gzip

    header {
        Strict-Transport-Security "max-age=31536000; includeSubDomains"
        X-Content-Type-Options "nosniff"
        X-Frame-Options "DENY"
        Referrer-Policy "strict-origin-when-cross-origin"
    }

    handle /api/* {
        reverse_proxy 127.0.0.1:4242 {
            health_uri /api/v1/health
            health_interval 10s
            health_timeout 3s
        }
    }

    handle /sanctum/* {
        reverse_proxy 127.0.0.1:4242
    }

    handle {
        reverse_proxy 127.0.0.1:4243
    }
}
```

Caddy otomatis mengurus sertifikat Let's Encrypt dan mengarahkan HTTP ke HTTPS. Frontend wajib memanggil jalur relatif `/api/...` atau `window.location.origin` sehingga cookie sesi Sanctum SPA bekerja satu origin tanpa menyimpan bearer token di `localStorage` (D-002).

## 3. Environment variables, rahasia, dan pemisahan role database

Sumber kebenaran daftar variabel berada di `infrastructure/.env.example` (25 kunci wajib yang diverifikasi oleh `scripts/verify.ps1`). Setiap variabel baru wajib ditambahkan ke `infrastructure/.env.example` sebelum masuk ke kode atau compose.

### 3.1 Urutan pengisian environment variables

Siapkan variabel sesuai urutan dependensi dari bawah (infrastruktur data) ke atas (aplikasi dan backup):

| Urutan | Grup | Variabel wajib | Nilai standar / aturan produksi |
|---|---|---|---|
| 1 | PostgreSQL (jaringan & nama DB) | `POSTGRES_BIND`, `POSTGRES_PORT`, `POSTGRES_DB` | `127.0.0.1`, `5433`, `konter`. Dilarang `0.0.0.0`. |
| 2 | PostgreSQL (role migrator) | `POSTGRES_USER`, `POSTGRES_PASSWORD` | `konter_migrator`, sandi acak >= 32 karakter dari secret produksi. |
| 3 | PostgreSQL (role aplikasi) | `POSTGRES_APP_USER`, `POSTGRES_APP_PASSWORD` | `konter_app`, sandi acak >= 32 karakter berbeda dari migrator. |
| 4 | Redis | `REDIS_BIND`, `REDIS_PORT`, `REDIS_DB` | `127.0.0.1`, `6390`, `0`. Aktifkan `--requirepass` via Docker secret di produksi. |
| 5 | Runtime aplikasi | `APP_ENV`, `APP_KEY`, `LOG_LEVEL` | `production`, hasil `php artisan key:generate --show`, `info` atau `warning`. `APP_DEBUG` wajib `false`. |
| 6 | Port & origin internal | `BACKEND_BIND`, `BACKEND_PORT`, `FRONTEND_BIND`, `FRONTEND_PORT` | `127.0.0.1`, `4242`, `127.0.0.1`, `4243`. |
| 7 | Driver sesi, queue, cache | `SESSION_DRIVER`, `QUEUE_CONNECTION`, `CACHE_STORE` | Seluruhnya `redis`. |
| 8 | Backup offsite | `BACKUP_S3_ENDPOINT`, `BACKUP_S3_BUCKET`, `BACKUP_S3_ACCESS_KEY_ID`, `BACKUP_S3_SECRET_ACCESS_KEY`, `BACKUP_AGE_RECIPIENT` | Kredensial bucket S3 terpisah dari VPS; `BACKUP_AGE_RECIPIENT` hanya berisi public key `age` (private key dilarang ada di VPS). |

### 3.2 Aturan penyimpanan rahasia produksi

- Dilarang melakukan commit `.env` berisi rahasia ke git.
- Di produksi, simpan rahasia di Docker secret atau berkas `/etc/konter-os/prod.env` dengan kepemilikan `root:root` dan hak akses `chmod 600`.
- Jangan menaruh rahasia mentah di baris perintah shell atau variabel yang bocor ke log CI dan `docker inspect` tanpa kontrol akses.
- Pasang `requirepass` pada Redis di `docker-compose.prod.yml` dan cocokkan dengan konfigurasi `REDIS_PASSWORD` milik Laravel.

### 3.3 Pemisahan role `konter_migrator` vs `konter_app` (D-005, D-007)

Skrip inisialisasi `infrastructure/postgres/init/01-roles.sql` membuat dua role terpisah saat cluster PostgreSQL kosong pertama kali dijalankan:

| Atribut | `konter_migrator` | `konter_app` |
|---|---|---|
| Peran | Owner seluruh tabel dan objek DDL; hanya dipakai saat menjalankan migrasi (`php artisan migrate`) | Dipakai oleh container `api`, `worker`, dan `scheduler` saat runtime |
| Hak privilege PostgreSQL | `LOGIN CREATEDB NOCREATEROLE NOREPLICATION` (dapat diturunkan menjadi `NOSUPERUSER` setelah seluruh extension terpasang) | `LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS` |
| Hak pada schema `public` | Pemilik penuh (DDL + DML) | Hanya `USAGE` pada schema + DML (`SELECT`, `INSERT`, `UPDATE`, `DELETE`) lewat default privileges |
| Hak pada `audit_logs` | Menjalankan `REVOKE UPDATE, DELETE ON audit_logs FROM konter_app` setelah tabel dibuat | Hanya `SELECT` dan `INSERT`; `UPDATE`/`DELETE` ditolak di level hak akses dan trigger (D-008) |
| Pengaruh terhadap RLS | Owner tabel dapat menembus RLS kecuali dilarang pemakaiannya di aplikasi | Tunduk penuh pada `ENABLE` + `FORCE ROW LEVEL SECURITY` dengan `app.tenant_id` (D-007) |

Verifikasi pemisahan role di PostgreSQL sebelum produksi menerima lalu lintas:

```bash
docker exec konter-postgres psql -U konter_migrator -d konter -c \
  "SELECT rolname, rolsuper, rolbypassrls, rolcreatedb, rolcreaterole FROM pg_roles WHERE rolname IN ('konter_migrator','konter_app');"

docker exec konter-postgres psql -U konter_migrator -d konter -c \
  "SELECT DISTINCT tableowner FROM pg_tables WHERE schemaname = 'public';"
```

Hasil yang wajib muncul:
- `konter_app` bernilai `rolsuper = f`, `rolbypassrls = f`, `rolcreatedb = f`, `rolcreaterole = f`.
- Seluruh tabel di schema `public` dimiliki oleh `konter_migrator`, bukan `konter_app`.

## 4. Strategi migrasi tanpa downtime (expand/contract)

Setiap perubahan skema database pada produksi mengikuti pola empat fase agar container lama dan baru dapat berjalan bersamaan tanpa menghasilkan error 500.

| Fase | Isi perubahan | Urutan eksekusi |
|---|---|---|
| Fase A (Expand) | Tambah kolom baru sebagai `NULL` atau dengan `DEFAULT` ringan; tambah tabel baru; buat index dengan `CREATE INDEX CONCURRENTLY` | Deploy dan jalankan migrasi sendirian sebelum container kode baru naik |
| Fase B (Dual-write) | Deploy kode baru yang menulis ke kolom lama dan kolom baru secara bersamaan, serta membaca dari keduanya | Naikkan image aplikasi baru setelah Fase A sukses |
| Fase C (Backfill) | Isi data historis ke kolom baru secara bertahap (batch 5.000 baris per transaksi dengan jeda singkat), idempoten, dan dapat dilanjutkan dari ID terakhir | Jalankan sebagai job/command terpisah di luar jam sibuk |
| Fase D (Contract) | Terapkan `SET NOT NULL` (setelah seluruh baris terbukti terisi) lalu `DROP COLUMN` kolom lama | Jalankan hanya setelah 100% container kode lama berhenti dan periode pengamatan rollback selesai |

### 4.1 Aturan larangan migrasi

1. Dilarang menjalankan `ADD COLUMN ... NOT NULL` tanpa nilai `DEFAULT` pada tabel aktif.
2. Dilarang menjalankan `ALTER COLUMN ... TYPE` yang menulis ulang tabel penuh pada jam buka.
3. Wajib memakai `CREATE INDEX CONCURRENTLY` pada tabel yang sudah berisi data transaksi (di Laravel, nonaktifkan transaksi otomatis migrasi dengan `public $withinTransaction = false;` pada file migrasi index tersebut).
4. Setiap migrasi wajib memiliki method `down()` yang teruji lolos pada CI (`migrate` diikuti `migrate:rollback` pada DB sementara).
5. Bungkus perintah migrasi produksi dengan lock agar dua proses deploy atau scheduler tidak menjalankan migrasi bersamaan:
   ```bash
   flock -n /var/lock/konter-migrate.lock \
     docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml \
     run --rm \
     -e DB_USERNAME=konter_migrator \
     -e DB_PASSWORD="$(cat /run/secrets/postgres_migrator_password)" \
     api php artisan migrate --force --no-interaction
   ```
6. Perubahan destruktif (`DROP TABLE`, `DROP COLUMN`, `RENAME COLUMN`) wajib memperoleh persetujuan owner produk dan bukti backup pra-migrasi yang sudah terverifikasi.

## 5. Prosedur rilis langkah demi langkah

Semua image produksi wajib memakai tag eksak `<semver>` dan `<git-sha>` (contoh: `konter-api:v0.2.1` dan `konter-api:a1b2c3d`). Dilarang memakai tag `latest` pada berkas compose produksi.

Jalankan langkah berikut berurutan di luar jam buka (01:00-03:00 WIB):

1. **Verifikasi prasyarat kode dan CI.**
   Pastikan seluruh job CI pada commit target berstatus hijau (lint, Larastan >= level 5, `tsc --noEmit`, Pest invariant di PostgreSQL 18 nyata, uji `migrate` + `migrate:rollback`, build frontend, audit dependensi). Catat tag rilis sebelumnya (`PREV_TAG`) dan tag rilis target (`NEW_TAG`).

2. **Periksa ruang disk dan kesehatan stack saat ini.**
   ```bash
   df -h / /var/lib/docker
   docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml ps
   ```
   Hentikan rilis bila pemakaian disk di atas 80% atau container `konter-postgres` / `konter-redis` tidak berstatus `healthy`.

3. **Ambil backup pra-migrasi dan catat posisi WAL.**
   Jalankan dump terenkripsi `age` serta catat LSN WAL terakhir sebelum menyentuh skema (rincian perintah ada di `docs/06_DEPLOYMENT/backup-strategy.md` §3 dan §4):
   ```bash
   docker exec konter-postgres psql -U konter_migrator -d konter -tAc "SELECT pg_current_wal_lsn();"
   ```
   Simpan hasil LSN dan nama berkas dump di log rilis.

4. **Tarik image baru yang sudah di-tag.**
   ```bash
   export APP_TAG="v0.2.1"
   docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml --profile app pull api worker scheduler web
   ```

5. **Jalankan migrasi fase expand menggunakan role `konter_migrator`.**
   ```bash
   flock -n /var/lock/konter-migrate.lock \
     docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml \
     run --rm \
     -e DB_USERNAME=konter_migrator \
     -e DB_PASSWORD="$(cat /run/secrets/postgres_migrator_password)" \
     api php artisan migrate --force --no-interaction
   ```
   Bila langkah ini gagal, hentikan rilis. Kode lama tetap berjalan normal di atas DB.

6. **Naikkan container baru dengan penggantian terukur.**
   Untuk rilis tanpa jeda di single VPS, jalankan instance baru dan pastikan health check mengembalikan HTTP `200` sebelum menghentikan instance lama (atau gunakan upstream failover Caddy dua port saat blue-green aktif). Pada pembaruan standar Tier A2 di jendela 01:00-03:00 WIB:
   ```bash
   docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml --profile app up -d --no-deps api
   curl -fsS http://127.0.0.1:4242/api/v1/health
   docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml --profile app up -d --no-deps worker scheduler web
   ```
   Kirim sinyal berhenti halus pada worker lama (`php artisan queue:restart`) agar job yang sedang berjalan selesai tuntas sebelum container baru mengambil antrean.

7. **Jalankan smoke test 5 alur inti.**
   Verifikasi langsung lewat domain HTTPS produksi memakai akun uji/konter:
   1. Login (verifikasi cookie sesi Sanctum dan tidak ada token di `localStorage`).
   2. Cek health endpoint (`curl -fsS https://app.domain-konter.id/api/v1/health`).
   3. Buka shift kasir dan verifikasi saldo awal laci.
   4. Catat 1 transaksi uji (atau verifikasi halaman `/pos`, `/transactions`, `/products`, `/finance` tanpa error konsol dan status HTTP 500). Di produksi nyata, dilarang menyuntikkan data seeder palsu; bila melakukan transaksi uji, lakukan reversal resmi dengan alasan audit.
   5. Tutup shift dan periksa laporan harian serta entri `audit_logs`.

8. **Pantau log dan metrik selama 15 menit.**
   ```bash
   docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml logs -f --since 15m api worker scheduler web
   ```
   Periksa: tidak ada lonjakan HTTP 5xx, `failed_jobs` bernilai 0, heartbeat `scheduler` tetap aktif, dan tidak ada error koneksi DB/Redis. Jika muncul anomali, jalankan rollback (§6). Jangan menambal kode di dalam container produksi.

## 6. Prosedur rollback terukur

Target waktu rollback kode adalah **<= 5 menit** sejak keputusan rollback diambil.

### 6.1 Rollback kode (1 perintah)

Image `PREV_TAG` tetap tersimpan di host VPS (jangan jalankan `docker image prune -a` segera setelah rilis). Kembalikan seluruh container aplikasi ke tag sebelumnya:

```bash
export APP_TAG="<PREV_TAG>"
docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml --profile app up -d --no-deps api worker scheduler web
```

Verifikasi segera:

```bash
curl -fsS http://127.0.0.1:4242/api/v1/health
docker compose -f infrastructure/docker-compose.yml -f infrastructure/docker-compose.prod.yml ps
```

### 6.2 Kebijakan rollback migrasi skema

- **Jangan menjalankan `php artisan migrate:rollback` saat rollback kode darurat.** Karena migrasi mengikuti pola expand/contract (§4), kode `PREV_TAG` tetap kompatibel dengan kolom/tabel tambahan dari Fase A.
- Menghapus kolom secara tergesa-gesa dapat menghilangkan data yang terlanjur ditulis selama jendela rilis. Biarkan kolom expand tetap ada hingga perbaikan dikirim pada rilis berikutnya.
- Hanya jalankan `migrate:rollback` bila migrasi gagal di tengah fase persiapan sebelum ada data produksi baru yang masuk, dan setelah berkonsultasi dengan log error PostgreSQL.

### 6.3 Rollback data dan feature flag

- **Kerusakan data ≠ rollback kode.** Jika rilis merusak data transaksi atau saldo, lakukan Point-in-Time Recovery (PITR) ke LSN/timestamp pra-rilis yang dicatat pada §5 langkah 3 menggunakan prosedur di `docs/06_DEPLOYMENT/backup-strategy.md`.
- **Feature flag.** Untuk fitur baru berisiko tinggi (seperti integrasi provider digital baru), matikan feature flag terlebih dahulu dalam hitungan detik sebelum memutuskan rollback image penuh. Beri tanggal kedaluwarsa pada setiap flag agar tidak menjadi utang teknis permanen.

## 7. Health check, pemantauan luar, dan respons insiden jam buka

### 7.1 Endpoint health check

- Tahap Gate 2 menyediakan `GET /api/v1/health` (cek konektivitas PostgreSQL + Redis, mengembalikan JSON versi aplikasi tanpa stack trace saat `APP_DEBUG=false`, sesuai `HANDOFF.md` B-6).
- Sebelum memasuki skala multi-tenant penuh, pisahkan menjadi dua peran (`04-ops-critique.md` §5.5): `/healthz` (liveness: proses PHP/HTTP hidup) dan `/readyz` (readiness: koneksi DB, Redis, queue, dan disk sehat).

### 7.2 Alert minimal dari luar VPS

Pasang monitor eksternal (UptimeRobot interval 60 detik) menuju endpoint health produksi dengan webhook ke bot Telegram operator. Jangan menaruh satu-satunya monitor di dalam VPS yang sama.

Ambang alert prioritas (hanya 2 tingkat: **Page** = tangani segera, **Ticket** = tangani pekan ini):

| Kondisi | Ambang | Tingkat |
|---|---|---|
| Endpoint health gagal dari luar VPS | 2 kali berturut-turut (interval 60 detik) | Page (Telegram) |
| Rasio transaksi gagal (`sale_failed` / `payment_failed`) | > 1% selama 5 menit | Page (Telegram + Sentry) |
| Heartbeat scheduler `schedule:work` berhenti | > 5 menit tanpa detak | Page (Telegram) |
| Tidak ada backup offsite tercatat | > 26 jam | Page (Telegram) |
| Tidak ada transaksi sama sekali pada jam 10:00 di hari buka | 0 transaksi | Page (Telegram) |
| Selisih kas saat tutup buku tidak nol | `variance != 0` | Ticket mendesak (Telegram) |
| Pemakaian disk VPS | > 80% | Ticket |
| Umur restore drill terakhir | > 45 hari | Ticket |

### 7.3 Respons insiden pada jam buka (target MTTR <= 30 menit)

1. **Menit 0-2 (Aktivasi fallback kasir).** Begitu kasir melaporkan sistem tidak bisa diakses atau alert Page masuk, kasir langsung beralih ke **Form Transaksi Manual** (kertas tercetak yang ditempel di meja kasir: tanggal, jam, produk/pulsa, harga jual, dibayar, sisa/utang, pelanggan, kasir). Kasir tidak perlu menunggu operator server.
2. **Menit 2-10 (Triase cepat).** Operator memeriksa status container (`docker compose ps`), disk (`df -h`), log `api`/`postgres`/`redis`, dan konektivitas Caddy.
3. **Menit 10-25 (Pemulihan).**
   - Jika container crash atau hang: restart service terkait (`docker compose restart <service>`) dan cek penyebab OOM/disk.
   - Jika gangguan muncul pascarilis terakhir: eksekusi rollback 1 perintah (§6.1).
   - Jika VPS mati total atau DB corrupt: aktifkan runbook pemulihan bencana di `docs/06_DEPLOYMENT/backup-strategy.md`.
4. **Menit 25-30 (Verifikasi).** Pastikan endpoint health mengembalikan HTTP 200 dan kasir berhasil membuka POS kembali.
5. **Pascapulih (maksimal 24 jam).** Owner dan kasir memasukkan ulang catatan form kertas dengan penanda sumber `manual-recovery`, mencocokkan fisik laci, menyesuaikan stok dengan alasan audit, dan mengarsipkan kertas minimal 3 bulan.

## 8. Pemicu migrasi dari Tier A2 ke Tier B

Jangan membangun arsitektur multi-node atau memasang PgBouncer sebelum salah satu ambang berikut tercapai (`04-ops-critique.md` §3.4 dan D-018):

1. Jumlah tenant aktif melebihi 10 konter.
2. Terjadi outage tunggal lebih dari 2 jam yang memicu komplain lebih dari 1 tenant.
3. Produk mulai menjual langganan komersial yang menuntut ketersediaan tinggi.
4. Uji beban membuktikan jumlah transaksi serentak melampaui kapasitas 1 VPS atau batas koneksi PostgreSQL (`max_connections=100`).
5. Konter mulai mengoperasikan multi-cabang serentak.

Saat berpindah ke Tier B (2 app node + load balancer + PostgreSQL terkelola + PgBouncer transaction mode), operator wajib membuktikan `RlsBypassTest` lolos pada konfigurasi PgBouncer nyata sebelum trafik produksi diarahkan (D-018).

## 9. Daftar prasyarat artefak produksi

Saat dokumen ini disusun pada tahap Gate 2, status berkas infrastruktur di repositori adalah sebagai berikut:

| Artefak | Status saat ini | Keterangan |
|---|---|---|
| `infrastructure/docker-compose.yml` | Tersedia dan valid | Profil default menjalankan `postgres:18` dan `redis:7-alpine`; profil `app` berisi placeholder `api`, `worker`, `scheduler`, `web` |
| `infrastructure/.env.example` | Tersedia (25 kunci wajib) | Lulus verifikasi `scripts/verify.ps1` |
| `infrastructure/postgres/init/01-roles.sql` | Tersedia | Menginisialisasi `konter_migrator` dan `konter_app` |
| `backend/Dockerfile` & `frontend/Dockerfile` | Belum dibuat | Dijadwalkan pada lane backend dan frontend sebelum build image produksi |
| `infrastructure/docker-compose.prod.yml` | Belum dibuat | Override produksi untuk Docker secrets, Redis `--requirepass`, image tag eksak, dan WAL archiving (`backup-strategy.md` §4) |
| `/etc/caddy/Caddyfile` | Referensi di §2.2 | Dipasang pada host VPS saat provisi server produksi |
| `GET /api/v1/health` | Antrean Gate 2 (B-6) | Menjadi target health check Caddy dan UptimeRobot |
