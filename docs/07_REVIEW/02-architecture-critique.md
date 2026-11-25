# 02 — Architecture & Data Critique (KONTER OS)

> Lane: @oracle (read-only) · 2026-11-25 · Sumber: `docs/00_DISCOVERY/vision-input.md`
> Skill: database-master, system-design, payments, ddia-systems, architecture-review, migration-safety, supabase-postgres
> Klaim DB diverifikasi web (URL di §11 + Kontrak laporan).

---

## 1. Verdict ringkas

**Skor: 4/10.**

Visi benar (problem nyata, snapshot harga, stock_movements-as-history, DECIMAL, transaksi DB), tapi **model keuangannya cacat fundamental**: `financial_entries` + `cash_accounts` + `expenses` adalah *single-entry*, dan single-entry tidak bisa direkonsiliasi — omzet, HPP, piutang, dan saldo kas tidak akan pernah menutup setelah 6 bulan. `stock_movements` sebagai satu-satunya sumber histori benar, tapi tanpa *cost layer* (lot/average per movement) HPP tidak reproducible saat harga modal berubah. Skema belum punya `tenant_id`/`branch_id`/RLS padahal §14 menargetkan SaaS multi-tenant — retrofit ini mahal dan berdarah (backfill PK komposit + policy RLS ke puluhan tabel di data produksi). Konkurensi, idempotency, dan outbox hanya disebut sebagai tujuan di §11 tanpa mekanisme tabel. Fondasi UI/UX dan roadmap wajar; yang harus diperbaiki sebelum satu baris kode adalah **ledger, costing, tenant, dan presisi uang**.

---

## 2. Risiko arsitektural terbesar

| # | Severity | Bukti (section) | Dampak jangka panjang | Perbaikan |
|---|---|---|---|---|
| R1 | **CRITICAL** | §8 domain `financial_entries`, `cash_accounts`; §6 Workflow C "financial ledger" | Single-entry. Tidak ada pasangan debit/kredit. Saldo kas, piutang, dan laba tidak akan rekonsiliasi; tutup buku mustahil; audit pajak gagal | Ganti ke double-entry: `accounts` + `journal_entries` + `journal_lines` (§4). `cash_accounts` jadi register kas fisik/bank, bukan ledger |
| R2 | **CRITICAL** | §8 "arah jangka panjang SaaS multi-tenant" (§14 Stage 3) | Tanpa `tenant_id` di semua tabel + RLS, onboarding tenant ke-2 = migrasi PK, backfill, rewrite semua query, risiko kebocoran data antar tenant | Tambah `tenant_id` sekarang di setiap tabel + RLS + index lead `tenant_id` (§8) |
| R3 | **HIGH** | §8 prinsip 6 `stock_movements`; §11 "harga produk berubah" | Movement mencatat qty tapi tak menyimpan *unit_cost saat movement* → HPP berubah retroaktif saat MAC berubah; laporan lama ≠ laporan rerun | Kolom `unit_cost` + `cost_layer_id` di `stock_movements`; biaya masuk dibekukan saat movement dibuat (§4) |
| R4 | **HIGH** | §8 prinsip 2 "DECIMAL" tanpa presisi; §8 "UUID/ID konsisten" | Presisi tak ditetapkan → `numeric` default berbeda-beda per kolom; float bocor lewat JSON/JS `Number` | Tetapkan `numeric(19,2)` uang, `numeric(19,4)` unit cost, `numeric(18,3)` qty; uang lintas-wire = string (§7) |
| R5 | **HIGH** | §11 "Dua kasir jual stok terakhir", "double-click", "transaksi pulsa pending" | Mekanisme konkurensi/idempotency tak ada tabelnya. `SELECT` biasa = lost update; retry = double stock out | Lock terurut + `idempotency_keys` unik + `outbox_events` (§7) |
| R6 | **HIGH** | §11 "Pegawai mengubah transaksi → audit trail"; §8 prinsip 5 | Tanpa append-only + closed-period lock, transaksi periode lama bisa diubah diam-diam → laporan dipalsukan | `audit_logs` append-only (trigger block UPDATE/DELETE) + `period_closes` (§11) |
| R7 | **MEDIUM** | §8 prinsip 7 "pisahkan status transaksi dari status pembayaran" | Baru 2 status; fulfillment (fisik/digital/jasa) dan reversal belum dipisah → status ambigu di query | 4 kolom status + state machine (§6) |
| R8 | **MEDIUM** | §8 snapshot harga jual & modal saja | Snapshot komisi/biaya provider digital, pajak, kurva diskon tak dibekukan → profit digital drift | Kolom snapshot di `transaction_items`/`digital_transactions` (§4) |
| R9 | **MEDIUM** | §4 "modular monolith", §8 stack | Laravel+Next = 2 bahasa, 2 toolchain, 2 container. Boundary modul tak didefinisikan → big ball of mud | Boundary modul + larangan cross-module join (§9) |
| R10 | **LOW** | §15 Q3/Q5 belum diputuskan | Offline-first dipilih belakangan = arsitektur berubah besar (client ID, conflict resolution) | Kunci "online-first" sekarang; offline hanya read-cache (§9) |

---

## 3. Keputusan arsitektur yang harus dikunci sekarang (ADR-style)

### ADR-001 — Double-entry ledger sebagai sumber kebenaran keuangan

