-- infrastructure/postgres/init/01-roles.sql
-- Dijalankan SEKALI oleh entrypoint image postgres:18 saat cluster masih kosong
-- (folder /docker-entrypoint-initdb.d). Sumber aturan: docs/02_SYSTEM_DESIGN/database-design.md §F.
--
-- Kontrak role:
--   konter_migrator : owner tabel, dipakai HANYA oleh proses migrasi (artisan migrate).
--   konter_app      : dipakai aplikasi. NON-superuser, NON-BYPASSRLS, NOCREATEDB,
--                     NOCREATEROLE, bukan owner tabel. Tanpa ini, RLS FORCE bisa
--                     ditembus owner tabel (D-007, database-design.md §F).
--
-- Password TIDAK ditulis di file ini. Diambil dari environment container memakai
-- meta-command psql `\getenv`. Bila variabel tidak ada, inisialisasi GAGAL
-- (entrypoint memakai ON_ERROR_STOP=1) supaya tidak ada cluster dengan role tanpa password.

\set ON_ERROR_STOP on

\getenv migrator_user POSTGRES_USER
\getenv migrator_password POSTGRES_PASSWORD
\getenv app_user KONTER_APP_USER
\getenv app_password KONTER_APP_PASSWORD
\getenv app_db POSTGRES_DB

-- Guard: variabel wajib. `\getenv` menyisakan variabel psql kosong-ada bila env kosong,
-- jadi cek eksplisit lewat blok DO bila nilainya kosong.
\if :{?app_user}
\else
  \echo 'FATAL: KONTER_APP_USER tidak diset'
  SELECT 1/0;
\endif
\if :{?app_password}
\else
  \echo 'FATAL: KONTER_APP_PASSWORD tidak diset'
  SELECT 1/0;
\endif

-- --- Role migrator -------------------------------------------------------
-- Entrypoint image sudah membuat role ini dari POSTGRES_USER/POSTGRES_PASSWORD;
-- dipertegas agar atributnya tidak bergantung default image.
SELECT format('ALTER ROLE %I WITH LOGIN PASSWORD %L CREATEDB NOCREATEROLE NOREPLICATION',
              :'migrator_user', :'migrator_password')
\gexec

-- --- Role aplikasi -------------------------------------------------------
-- CREATE ROLE idempoten (init bisa diulang saat restore/rebuild volume kosong).
SELECT format('CREATE ROLE %I LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS', :'app_user')
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'app_user')
\gexec

-- Password + atribut dipaksa benar setiap kali init berjalan.
SELECT format('ALTER ROLE %I WITH LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS',
              :'app_user', :'app_password')
\gexec

-- --- Hak akses database & schema ----------------------------------------
-- Aplikasi hanya boleh DML data. DDL adalah milik konter_migrator.
SELECT format('GRANT CONNECT ON DATABASE %I TO %I', :'app_db', :'app_user')
\gexec

REVOKE ALL ON SCHEMA public FROM PUBLIC;
REVOKE ALL ON SCHEMA public FROM :"app_user";
GRANT USAGE ON SCHEMA public TO :"app_user";

-- Objek yang dibuat konter_migrator otomatis memberi DML ke konter_app.
ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator_user" IN SCHEMA public
  GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO :"app_user";
ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator_user" IN SCHEMA public
  GRANT USAGE, SELECT ON SEQUENCES TO :"app_user";
ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator_user" IN SCHEMA public
  GRANT EXECUTE ON FUNCTIONS TO :"app_user";

-- Catatan untuk lane backend (@fixer, T12a):
--   * `audit_logs` append-only dijalankan migrator setelah tabel dibuat:
--       REVOKE UPDATE, DELETE ON audit_logs FROM konter_app;
--     (default privilege di atas tetap memberi UPDATE/DELETE, jadi REVOKE wajib
--      eksplisit — lihat D-008 butir 3.)
--   * `SET LOCAL app.tenant_id` tidak butuh GRANT (GUC ber-prefix `app.`), tetapi
--     WAJIB dieksekusi di dalam transaksi (D-007).
--   * Extension baru. Semua extension dipasang di sini oleh superuser (init
--     berjalan sebagai superuser). Setelah extension terpasang, PRODUKSI bisa
--     menjalankan `ALTER ROLE konter_migrator NOSUPERUSER;` + role terpisah untuk
--     extension. JANGAN lakukan sebelum semua extension ada.