- **Decision**: Semua pergerakan nilai dicatat sebagai `journal_entries` + `journal_lines` (double-entry). `cash_accounts` hanya register kas fisik/bank.
- **Context**: §6 "jangan hitung saldo kas hanya dari penjumlahan transaksi penjualan". Single-entry `financial_entries` tak bisa menutup debit=kredit.
- **Options**: (a) single-entry + tabel saldo agregat; (b) double-entry penuh; (c) event-sourcing ledger.
- **Chosen**: **(b) double-entry penuh.** (c) overkill untuk MVP.
- **Consequences**: Semua modul (POS, purchasing, expenses, piutang, utang, digital) WAJIB posting jurnal. Sedikit lebih banyak kode write path. Dapat: saldo selalu balance by construction, trial balance gratis, tutup buku nyata, audit trail. Trade-off jujur: perlu chart-of-accounts dan disiplin posting; jika tim lupa posting salah satu sisi, transaksi DB gagal (baik) — bukan diam-diam salah.

### ADR-002 — Presisi uang eksak

- **Decision**: `numeric(19,2)` untuk uang (IDR, 2 desimal untuk headroom), `numeric(19,4)` untuk unit cost, `numeric(18,3)` untuk qty. Pembulatan **half-up ke 2 desimal** saat posting jurnal. Uang lintas API = **string**, bukan number.
- **Context**: §8 prinsip 2 "DECIMAL bukan floating point" tapi tanpa presisi eksak.
- **Options**: (a) BIGINT minor units; (b) numeric(19,2); (c) numeric bebas.
- **Chosen**: **(b).** `numeric` = desimal eksak (bukan float), aman untuk akuntansi; BIGINT minor units kaku karena unit cost MAC butuh sub-rupiah.
- **Consequences**: JSON harus string (JS `Number` tidak aman untuk desimal; `Number.MAX_SAFE_INTEGER = 9_007_199_254_740_991` aman untuk integer tapi float biner rusak untuk 0.1+0.2 → off-by-one-sen). FE parse via decimal lib.

### ADR-003 — Multi-tenant shared-schema + RLS sekarang

- **Decision**: Satu database, satu schema, `tenant_id` di setiap tabel + PostgreSQL RLS. Bukan schema-per-tenant.
- **Context**: §14 Stage 3 SaaS; §15 Q3.
- **Options**: (a) schema-per-tenant; (b) DB-per-tenant; (c) shared + RLS.
- **Chosen**: **(c).** Migrasi terpusat, biaya operasional rendah, RLS memberi isolasi baris.
- **Consequences**: Wajib set `app.tenant_id` per request (koneksi pooled → risiko leak, lihat §8). Butuh test RLS khusus. Retrofit nanti = mahal; biaya sekarang = satu kolom + satu policy per tabel.

### ADR-004 — Metode biaya: Moving Average Cost + Specific Identification untuk IMEI

- **Decision**: **MAC (perpetual weighted average)** untuk aksesoris/consumable. **Specific identification** (cost per serial/IMEI) untuk HP/device ber-IMEI.
- **Context**: §8 "harga modal" tunggal; §5A produk fisik punya IMEI.
- **Options**: (a) FIFO; (b) MAC; (c) LIFO (dilarang PSAK/IFRS); (d) specific ID.
- **Chosen**: **(b) + (d).** LIFO dilarang standar akuntansi — coret. FIFO lebih tepat secara teori tapi beban maintenance layer besar; MAC cukup dan mudah rekonsiliasi.
- **Consequences**: HPP aksesoris halus (rata-rata bergerak). Device IMEI pakai cost persis pembelian. Trade-off: MAC mencampur batch → margin per unit aksesoris tidak persis, tapi total HPP benar. Migrasi MAC→FIFO nanti = rebuild `stock_lots` + recompute HPP historis → **jangan ganti setelah produksi** (§4 strategi).

### ADR-005 — Modular monolith dengan boundary modul tegas

- **Decision**: Laravel modular monolith, modul = namespace + folder terpisah, komunikasi antar-modul **via service/event, bukan join DB lintas modul**.
- **Context**: §8, §4.
- **Options**: (a) microservices; (b) monolith terstruktur; (c) monolith tanpa boundary.
- **Chosen**: **(b).** (a) kompleksitas tak perlu; (c) → big ball of mud (§9).
- **Consequences**: Disiplin impor + larangan join lintas modul; trade-off: sedikit overhead abstraksi, tapi migrasi ke service terpisah nanti murah.

### ADR-006 — Online-first; offline hanya read-cache

- **Decision**: MVP **online-first**. PWA meng-cache data baca + draft lokal yang **wajib divalidasi ulang** saat online. Tidak ada offline write untuk stok/pembayaran.
- **Context**: §15 Q2/Q4.
- **Options**: (a) offline-first penuh; (b) online-first + read-cache; (c) murni online.
- **Chosen**: **(b).**
- **Consequences**: Menghindari double-spend stok, clock skew, dan conflict resolution yang tidak bisa diselesaikan tanpa server (lihat §9). Trade-off jujur: kasir tidak bisa jual saat internet mati.

---

## 4. Model data & ledger (DDL ringkas + alasan)

Postgres 18: `uuidv7()` native (time-ordered, ramah B-tree) — pakai untuk PK. Pada PG<18 pakai ekstensi `pg_uuidv7` [PERLU VERIFIKASI target versi host]. Semua tabel operasional punya `tenant_id`; tabel operasional-cabang punya `branch_id`.

```sql
-- ============ TENANCY & ORG ============
CREATE TABLE tenants (
  id          uuid PRIMARY KEY DEFAULT uuidv7(),
  name        text NOT NULL,
  created_at  timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE branches (
  id          uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  name        text NOT NULL,
  timezone    text NOT NULL DEFAULT 'Asia/Jakarta',
  is_active   boolean NOT NULL DEFAULT true,
  created_at  timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX idx_branches_tenant ON branches (tenant_id);

-- ============ CHART OF ACCOUNTS (COA) ============
CREATE TYPE account_type AS ENUM
  ('asset','liability','equity','revenue','contra_revenue','expense');
CREATE TABLE accounts (
  id          uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  code        text NOT NULL,               -- '1101','4001'
  name        text NOT NULL,
  type        account_type NOT NULL,
  is_cash     boolean NOT NULL DEFAULT false,  -- akun kas/bank
  created_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, code)
);
CREATE INDEX idx_accounts_tenant_type ON accounts (tenant_id, type);

-- Register kas fisik/bank; tiap kas = 1 akun COA bertipe asset.
CREATE TABLE cash_accounts (
  id            uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  branch_id     uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
  account_id    uuid NOT NULL REFERENCES accounts(id) ON DELETE RESTRICT,
  name          text NOT NULL,             -- 'Kas Laci 1','BCA Operasional'
  kind          text NOT NULL CHECK (kind IN ('cash','bank','ewallet')),
  is_active     boolean NOT NULL DEFAULT true,
  created_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, branch_id, name)
);
CREATE INDEX idx_cash_accounts_branch ON cash_accounts (tenant_id, branch_id);

-- ============ JURNAL (DOUBLE-ENTRY) ============
CREATE TYPE journal_source AS ENUM
  ('sale','purchase','expense','receivable_payment','payable_payment',
   'cash_transfer','cash_opname','digital','service','manual','reversal');
CREATE TABLE journal_entries (
  id               uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  branch_id        uuid REFERENCES branches(id) ON DELETE RESTRICT,
  entry_no         bigint NOT NULL,        -- nomor urut per tenant
  entry_date       date NOT NULL,
  source_type      journal_source NOT NULL,
  source_id        uuid,                    -- FK longgar ke transaksi sumber
  description      text NOT NULL,
  reverses_entry_id uuid REFERENCES journal_entries(id) ON DELETE RESTRICT,
  posted_at        timestamptz NOT NULL DEFAULT now(),
  posted_by        uuid NOT NULL,
  UNIQUE (tenant_id, entry_no)
);
CREATE INDEX idx_je_tenant_date   ON journal_entries (tenant_id, entry_date);
CREATE INDEX idx_je_tenant_branch_date ON journal_entries (tenant_id, branch_id, entry_date);
CREATE INDEX idx_je_source        ON journal_entries (tenant_id, source_type, source_id);

CREATE TABLE journal_lines (
  id           uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id    uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  entry_id     uuid NOT NULL REFERENCES journal_entries(id) ON DELETE RESTRICT,
  line_no      smallint NOT NULL,
  account_id   uuid NOT NULL REFERENCES accounts(id) ON DELETE RESTRICT,
  debit        numeric(19,2) NOT NULL DEFAULT 0 CHECK (debit >= 0),
  credit       numeric(19,2) NOT NULL DEFAULT 0 CHECK (credit >= 0),
  memo         text,
  -- satu baris hanya salah satu sisi
  CONSTRAINT chk_line_one_side CHECK (debit = 0 OR credit = 0),
  CONSTRAINT chk_line_nonzero  CHECK (debit <> 0 OR credit <> 0),
  UNIQUE (entry_id, line_no)
);
CREATE INDEX idx_jl_entry   ON journal_lines (entry_id);
CREATE INDEX idx_jl_account ON journal_lines (tenant_id, account_id);

-- Enforce sum(debit)=sum(credit) per entry, dicek saat COMMIT (deferrable).
CREATE OR REPLACE FUNCTION assert_entry_balanced() RETURNS trigger
LANGUAGE plpgsql AS $$
DECLARE d numeric(19,2); c numeric(19,2); e uuid;
BEGIN
  e := COALESCE(NEW.entry_id, OLD.entry_id);
  SELECT COALESCE(SUM(debit),0), COALESCE(SUM(credit),0)
    INTO d, c FROM journal_lines WHERE entry_id = e;
  IF d <> c THEN
    RAISE EXCEPTION 'Journal entry % tidak balance: debit=% credit=%', e, d, c;
  END IF;
  RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER trg_entry_balanced
  AFTER INSERT OR UPDATE OR DELETE ON journal_lines
  DEFERRABLE INITIALLY DEFERRED
  FOR EACH ROW EXECUTE FUNCTION assert_entry_balanced();
```

**Saldo kas: derived vs cached.** Sumber kebenaran = `SUM(journal_lines)` per akun. Untuk performa, tambah tabel cache + reconciler:

```sql
CREATE TABLE account_balances (            -- CACHE, bukan sumber kebenaran
  tenant_id   uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  account_id  uuid NOT NULL REFERENCES accounts(id) ON DELETE RESTRICT,
  balance     numeric(19,2) NOT NULL DEFAULT 0,
  updated_at  timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, account_id)
);
```

Cache di-update dalam transaksi yang sama saat posting jurnal. **Drift detector** (job harian):

```sql
SELECT b.account_id, b.balance,
       COALESCE(SUM(l.debit - l.credit),0) AS derived
FROM account_balances b
LEFT JOIN journal_lines l
  ON l.account_id = b.account_id AND l.tenant_id = b.tenant_id
GROUP BY b.account_id, b.balance
HAVING b.balance <> COALESCE(SUM(l.debit - l.credit),0);
-- HARUS 0 baris. Ada baris = drift.
```

**Piutang & Utang.**

```sql
CREATE TABLE receivables (
  id             uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  customer_id    uuid NOT NULL,
  source_type    text NOT NULL CHECK (source_type IN ('sale','manual')),
  source_id      uuid,
  amount         numeric(19,2) NOT NULL CHECK (amount > 0),
  paid_amount    numeric(19,2) NOT NULL DEFAULT 0 CHECK (paid_amount >= 0),
  due_date       date,
  status         text NOT NULL DEFAULT 'open'
                 CHECK (status IN ('open','partial','paid','written_off')),
  created_at     timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT chk_ar_not_overpaid CHECK (paid_amount <= amount)
);
CREATE INDEX idx_ar_tenant_status_due ON receivables (tenant_id, status, due_date);
CREATE INDEX idx_ar_tenant_cust        ON receivables (tenant_id, customer_id);

CREATE TABLE receivable_payments (
  id             uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  receivable_id  uuid NOT NULL REFERENCES receivables(id) ON DELETE RESTRICT,
  cash_account_id uuid NOT NULL REFERENCES cash_accounts(id) ON DELETE RESTRICT,
  amount         numeric(19,2) NOT NULL CHECK (amount > 0),
  paid_at        timestamptz NOT NULL DEFAULT now(),
  journal_entry_id uuid REFERENCES journal_entries(id) ON DELETE RESTRICT
);
CREATE INDEX idx_arp_receivable ON receivable_payments (tenant_id, receivable_id);

CREATE TABLE payables (
  id             uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  supplier_id    uuid NOT NULL,
  source_type    text NOT NULL CHECK (source_type IN ('purchase','manual')),
  source_id      uuid,
  amount         numeric(19,2) NOT NULL CHECK (amount > 0),
  paid_amount    numeric(19,2) NOT NULL DEFAULT 0 CHECK (paid_amount >= 0),
  due_date       date,
  status         text NOT NULL DEFAULT 'open'
                 CHECK (status IN ('open','partial','paid','void')),
  created_at     timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT chk_ap_not_overpaid CHECK (paid_amount <= amount)
);
CREATE INDEX idx_ap_tenant_status_due ON payables (tenant_id, status, due_date);

CREATE TABLE payable_payments (
  id             uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  payable_id     uuid NOT NULL REFERENCES payables(id) ON DELETE RESTRICT,
  cash_account_id uuid NOT NULL REFERENCES cash_accounts(id) ON DELETE RESTRICT,
  amount         numeric(19,2) NOT NULL CHECK (amount > 0),
  paid_at        timestamptz NOT NULL DEFAULT now(),
  journal_entry_id uuid REFERENCES journal_entries(id) ON DELETE RESTRICT
);
CREATE INDEX idx_app_payable ON payable_payments (tenant_id, payable_id);
```

Transfer antar kas = **satu** `journal_entries` dengan 2 baris (credit kas sumber, debit kas tujuan). Tidak ada tabel terpisah — itu invariant double-entry.

**Inventori & costing.**

```sql
CREATE TABLE products (
  id            uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  sku           text NOT NULL,
  name          text NOT NULL,
  category_id   uuid,
  kind          text NOT NULL CHECK (kind IN ('goods','digital','service')),
  track_serial  boolean NOT NULL DEFAULT false,
  is_active     boolean NOT NULL DEFAULT true,
  created_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, sku)
);

-- Cost layer: MAC (satu baris per produk) atau lot (track_serial=true)
CREATE TABLE stock_lots (
  id            uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  product_id    uuid NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
  serial_no     text,                    -- IMEI/SN bila track_serial
  qty_in        numeric(18,3) NOT NULL CHECK (qty_in > 0),
  qty_remaining numeric(18,3) NOT NULL CHECK (qty_remaining >= 0),
  unit_cost     numeric(19,4) NOT NULL CHECK (unit_cost >= 0),
  received_at   timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT chk_lot_remain CHECK (qty_remaining <= qty_in),
  UNIQUE (tenant_id, product_id, serial_no)
);
CREATE INDEX idx_lots_product ON stock_lots (tenant_id, product_id);

-- Append-only history. unit_cost dibekukan saat movement dibuat.
CREATE TABLE stock_movements (
  id            uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  branch_id     uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
  product_id    uuid NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
  lot_id        uuid REFERENCES stock_lots(id) ON DELETE RESTRICT,
  qty_change    numeric(18,3) NOT NULL CHECK (qty_change <> 0), -- +masuk / -keluar
  unit_cost     numeric(19,4) NOT NULL CHECK (unit_cost >= 0),  -- snapshot biaya
  reason        text NOT NULL CHECK (reason IN
                 ('sale','purchase','return_in','return_out','adjustment',
                  'opname','transfer_in','transfer_out','damage')),
  ref_type      text,
  ref_id        uuid,
  occurred_at   timestamptz NOT NULL DEFAULT now(),
  created_by    uuid NOT NULL
);
CREATE INDEX idx_sm_product_time ON stock_movements (tenant_id, product_id, occurred_at);
CREATE INDEX idx_sm_branch_time  ON stock_movements (tenant_id, branch_id, occurred_at);
CREATE INDEX idx_sm_ref          ON stock_movements (tenant_id, ref_type, ref_id);

-- Cache saldo stok (derived dari stock_movements; drift detector di §10)
CREATE TABLE product_stock (
  tenant_id    uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  branch_id    uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
  product_id   uuid NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
  qty_on_hand  numeric(18,3) NOT NULL DEFAULT 0,
  avg_cost     numeric(19,4) NOT NULL DEFAULT 0,
  PRIMARY KEY (tenant_id, branch_id, product_id)
);
```

**Alasan**: `stock_movements` tetap sumber tunggal sebagai history (sesuai §8 prinsip 6), tapi `unit_cost` per movement membekukan biaya → HPP reproducible. `product_stock` murni cache untuk query cepat + drift detector.

**Migrasi MAC → metode lain (kalau terpaksa)**: (1) freeze writes / maintenance window; (2) rebuild `stock_lots` dari urutan `stock_movements` historis; (3) recompute HPP tiap `transaction_items` dari lot baru; (4) tulis ulang `journal_lines` COGS (butuh reversal + re-post jurnal terkoreksi, TIDAK update in-place). **Jangan lakukan setelah produksi.** Kunci metode di ADR-004 sekarang.

**Keputusan strategis (bukan placeholder)**: pilih **cutover vs running balance** — rekomendasi: **hitung HPP per transaksi dari `stock_movements.unit_cost`, jangan recompute dari `product_stock.avg_cost` yang bisa berubah**. Ini menghindari revaluasi tak sengaja.

---

## 5. Definisi metrik keuangan (rumus + sumber data + edge case)

Semua metrik **dikunci** di sini. Tidak boleh ada agent mengarang definisi sendiri.

| Metrik | Rumus eksak | Sumber data | Edge case |
|---|---|---|---|
| Omzet Bruto | `Σ (qty × unit_price)` untuk transaksi `type=sale`, `reversal_status='none'` | `transaction_items` (snapshot `unit_price`) | Retur tidak masuk; transaksi ter-reversal di-exclude |
| Diskon | `Σ transaction_items.line_discount + transactions.invoice_discount` | `transaction_items`, `transactions` | Diskon invoice dialokasikan proporsional per baris untuk laporan per-produk |
| **Omzet Neto (Revenue)** | `Omzet Bruto − Diskon − Nilai Retur` | `transaction_items` | Retur = baris negatif, bukan UPDATE |
| HPP Barang | `Σ (qty × unit_cost_snapshot)` | `transaction_items.unit_cost` | Harga modal berubah **tidak** mengubah HPP transaksi lama (snapshot) |
| HPP Digital | `Σ digital_transactions.provider_cost` | `digital_transactions` | Pulang status `failed` = tidak ada revenue & tidak ada HPP; `pending` = belum diakui |
| HPP Jasa | `Σ service_items.direct_material_cost` | `service_items` | Jasa tanpa material = 0; profit jasa = harga jasa penuh |
| Biaya Kirim Keluar | expense (bukan HPP) | `expenses` | Jika ditagih ke pembeli → masuk **Other Income**, bukan omzet barang |
| **Gross Profit** | `Revenue − HPP (barang+digital+jasa) − Biaya Kirim Keluar` | jurnal akun `revenue` − akun `cogs` − `shipping` | Jika biaya kirim = expense, formula ini yang dipakai (konsisten) |
| **Net Profit** | `Gross Profit − Operating Expenses` | `expenses` + `journal_lines` akun `expense` | PPN **bukan** expense (pass-through liability) |
| PPN Keluaran (output tax) | `Σ tax_amount` ke akun liability `PPN Keluaran` | `transactions.tax_amount`, `journal_lines` | PPN tidak menambah revenue; saat disetor kurangi liability kas |
| **Arus Kas** | `Σ (debit−credit)` akun `is_cash`, diklasifikasi operasi/investasi/pendanaan | `journal_lines` join `accounts` | Transfer antar kas **net = 0** secara total; tampil per akun |
| **Saldo Kas** | `Σ (debit−credit)` akun kas sampai tanggal | `journal_lines` | Include pembayaran piutang, bayar supplier, opname — bukan hanya penjualan (§6 Workflow C) |
| Piutang Beredar | `Σ (receivables.amount − paid_amount)` status `open/partial` | `receivables` | Aging 30/60/90 dari `due_date` |

**Edge case kunci:**
- **Diskon**: dua level (line vs invoice). Untuk laporan profit per produk, alokasikan diskon invoice proporsional `line_gross / invoice_gross`, round half-up, selisih pembulatan dibebankan ke baris terbesar (hindari cent-loss).
- **Retur**: selalu baris negatif baru (`return_out` stock movement + jurnal reversal), bukan `UPDATE`. Stok kembali via `stock_movements` baru.
- **Jasa tanpa stok**: `kind='service'`, tidak menyentuh `product_stock`, tapi tetap posting jurnal (debit kas, credit revenue jasa; debit HPP jasa, credit material).
- **Produk digital tanpa stok**: `kind='digital'`, tidak ada `stock_movements`. Revenue = harga jual, HPP = `provider_cost`. Komisi provider = komponen HPP atau expense terpisah — **kunci**: masuk HPP digital.
- **PPN**: tarif **configurable per tenant**, default PPN Indonesia [PERLU VERIFIKASI tarif berlaku 2026; terakhir 11% sejak Apr 2022]. Jangan hardcode. Inclusive vs exclusive: kunci **exclusive** (PPN ditambahkan di atas harga jual, ditampilkan terpisah).

---

## 6. State machine (transaksi/pembayaran/fulfillment/reversal)

Empat sumbu independen. Jangan digabung dalam satu kolom.

### 6a. Status transaksi (lifecycle)

```
draft → confirmed → completed
  ↘ voided
```

Aturan: `draft` (keranjang, belum posting). `confirmed` (stok + jurnal ter-posting). `completed` (selesai/diambil). `voided` hanya legal dari `draft`. **Setelah `confirmed`, pembatalan = reversal, bukan void.**

Legal: `draft→confirmed`, `draft→voided`, `confirmed→completed`.
Ilegal: `confirmed→voided`, `completed→draft`, `voided→*` (terminal).

### 6b. Status pembayaran (derived via trigger dari `payments`, read-only)

```
unpaid → partial → paid
                 ↘ overpaid (ditahan sementara, harus direfund)
```

Ilegal: `paid→partial` (tanpa reversal payment).

### 6c. Fulfillment — tiga jalur

```
Fisik:   unfulfilled → reserved → delivered → (returned)
Digital: created → processing → success
                              ↘ failed
                              ↘ pending → (success|failed)   # menunggu callback provider
Jasa:    scheduled → in_progress → done
```

Aturan kritis (§11): `pending` **bukan** sukses/gagal. Hanya callback provider (Midtrans/Xendit atau API pulsa) yang boleh transisi `pending→success/failed`. Manual override butuh role owner + tercatat di `audit_logs`.

### 6d. Reversal

```
none → reversed
```

Reversal = buat `journal_entries` baru dengan `reverses_entry_id` + stock movement lawan. Transaksi asli tetap ada, ditandai. Ilegal: `reversed→none` tanpa reversal-of-reversal baru.

---

## 7. Konkurensi, idempotency, integritas transaksi

### 7a. Atomic stock validation (dua kasir jual stok terakhir, §11)

**Pilih: `SELECT ... FOR UPDATE` dengan urutan deterministik.** Lock baris `product_stock` `ORDER BY product_id ASC` sebelum decrement. Bukan serializable global (bikin retry storm), bukan advisory lock (kurang granular).

```sql
BEGIN;
-- kunci deterministik: urut menaik hindari deadlock (database-master: acquire locks in consistent order)
SELECT product_id, qty_on_hand FROM product_stock
WHERE tenant_id=$1 AND branch_id=$2 AND product_id = ANY($3::uuid[])
ORDER BY product_id
FOR UPDATE;
-- validasi semua >= qty diminta; satupun kurang → ROLLBACK
UPDATE product_stock SET qty_on_hand = qty_on_hand - $4
WHERE tenant_id=$1 AND branch_id=$2 AND product_id=$5 AND qty_on_hand >= $4;
-- jika rowcount=0 → stok tidak cukup → rollback
COMMIT;
```

**Deadlock prevention**: semua transaksi yang menyentuh beberapa produk WAJIB mengurutkan `product_id ASC` sebelum lock. Advisory lock (`pg_advisory_xact_lock`) hanya untuk operasi global (mis. tutup kas shift) — kunci pada `hash(tenant_id||branch_id)`.

### 7b. Idempotency (double-click POS, callback provider)

Tabel idempotency milik DB, bukan cek aplikasi:

```sql
CREATE TABLE idempotency_keys (
  id            uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  key           text NOT NULL,                 -- dari klien, per aksi logis
  scope         text NOT NULL,                 -- 'sale','digital_charge',...
  request_hash  text NOT NULL,                 -- sha256 body → deteksi mismatch
  response_body jsonb,
  status_code   int,
  created_at    timestamptz NOT NULL DEFAULT now(),
  expires_at    timestamptz NOT NULL,
  UNIQUE (tenant_id, scope, key)               -- ENFORCEMENT
);
CREATE INDEX idx_idem_expiry ON idempotency_keys (expires_at);
```

Aturan (payments skill): klien generate key **per aksi logis** (bukan per attempt); server persist hasil **sebelum** return; duplicate key → kembalikan **hasil asli**, bukan error. Window 24 jam. Enforce via `UNIQUE`, bukan `if-exists`.

### 7c. Callback provider digital (§5 "pura-pura otomatis")

- Verifikasi signature **atas raw body** sebelum parse: Midtrans `signature_key = SHA512(order_id + status_code + gross_amount + ServerKey)`; Xendit header `x-callback-token`.
- Simpan `event_id` provider unik → duplicate = no-op (bukan error). Xendit menyediakan `webhook-id` untuk idempotency; retry hingga 6× exponential backoff.
- `digital_transactions` simpan `provider_ref`, `provider_status_raw`, `raw_callback jsonb` (audit), `external_id` unik.
- Respond 2xx cepat (<5s), proses async lewat outbox.

### 7d. Outbox (efek samping: struk, notifikasi, jurnal turunan, WA)

```sql
CREATE TABLE outbox_events (
  id            uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  aggregate_type text NOT NULL,
  aggregate_id  uuid NOT NULL,
  event_type    text NOT NULL,
  payload       jsonb NOT NULL,
  status        text NOT NULL DEFAULT 'pending'
                CHECK (status IN ('pending','processing','done','failed')),
  attempts      int NOT NULL DEFAULT 0,
  available_at  timestamptz NOT NULL DEFAULT now(),
  created_at    timestamptz NOT NULL DEFAULT now(),
  processed_at  timestamptz
);
CREATE INDEX idx_outbox_pending ON outbox_events (status, available_at)
  WHERE status IN ('pending','failed');
```

Jurnal **intra-transaksi** (harus atomik dengan penjualan). Efek luar (struk, notif, WA, sinkron CDN) via outbox + worker; idempoten.

### 7e. Integritas transaksi

Semua write path bisnis (`sale`, `purchase`, `payment`, `expense`) dalam **satu** DB transaction: stok + jurnal + piutang/utang + outbox. Kalau satu gagal → rollback total (§6 "jangan tinggalkan transaksi setengah jadi"). Isolation: **Read Committed** default PG (cukup dengan explicit locking di §7a); serializable hanya untuk job rekonsiliasi/tutup buku.

---

## 8. Multi-tenant & multi-cabang: apa yang disiapkan sekarang

**Fakta**: §8 skema belum punya `tenant_id`; §14 menargetkan SaaS. Retrofit setelah produksi = backfill PK komposit di semua tabel + tulis policy RLS + rewrite query → 2-4 minggu kerja berisiko tinggi + downtime.

**Siapkan sekarang (tanpa overengineering):**
1. `tenant_id uuid NOT NULL` di **setiap** tabel (bahkan yang "tampak global" seperti `products`).
2. `branch_id` di tabel operasional (transaksi, stok, kas, shift).
3. **RLS aktif** + policy per tabel:

```sql
ALTER TABLE transactions ENABLE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON transactions
  USING (tenant_id = current_setting('app.tenant_id', true)::uuid)
  WITH CHECK (tenant_id = current_setting('app.tenant_id', true)::uuid);
```

4. Index **lead dengan `tenant_id`** (RLS filter jalan di semua query).
5. **Peringatan pooler**: koneksi pooled bisa bocor tenant antar request → set `app.tenant_id` **per-transaction** (`SET LOCAL` di dalam transaksi), bukan `SET` sesi. PgBouncer transaction pooling = aman dengan `SET LOCAL`. [PERLU VERIFIKASI mode pooler produksi]

**Branch**: laporan agregat tenant = ambil semua branch; kasir di-scope ke `branch_id`-nya (RBAC + RLS kedua level). Tabel `users` scope: owner tenant-wide, kasir branch-scoped.

**Keputusan tegas**: shared-schema + RLS (ADR-003). Bukan schema-per-tenant (biaya migrasi × N tenant), bukan DB-per-tenant (biaya operasional × N).

---

## 9. Offline/PWA: dampak arsitektur

Keputusan (ADR-006): **online-first; offline = read-cache saja.** Alasan jujur:

| Aspek | Jika offline-first penuh | Biaya/risiko |
|---|---|---|
| ID generation client-side | Butuh UUIDv7 client + server dedup | Bentrok ID, urutan waktu tak terpercaya |
| Stock | Dua kasir offline jual stok terakhir → oversell | Butuh reservasi + conflict resolution → kompleks |
| Payments | Double-spend, pembayaran "berhasil" lokal tapi server tolak | Sengketa uang nyata |
| Clock skew | Timestamp lokal mundur/maju | Urutan transaksi rusak; `paid_at` salah |
| Conflict resolution | Last-writer-wins = kehilangan uang | Butuh CRDT/merge → di luar kapasitas MVP |
| Rekonsiliasi kas | Kas fisik vs sistem tak cocok | Tutup buku gagal |

**Yang dilakukan sekarang**: PWA cache read-only (produk, harga) via service worker; draft transaksi yang belum submit disimpan lokal, **wajib re-validasi server** saat online (stok & harga di-refetch, bukan dipercaya dari draft). Tidak ada commit offline untuk stok/pembayaran. Trade-off: kasir berhenti jual saat internet mati — diterima untuk MVP.

`ddia-systems`: ini keputusan trade-off availability vs consistency yang sadar — pilih konsistensi untuk uang.

---

## 10. Rencana verifikasi teknis (test membuktikan invariant)

Setiap invariant keuangan → query mekanis + test. Gate `scripts/verify.ps1` exit 0.

### INV-1: Setiap jurnal balance (debit = kredit)

```sql
SELECT entry_id FROM journal_lines
GROUP BY entry_id HAVING SUM(debit) <> SUM(credit);
-- HARUS 0 baris. Test: insert jurnal tak balance → transaksi COMMIT gagal.
```

Test (Pest/pgTAP): `expect(fn() => postUnbalancedEntry())->toThrow(...)`.

### INV-2: Global debit = global kredit (trial balance)

```sql
SELECT SUM(debit) - SUM(credit) AS diff FROM journal_lines WHERE tenant_id=$1;
-- diff = 0
```

### INV-3: Saldo kas = derived (anti-drift)

```sql
SELECT b.account_id, b.balance, COALESCE(SUM(l.debit-l.credit),0) derived
FROM account_balances b
LEFT JOIN journal_lines l ON l.tenant_id=b.tenant_id AND l.account_id=b.account_id
WHERE b.tenant_id=$1
GROUP BY b.account_id, b.balance
HAVING b.balance <> COALESCE(SUM(l.debit-l.credit),0);
-- 0 baris
```

### INV-4: Stok tidak drift

```sql
SELECT s.product_id, s.branch_id, s.qty_on_hand,
       COALESCE(SUM(m.qty_change),0) AS derived
FROM product_stock s
LEFT JOIN stock_movements m
  ON m.tenant_id=s.tenant_id AND m.branch_id=s.branch_id AND m.product_id=s.product_id
GROUP BY s.product_id, s.branch_id, s.qty_on_hand
HAVING s.qty_on_hand <> COALESCE(SUM(m.qty_change),0);
-- 0 baris
```

### INV-5: Tidak ada double-posting (idempotency)

```sql
SELECT tenant_id, scope, key, COUNT(*) FROM idempotency_keys
GROUP BY tenant_id, scope, key HAVING COUNT(*) > 1;
-- 0 baris (dijamin UNIQUE, test = cek constraint aktif)
```

Test: submit POS 2× dengan `Idempotency-Key` sama → 1 transaksi, body identik.

### INV-6: Piutang tidak overpaid

```sql
SELECT id FROM receivables WHERE paid_amount > amount;         -- 0
SELECT id FROM payable_payments pp JOIN payables p ON p.id=pp.payable_id
GROUP BY pp.payable_id HAVING SUM(pp.amount) > MAX(p.amount);  -- 0
```

### INV-7: Stock tidak negatif

```sql
SELECT * FROM product_stock WHERE qty_on_hand < 0;             -- 0
```

Test konkurensi: dua transaksi paralel jual stok terakhir → tepat satu sukses, satu gagal.

### INV-8: Period close lock

```sql
-- Tutup periode
INSERT INTO period_closes (tenant_id, period_start, period_end, closed_by)
VALUES ($1,'2026-01-01','2026-01-31',$2);
-- Setelah close: INSERT/UPDATE journal_entries dgn entry_date dalam periode → gagal
```

Test: `expect(fn() => postEntryInClosedPeriod())->toThrow(...)`.

### INV-9: Audit log immutable

```sql
-- Trigger block: UPDATE/DELETE audit_logs → exception
```

Test: `expect(fn() => DB::table('audit_logs')->update(...))->toThrow(...)`.

### INV-10: Retur/reversal reproduksi

Property test: untuk setiap transaksi ter-reversal, `Σ jurnal asli + Σ jurnal reversal = 0`; stok kembali ke nilai sebelum.

**Strategi**: Pest (feature/integration) + pgTAP (invariant SQL) + property test (reversal/retur) + Playwright (E2E POS) + test RLS (query sebagai tenant B tidak melihat row tenant A).

---

## 11. 10 keputusan teknis berikutnya (urut)

1. **Kunci ADR-001 s/d ADR-006** ke `DECISION_LOG.md`. Tanpa ini, schema akan direfactor saat kode berjalan.
2. **Tulis ERD final** berdasarkan DDL §4 + chart-of-accounts default konter (kas, bank, piutang, persediaan, PPN keluaran/masukan, modal, penjualan, HPP, beban operasional).
3. **Tetapkan presisi uang & strategi serialisasi** (§7): string di API, decimal lib di FE, format lib, aturan pembulatan half-up — tulis di `coding-standards.md`.
4. **Kunci metode costing (ADR-004)** + definisi resmi HPP per jenis produk (§5). Ini mahal diganti setelah produksi.
5. **Putuskan PPN**: tarif default, inclusive/exclusive, siapa hitung. [PERLU VERIFIKASI tarif berlaku 2026]
6. **Definisikan kontrak provider digital** (stage 1 manual → stage 2 API): interface `DigitalProvider`, idempotency, callback signature (Midtrans/Xendit), status mapping. Pakai tabel `digital_transactions` + `idempotency_keys`.
7. **Bangun invariant test harness** (§10) SEBELUM fitur keuangan — INV-1 s/d INV-10 jadi gerbang CI.
8. **Definisikan boundary modul & aturan dependensi** (§9): daftar modul, arah impor, larangan join lintas modul — tulis di `architecture.md`.
9. **Setup infrastruktur**: PITR (WAL archiving/pgBackRest) + restore drill terjadwal; RLS aktif dari hari pertama; `SET LOCAL app.tenant_id` per transaksi.
10. **Tetapkan kebijakan offline** (ADR-006) & scope MVP POS online-first — supaya tim FE tidak membangun sinkronisasi yang tak terpakai.

---

## Referensi eksternal (dari lane)

- PG18 native `uuidv7()` — https://www.postgresql.org/docs/18/release-18.html
- PG18 virtual generated columns / CREATE TABLE — https://www.postgresql.org/docs/current/sql-createtable.html
- Deferrable constraint / `SET CONSTRAINTS` — https://www.postgresql.org/docs/current/sql-set-constraints.html
- Row Level Security — https://www.postgresql.org/docs/current/ddl-rowsecurity.html
- RLS multi-tenant (AWS blog) — https://aws.amazon.com/blogs/database/multi-tenant-data-isolation-with-postgresql-row-level-security/
- Risiko leak RLS via pooled connection — https://stackoverflow.com/questions/80003232/
- Midtrans notification signature — https://docs.midtrans.com/reference/handle-notifications
- Xendit webhook (x-callback-token, webhook-id) — https://docs.xendit.co/docs/handling-webhooks
