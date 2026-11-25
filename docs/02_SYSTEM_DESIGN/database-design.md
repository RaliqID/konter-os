# database-design.md — Skema Data KONTER OS

> Status: **KANONIK** · Turunan `DECISION_LOG.md` D-005..D-013 + `docs/07_REVIEW/02-architecture-critique.md`.
> Dokumen ini dipakai langsung untuk menulis file migrasi Laravel. Visual relasi ada di `erd.md`.
> Tidak ada placeholder. Angka/tarif yang belum diverifikasi ditandai `[PERLU VERIFIKASI]` atau `[ASUMSI]`.

## A. Prinsip & konvensi

| Aspek | Konvensi (mengikat) |
|---|---|
| PK | `uuid` default `uuidv7()` (PG18 native). Host < PG18 → ekstensi `pg_uuidv7` `[PERLU VERIFIKASI]` |
| Uang | `numeric(19,2)` · unit cost `numeric(19,4)` · qty `numeric(18,3)`. DILARANG `float`/`double`/`real` |
| Pembulatan | half-up ke 2 desimal saat posting jurnal. Kembalian tunai dibulatkan ke Rp100 `[ASUMSI]` dan dicatat ke akun selisih pembulatan |
| Tenancy | `tenant_id` di **setiap** tabel; `branch_id` di tabel operasional. RLS `ENABLE` + `FORCE` |
| Waktu | Simpan `timestamptz` (UTC). `business_date` (`date`) terpisah untuk laporan & cut-off |
| Hapus | Catatan finansial, stok, audit: **append-only**. Koreksi = baris reversal baru |
| Snapshot | Harga jual, harga modal, pajak, diskon dibekukan per transaksi (D-006, D-013) |
| Index | Lead dengan `tenant_id`; semua FK ber-index; index laporan `(tenant_id, branch_id, business_date)` |
| Nomor dokumen | `document_counters` + `UPDATE ... RETURNING` **di dalam transaksi bisnis** (N-3) |

## B. Daftar tabel MVP

**Total: 46 tabel MVP + `document_counters` = 47.**

### Identity & Governance

| Tabel | Kolom kunci & constraint | Index |
|---|---|---|
| `tenants` | `id`, `name`, `timezone` (default `Asia/Jakarta`), `business_cutoff_time` (time, default **`03:00`** — diselaraskan dengan `spec.md` §6.16, `[ASUMSI A-7]` dikonfirmasi saat pilot), `created_at` | — |
| `branches` | `id`, `tenant_id` FK, `name`, `timezone`, `is_active` | `(tenant_id)` |
| `users` | `id`, `tenant_id`, `name`, `email` UNIQUE `(tenant_id,email)`, `password_hash` (Argon2id), `pin_hash` NULL, `status` CHECK(`active`,`disabled`), `totp_secret_enc` NULL, `default_branch_id` FK NULL | `(tenant_id,status)` |
| `roles` | `id`, `tenant_id`, `code` UNIQUE `(tenant_id,code)` — `owner`,`manager`,`kasir`,`staff` | `(tenant_id)` |
| `permissions` | `id`, `code` (`resource.action`), `category`, UNIQUE `(code)` — global, 43 baris (lihat `permissions.md` §B) | `(category)` |
| `role_permissions` | `role_id` FK, `permission_id` FK, PK `(role_id,permission_id)` | `(permission_id)` |
| `user_role_assignments` | `id`, `tenant_id`, `user_id` FK, `role_id` FK, `branch_id` FK NULL (NULL = lintas cabang), `assigned_at`; UNIQUE `(user_id,role_id,branch_id)` | `(tenant_id,user_id)` |
| `approval_rules` | `id`, `tenant_id`, `action`, `min_amount`, `max_amount`, `approver_role_id`, `requires_reason` bool, `requires_attachment` bool | `(tenant_id,action)` |
| `approval_requests` | `id`, `tenant_id`, `requested_by` FK, `action`, `target_type`, `target_id`, `payload` jsonb, `status` CHECK(`pending`,`approved`,`rejected`,`expired`), `decided_by` FK NULL, `decided_at`, `reason`, CHECK `decided_by <> requested_by` | `(tenant_id,status)` `(tenant_id,target_type,target_id)` |
| `settings` | `id`, `tenant_id`, `key`, `value` jsonb; UNIQUE `(tenant_id,key)` | `(tenant_id)` |
| `consent_records` | `id`, `tenant_id`, `customer_id` FK NULL, `subject_type`, `purpose`, `policy_version`, `granted_at`, `revoked_at`, `method`, `ip`, `evidence_ref` | `(tenant_id,customer_id)` |
| `dsr_requests` | `id`, `tenant_id`, `customer_id`, `type` CHECK(`access`,`rectify`,`erase`,`withdraw`), `received_at`, `due_at`, `completed_at`, `status` | `(tenant_id,status)` |

### Catalog & Inventory

| Tabel | Kolom kunci & constraint | Index |
|---|---|---|
| `categories` | `id`, `tenant_id`, `parent_id` FK NULL, `name`; UNIQUE `(tenant_id,parent_id,name)` | `(tenant_id)` |
| `products` | `id`, `tenant_id`, `sku` UNIQUE `(tenant_id,sku)`, `barcode` NULL, `name`, `category_id` FK NULL, `kind` CHECK(`goods`,`digital`,`service`), `track_serial` bool, `sell_price` numeric(19,2), `cost_price` numeric(19,4) (cache MAC), `is_active` bool | `(tenant_id,is_active)` `(tenant_id,barcode)` |
| `stock_lots` | `id`, `tenant_id`, `product_id` FK, `serial_no` NULL, `qty_in`, `qty_remaining`, `unit_cost`, `received_at`; CHECK `qty_remaining BETWEEN 0 AND qty_in`; UNIQUE `(tenant_id,product_id,serial_no)` | `(tenant_id,product_id)` |
| `stock_movements` | `id`, `tenant_id`, `branch_id`, `product_id`, `lot_id` FK NULL, `qty_change` CHECK `<>0`, `unit_cost` (snapshot), `reason` CHECK(`sale`,`purchase`,`return_in`,`return_out`,`adjustment`,`opname`,`transfer_in`,`transfer_out`,`damage`), `ref_type`, `ref_id`, `business_date`, `occurred_at`, `created_by` | `(tenant_id,product_id,business_date)` `(tenant_id,branch_id,business_date)` `(tenant_id,ref_type,ref_id)` |
| `product_stock` | CACHE: `tenant_id`,`branch_id`,`product_id`, `qty_on_hand` CHECK `>=0`, `avg_cost`, PK `(tenant_id,branch_id,product_id)` | PK |
| `suppliers` | `id`, `tenant_id`, `name`, `phone`, `is_active` | `(tenant_id)` |

### Purchasing (termasuk penerimaan parsial — N-4)

| Tabel | Kolom kunci & constraint | Index |
|---|---|---|
| `purchases` | `id`, `tenant_id`, `branch_id`, `supplier_id`, `doc_no` UNIQUE `(tenant_id,doc_no)`, `status` CHECK(`draft`,`ordered`,`partially_received`,`received`,`cancelled`), `ordered_at`, `total` | `(tenant_id,branch_id,status)` |
| `purchase_items` | `id`, `tenant_id`, `purchase_id` FK, `product_id`, `qty_ordered`, `qty_received` default 0 CHECK `<= qty_ordered`, `unit_cost` | `(purchase_id)` |
| `purchase_receipts` | `id`, `tenant_id`, `purchase_id`, `doc_no` UNIQUE `(tenant_id,doc_no)`, `received_at`, `received_by` | `(tenant_id,purchase_id)` |
| `purchase_receipt_items` | `id`, `tenant_id`, `receipt_id` FK, `purchase_item_id` FK, `qty`, `unit_cost`, `lot_id` FK NULL | `(receipt_id)` |

### Sales

| Tabel | Kolom kunci & constraint | Index |
|---|---|---|
| `transactions` | `id`, `tenant_id`, `branch_id`, `doc_no` UNIQUE `(tenant_id,doc_no)`, `shift_id` FK, `customer_id` FK NULL, `cashier_id`, `lifecycle` CHECK(`draft`,`confirmed`,`completed`,`voided`), `payment_status` CHECK(`unpaid`,`partial`,`paid`,`overpaid`), `fulfillment` CHECK(`fisik`,`digital`,`jasa`), `reversal_status` CHECK(`none`,`reversed`), `subtotal`, `discount_total`, `tax_scheme` CHECK(`none`,`ppn`), `tax_rate`, `tax_base`, `tax_amount`, `dpp_ratio`, `total`, `rounding_adjustment`, `business_date`, `confirmed_at`, `reverses_transaction_id` FK NULL, `void_reason` | `(tenant_id,branch_id,business_date)` `(tenant_id,shift_id)` `(tenant_id,payment_status)` |
| `transaction_items` | `id`, `tenant_id`, `transaction_id` FK, `product_id` FK NULL, `kind` CHECK(`goods`,`digital`,`service`), `qty`, `unit_price` (snapshot), `unit_cost` (snapshot), `line_discount`, `line_total`, `digital_transaction_id` FK NULL | `(transaction_id)` `(tenant_id,product_id)` |
| `payments` | `id`, `tenant_id`, `transaction_id` FK, `method` CHECK(`cash`,`qris`,`transfer`,`ewallet`,`store_credit`), `cash_account_id` FK, `amount`, `paid_at`, `reference` NULL, CHECK `amount > 0` | `(tenant_id,transaction_id)` |

### Shift & EOD (D-010, N-6)

| Tabel | Kolom kunci & constraint | Index |
|---|---|---|
| `cash_shifts` | `id`, `tenant_id`, `branch_id`, `cash_account_id` FK (kind `till`), `opened_by` FK, `opened_at`, `opening_float`, `business_date`, `status` CHECK(`open`,`closed`); partial UNIQUE `(tenant_id,branch_id,opened_by) WHERE status='open'` | `(tenant_id,branch_id,status)` |
| `shift_closings` | `id`, `tenant_id`, `shift_id` UNIQUE FK, `closed_by`, `cash_expected`, `cash_counted`, `variance` (generated = counted − expected), `variance_reason` NULL, `approved_by` FK NULL, `closed_at`; CHECK `variance = 0 OR variance_reason IS NOT NULL` | `(tenant_id)` |
| `period_closes` | `id`, `tenant_id`, `period_start`, `period_end`, `closed_by`, `closed_at`; UNIQUE `(tenant_id,period_start,period_end)` | `(tenant_id,period_end)` |

### Finance / Ledger

| Tabel | Kolom kunci & constraint | Index |
|---|---|---|
| `accounts` (COA) | `id`, `tenant_id`, `code` UNIQUE `(tenant_id,code)`, `name`, `type` CHECK(`asset`,`liability`,`equity`,`revenue`,`contra_revenue`,`expense`), `is_cash` bool, `is_active` | `(tenant_id,type)` |
| `cash_accounts` | `id`, `tenant_id`, `branch_id`, `account_id` FK, `name`, `kind` CHECK(`till`,`petty`,`bank`,`ewallet`), `is_active`; UNIQUE `(tenant_id,branch_id,name)` | `(tenant_id,branch_id)` |
| `journal_entries` | `id`, `tenant_id`, `branch_id` NULL, `entry_no` UNIQUE `(tenant_id,entry_no)`, `entry_date` = business_date, `source_type`, `source_id`, `description`, `reverses_entry_id` FK NULL, `posted_at`, `posted_by` | `(tenant_id,entry_date)` `(tenant_id,branch_id,entry_date)` `(tenant_id,source_type,source_id)` |
| `journal_lines` | `id`, `tenant_id`, `entry_id` FK, `line_no`, `account_id` FK, `debit` CHECK `>=0`, `credit` CHECK `>=0`, CHECK `debit=0 OR credit=0`, CHECK `debit<>0 OR credit<>0`; UNIQUE `(entry_id,line_no)` | `(entry_id)` `(tenant_id,account_id)` |
| `account_balances` | CACHE: `tenant_id`,`account_id`, `balance`, `updated_at`, PK `(tenant_id,account_id)` | PK |
| `expenses` | `id`, `tenant_id`, `branch_id`, `cash_account_id`, `category`, `amount`, `paid_at`, `attachment_path` NULL, `approved_by` NULL, `business_date` | `(tenant_id,business_date)` |
| `payables` | `id`, `tenant_id`, `supplier_id`, `purchase_id` FK NULL, `amount`, `paid_amount` CHECK `<= amount`, `due_date`, `status` CHECK(`open`,`partial`,`paid`,`void`) | `(tenant_id,status,due_date)` |
| `payable_payments` | `id`, `tenant_id`, `payable_id`, `cash_account_id`, `amount`, `paid_at`, `journal_entry_id` | `(tenant_id,payable_id)` |
| `receivables` | `id`, `tenant_id`, `customer_id`, `transaction_id` NULL, `amount`, `paid_amount` CHECK `<= amount`, `due_date`, `status` CHECK(`open`,`partial`,`paid`,`written_off`) | `(tenant_id,status,due_date)` `(tenant_id,customer_id)` |
| `receivable_payments` | `id`, `tenant_id`, `receivable_id`, `cash_account_id`, `amount`, `paid_at`, `journal_entry_id` | `(tenant_id,receivable_id)` |
| `customers` | `id`, `tenant_id`, `name`, `phone_enc` NULL (terenkripsi), `phone_hash` NULL (dedup), `note`; index `(tenant_id,phone_hash)` **non-unique** (N-8) | `(tenant_id,name)` |

### Digital & Providers (N-5)

| Tabel | Kolom kunci & constraint | Index |
|---|---|---|
| `providers` | `id`, `tenant_id`, `code` UNIQUE `(tenant_id,code)`, `name`, `credentials_enc` (enkripsi), `is_active` | `(tenant_id)` |
| `digital_products` | `id`, `tenant_id`, `provider_id` FK, `product_id` FK NULL, `denomination` numeric(19,2), `label`, `provider_cost` (snapshot master), `sell_price`, `is_active`; UNIQUE `(tenant_id,provider_id,denomination)` | `(tenant_id,provider_id)` |
| `digital_transactions` | `id`, `tenant_id`, `digital_product_id` FK, `transaction_id` FK NULL, `destination` (nomor tujuan, terenkripsi), `cost_price_snapshot`, `sell_price_snapshot`, `status` CHECK(`created`,`pending`,`success`,`failed`), `provider_ref` NULL, `provider_status_raw`, `raw_callback` jsonb NULL, `failure_reason` NULL, `settled_at` NULL; UNIQUE `(tenant_id,provider_ref)` | `(tenant_id,status)` `(tenant_id,transaction_id)` |
| `webhook_events` | `id`, `tenant_id`, `provider_id`, `provider_event_id`, `payload_hash`, `signature_valid` bool, `received_at`, `processed_at`, `status`; UNIQUE `(provider_id,provider_event_id)` | `(tenant_id,received_at)` |

### Infrastructure

| Tabel | Kolom kunci & constraint | Index |
|---|---|---|
| `idempotency_keys` | `id`, `tenant_id`, `scope`, `key`, `request_hash`, `response_body` jsonb, `status_code`, `created_at`, `expires_at`; UNIQUE `(tenant_id,scope,key)` | `(expires_at)` |
| `outbox_events` | `id`, `tenant_id`, `aggregate_type`, `aggregate_id`, `event_type`, `payload` jsonb, `status` CHECK(`pending`,`processing`,`done`,`failed`), `attempts`, `available_at`, `processed_at` | partial `(status,available_at) WHERE status IN ('pending','failed')` |
| `audit_logs` | `id`, `tenant_id`, `branch_id`, `seq` UNIQUE `(tenant_id,seq)`, `actor_user_id`, `actor_role`, `actor_label`, `action`, `resource_type`, `resource_id`, `before` jsonb, `after` jsonb, `reason`, `ip`, `user_agent`, `device_id`, `request_id`, `result` CHECK(`ok`,`denied`,`error`), `created_at`, `prev_hash`, `hash` | `(tenant_id,created_at)` `(tenant_id,resource_type,resource_id)` |
| `document_counters` | `tenant_id`, `branch_id`, `doc_type`, `period` (YYYYMM), `last_no`; PK `(tenant_id,branch_id,doc_type,period)` | PK |

### DDL lengkap 8 tabel paling kritis

```sql
CREATE TABLE journal_entries (
  id               uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  branch_id        uuid REFERENCES branches(id) ON DELETE RESTRICT,
  entry_no         bigint NOT NULL,
  entry_date       date NOT NULL,
  source_type      text NOT NULL,
  source_id        uuid,
  description      text NOT NULL,
  reverses_entry_id uuid REFERENCES journal_entries(id) ON DELETE RESTRICT,
  posted_at        timestamptz NOT NULL DEFAULT now(),
  posted_by        uuid NOT NULL,
  UNIQUE (tenant_id, entry_no)
);
CREATE INDEX idx_je_tenant_date        ON journal_entries (tenant_id, entry_date);
CREATE INDEX idx_je_tenant_branch_date ON journal_entries (tenant_id, branch_id, entry_date);
CREATE INDEX idx_je_source             ON journal_entries (tenant_id, source_type, source_id);

CREATE TABLE journal_lines (
  id         uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id  uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  entry_id   uuid NOT NULL REFERENCES journal_entries(id) ON DELETE RESTRICT,
  line_no    smallint NOT NULL,
  account_id uuid NOT NULL REFERENCES accounts(id) ON DELETE RESTRICT,
  debit      numeric(19,2) NOT NULL DEFAULT 0 CHECK (debit >= 0),
  credit     numeric(19,2) NOT NULL DEFAULT 0 CHECK (credit >= 0),
  memo       text,
  CONSTRAINT chk_line_one_side CHECK (debit = 0 OR credit = 0),
  CONSTRAINT chk_line_nonzero  CHECK (debit <> 0 OR credit <> 0),
  UNIQUE (entry_id, line_no)
);
CREATE INDEX idx_jl_entry   ON journal_lines (entry_id);
CREATE INDEX idx_jl_account ON journal_lines (tenant_id, account_id);

CREATE TABLE stock_movements (
  id            uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  branch_id     uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
  product_id    uuid NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
  lot_id        uuid REFERENCES stock_lots(id) ON DELETE RESTRICT,
  qty_change    numeric(18,3) NOT NULL CHECK (qty_change <> 0),
  unit_cost     numeric(19,4) NOT NULL CHECK (unit_cost >= 0),
  reason        text NOT NULL CHECK (reason IN ('sale','purchase','return_in','return_out',
                                                'adjustment','opname','transfer_in','transfer_out','damage')),
  ref_type      text,
  ref_id        uuid,
  business_date date NOT NULL,
  occurred_at   timestamptz NOT NULL DEFAULT now(),
  created_by    uuid NOT NULL
);
CREATE INDEX idx_sm_product_date ON stock_movements (tenant_id, product_id, business_date);
CREATE INDEX idx_sm_branch_date  ON stock_movements (tenant_id, branch_id, business_date);
CREATE INDEX idx_sm_ref          ON stock_movements (tenant_id, ref_type, ref_id);

CREATE TABLE transactions (
  id                    uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id             uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  branch_id             uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
  doc_no                text NOT NULL,
  shift_id              uuid NOT NULL REFERENCES cash_shifts(id) ON DELETE RESTRICT,
  customer_id           uuid REFERENCES customers(id) ON DELETE RESTRICT,
  cashier_id            uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  lifecycle             text NOT NULL DEFAULT 'draft'
                        CHECK (lifecycle IN ('draft','confirmed','completed','voided')),
  payment_status        text NOT NULL DEFAULT 'unpaid'
                        CHECK (payment_status IN ('unpaid','partial','paid','overpaid')),
  fulfillment           text NOT NULL CHECK (fulfillment IN ('fisik','digital','jasa')),
  reversal_status       text NOT NULL DEFAULT 'none'
                        CHECK (reversal_status IN ('none','reversed')),
  subtotal              numeric(19,2) NOT NULL DEFAULT 0 CHECK (subtotal >= 0),
  discount_total        numeric(19,2) NOT NULL DEFAULT 0 CHECK (discount_total >= 0),
  tax_scheme            text NOT NULL DEFAULT 'none' CHECK (tax_scheme IN ('none','ppn')),
  tax_rate              numeric(9,6) NOT NULL DEFAULT 0,
  tax_base              numeric(19,2) NOT NULL DEFAULT 0,
  tax_amount            numeric(19,2) NOT NULL DEFAULT 0,
  dpp_ratio             numeric(9,6) NOT NULL DEFAULT 1,
  total                 numeric(19,2) NOT NULL DEFAULT 0,
  rounding_adjustment   numeric(19,2) NOT NULL DEFAULT 0,
  business_date         date NOT NULL,
  confirmed_at          timestamptz,
  reverses_transaction_id uuid REFERENCES transactions(id) ON DELETE RESTRICT,
  void_reason           text,
  UNIQUE (tenant_id, doc_no),
  CONSTRAINT chk_void_requires_reason CHECK (lifecycle <> 'voided' OR void_reason IS NOT NULL)
);
CREATE INDEX idx_tx_branch_date ON transactions (tenant_id, branch_id, business_date);
CREATE INDEX idx_tx_shift       ON transactions (tenant_id, shift_id);
CREATE INDEX idx_tx_paystatus   ON transactions (tenant_id, payment_status);

CREATE TABLE transaction_items (
  id           uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id    uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  transaction_id uuid NOT NULL REFERENCES transactions(id) ON DELETE RESTRICT,
  product_id   uuid REFERENCES products(id) ON DELETE RESTRICT,
  kind         text NOT NULL CHECK (kind IN ('goods','digital','service')),
  qty          numeric(18,3) NOT NULL CHECK (qty > 0),
  unit_price   numeric(19,2) NOT NULL CHECK (unit_price >= 0),
  unit_cost    numeric(19,4) NOT NULL CHECK (unit_cost >= 0),
  line_discount numeric(19,2) NOT NULL DEFAULT 0 CHECK (line_discount >= 0),
  line_total   numeric(19,2) NOT NULL CHECK (line_total >= 0),
  digital_transaction_id uuid
);
CREATE INDEX idx_ti_tx      ON transaction_items (transaction_id);
CREATE INDEX idx_ti_product ON transaction_items (tenant_id, product_id);

CREATE TABLE shift_closings (
  id             uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  shift_id       uuid NOT NULL UNIQUE REFERENCES cash_shifts(id) ON DELETE RESTRICT,
  closed_by      uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  cash_expected  numeric(19,2) NOT NULL CHECK (cash_expected >= 0),
  cash_counted   numeric(19,2) NOT NULL CHECK (cash_counted >= 0),
  variance       numeric(19,2) GENERATED ALWAYS AS (cash_counted - cash_expected) STORED,
  variance_reason text,
  approved_by    uuid REFERENCES users(id) ON DELETE RESTRICT,
  closed_at      timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT chk_variance_reason CHECK (variance = 0 OR variance_reason IS NOT NULL),
  CONSTRAINT chk_variance_approver CHECK (variance = 0 OR approved_by IS NOT NULL)
);

CREATE TABLE audit_logs (
  id            bigserial PRIMARY KEY,
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  branch_id     uuid REFERENCES branches(id) ON DELETE RESTRICT,
  seq           bigint NOT NULL,
  actor_user_id uuid,
  actor_role    text NOT NULL,
  actor_label   text NOT NULL,
  action        text NOT NULL,
  resource_type text NOT NULL,
  resource_id   text NOT NULL,
  before        jsonb,
  after         jsonb,
  reason        text,
  ip            inet,
  user_agent    text,
  device_id     text,
  request_id    text NOT NULL,
  result        text NOT NULL CHECK (result IN ('ok','denied','error')),
  created_at    timestamptz NOT NULL DEFAULT now(),
  prev_hash     char(64),
  hash          char(64) NOT NULL,
  UNIQUE (tenant_id, seq)
);
CREATE INDEX idx_audit_tenant_time ON audit_logs (tenant_id, created_at);
CREATE INDEX idx_audit_resource    ON audit_logs (tenant_id, resource_type, resource_id);

CREATE TABLE idempotency_keys (
  id            uuid PRIMARY KEY DEFAULT uuidv7(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  scope         text NOT NULL,
  key           text NOT NULL,
  request_hash  text NOT NULL,
  response_body jsonb,
  status_code   int,
  created_at    timestamptz NOT NULL DEFAULT now(),
  expires_at    timestamptz NOT NULL,
  UNIQUE (tenant_id, scope, key)
);
CREATE INDEX idx_idem_expiry ON idempotency_keys (expires_at);
```

## C. COA default konter (seeder)

| Kode | Nama | Tipe | is_cash |
|---|---|---|---|
| 1101 | Kas Laci (till) | asset | ✅ |
| 1102 | Kas Kecil (petty cash) | asset | ✅ |
| 1110 | Bank | asset | ✅ |
| 1111 | E-Wallet / QRIS | asset | ✅ |
| 1200 | Piutang Usaha | asset | ❌ |
| 1300 | Persediaan Barang | asset | ❌ |
| 1400 | PPN Masukan | asset | ❌ |
| 2100 | Utang Supplier | liability | ❌ |
| 2200 | PPN Keluaran | liability | ❌ |
| 2300 | Pinjaman Owner | liability | ❌ |
| 3100 | Modal Owner (equity) | equity | ❌ |
| 3200 | Prive / Draw Owner | equity (contra) | ❌ |
| 3300 | Laba Ditahan | equity | ❌ |
| 4100 | Penjualan Barang | revenue | ❌ |
| 4200 | Penjualan Digital (pulsa/data) | revenue | ❌ |
| 4300 | Penjualan Jasa | revenue | ❌ |
| 4900 | Pendapatan Lain (ongkir ditagih, dsb) | revenue | ❌ |
| 5000 | HPP Barang | expense | ❌ |
| 5100 | HPP Digital (modal provider) | expense | ❌ |
| 5200 | HPP Jasa (material langsung) | expense | ❌ |
| 5300 | **Selisih Pembulatan Kembalian** (D-011) | expense | ❌ |
| 5900 | **Kerugian Sengketa Provider** (N-5) | expense | ❌ |
| 6100 | Beban Operasional | expense | ❌ |
| 6200 | Gaji & Kasbon | expense | ❌ |
| 6300 | Sewa & Utilitas | expense | ❌ |

> Non-PKP: akun `1400` & `2200` tidak dipakai; struk dilarang mencetak "PPN". PKP: aktif via `settings.is_pkp`.

## D. Aturan yang harus dibaca implementer

### D.1 Business date & cut-off (D-010)

- `business_date` dihitung saat transaksi dibuat: jika `now()` (waktu lokal tenant) > `tenants.business_cutoff_time`, maka `business_date = date(now()) + 1`; selain itu `date(now())`.
- Shift yang melewati tengah malam **tetap milik satu `business_date`** (dari jam buka shift), dan menutup shift di hari berikutnya tidak mengubah `business_date` transaksi lama.
- Semua laporan harian, EOD, dan atribusi shift memakai `business_date`, **bukan** `created_at`.
- Tutup buku: `period_closes` menolak jurnal baru dengan `entry_date` dalam rentang yang sudah ditutup.

### D.2 Pembulatan kembalian (D-011)

- `transactions.rounding_adjustment` menyimpan selisih (positif = pelanggan membayar lebih, negatif = toko membulatkan ke bawah).
- Jurnal: debit Kas sebesar uang fisik diterima, kredit Penjualan sebesar `total`, selisih ke akun `5300`.
- Efek: `cash_expected` di shift tidak lagi tercemar pembulatan, sehingga `variance` hanya merepresentasikan selisih nyata.

### D.3 Petty cash & float shift (N-6)

- `cash_accounts.kind='till'` untuk uang laci per shift; `kind='petty'` untuk kas kecil.
- `cash_shifts.opening_float` = saldo awal laci (dari jurnal debit akun till), bukan dari kas besar.
- Transfer kas besar ↔ laci = satu jurnal 2 baris (`cash_transfer`), bukan penyesuaian bebas.

### D.4 Nomor dokumen tanpa lompatan (N-3)

- Format: `{doc_type}/{branch_code}/{YYYYMM}/{seq}` contoh `INV/TMB/202611/000417`.
- Alokasi **wajib** di dalam transaksi bisnis:
  ```sql
  INSERT INTO document_counters (tenant_id, branch_id, doc_type, period, last_no)
  VALUES ($1, $2, 'INV', to_char(current_date,'YYYYMM'), 1)
  ON CONFLICT (tenant_id, branch_id, doc_type, period)
  DO UPDATE SET last_no = document_counters.last_no + 1
  RETURNING last_no;
  ```
- DILARANG memakai sequence global (bolong saat rollback) atau menghitung `count(*)+1` (balapan).
- DILARANG memakai ulang nomor yang sudah terpakai; transaksi void **mempertahankan** nomornya dan ditandai reversal.

### D.5 Penerimaan barang parsial / backorder (N-4)

- `purchases.status`: `ordered` → `partially_received` (saat penerimaan pertama dengan qty < ordered) → `received` (saat semua item `qty_received = qty_ordered`).
- Setiap `purchase_receipt` membuat `stock_movements` (reason `purchase`) dan **hanya** menambah `payables` sebesar nilai barang yang benar-benar diterima.
- Utang supplier karena itu bertambah proporsional per penerimaan, bukan sekali di PO.

### D.6 Sengketa provider digital (N-5)

- Bila provider menyatakan gagal tetapi saldo supplier tetap terpotong: `digital_transactions.status='failed'` + jurnal kerugian ke akun `5900` sebesar `cost_price_snapshot`.
- Bukti wajib tersimpan: `webhook_events.payload_hash` + `raw_callback` + `provider_status_raw`, agar sengketa bisa dibuktikan ke provider.
- Koreksi tidak boleh menghapus transaksi; buat reversal baru bila provider mengembalikan dana.

### D.7 Snapshot pajak (D-013)

- `tax_base`, `tax_amount`, `tax_rate`, `tax_scheme`, `dpp_ratio` **disimpan per transaksi**. Laporan pajak membaca kolom snapshot, **tidak** menghitung ulang dari aturan hari ini.
- Default tenant non-PKP: `is_pkp=false`, `tax_scheme='none'`, semua 0, dan struk **dilarang** mencetak kata "PPN".
- Bila PKP: `tax_scheme='ppn'`, `dpp_ratio=0.916667` (11/12), `tax_rate=0.12`, `tax_base = round(total/(1+tax_rate*dpp_ratio),2)`, `tax_amount = round(tax_base*tax_rate,2)`.
- Jurnal PKP: debit Kas/Piutang `total+tax_amount`, kredit Penjualan `total`, kredit `2200 PPN Keluaran` `tax_amount`.
- `[PERLU VERIFIKASI]` tarif & DPP yang berlaku saat implementasi (D-013). Dilarang hardcode.

### D.8 Idempotency, state machine, audit (D-008)

- Klien mengirim `Idempotency-Key` per aksi logis; middleware menulis `idempotency_keys` dan mengembalikan `response_body` asli bila `(tenant_id,scope,key)` sudah ada.
- `pending` digital **bukan** sukses dan bukan gagal. Hanya callback terverifikasi (`UNIQUE(provider_id,provider_event_id)`) yang boleh transisi.
- `confirmed → voided` **ilegal**. Pembatalan = `reversal_status='reversed'` + jurnal baru ber-`reverses_entry_id`.
- `audit_logs` append-only: trigger `RAISE EXCEPTION` + `REVOKE UPDATE, DELETE`; hash chain + anchor harian ke object storage WORM.
- Lock stok: `SELECT ... FOR UPDATE` urut `product_id ASC` + `CHECK (qty_on_hand >= 0)`.

## E. ERD

Lihat `erd.md` (sumber tunggal visual, 9 blok `erDiagram` per domain).

## F. Dampak ke Laravel

### F.0 Pengecualian RLS yang disengaja (bukan kelalaian)

Dari 54 tabel di schema `public`, **45 tabel memakai `ENABLE + FORCE ROW LEVEL SECURITY`**. Sembilan tabel sisanya diklasifikasikan eksplisit:

| Tabel | Status RLS | Alasan |
|---|---|---|
| `tenants` | tanpa RLS | Katalog akar multi-tenant. Baris ini dipakai untuk **menyalakan** konteks `app.tenant_id` sebelum policy mana pun bisa dievaluasi; memberi policy pada `tenants` menciptakan ketergantungan melingkar. Isolasi `tenants` dijaga di lapisan aplikasi (`ResolveTenant` mengambil tenant dari sesi terverifikasi) + hak akses DML terbatas untuk `konter_app`. |
| `permissions` | tanpa RLS | Katalog **global** yang identik untuk semua tenant (43 baris dari `permissions.md` §B). Tidak memuat data tenant, jadi tidak ada baris yang perlu diisolasi. Dibaca semua tenant, ditulis hanya oleh migrator. |
| `migrations`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens` | tanpa RLS | Infrastruktur framework. `personal_access_tokens` bersifat per-user (bukan per-tenant) dan tidak pernah diekspos ke jalur baca lintas pengguna; token hanya untuk mobile owner (mustahil dipakai di PC kasir bersama). |

**Aturan mengikat:** tabel bisnis baru **wajib** ditambahkan ke `config/tenancy.php` → `tables`. `TenantIsolationTest` gagal bila ada route ber-parameter baru tanpa entri matriks, dan migrasi RLS mengiterasi daftar dari config tersebut — jadi lupa mendaftarkan tabel akan terlihat sebagai test gagal, bukan kebocoran diam-diam.

| Area | Aturan implementasi |
|---|---|
| Role DB | Aplikasi pakai role `konter_app`: NON-superuser, NON-`BYPASSRLS`, **bukan** owner tabel. Migrasi pakai `konter_migrator` (owner). Tanpa ini `FORCE RLS` tetap bisa ditembus owner |
| Tenant context | Di middleware, **di dalam transaksi**: `SET LOCAL app.tenant_id = '...'` (LOCAL, bukan `SET` sesi) — aman untuk transaction pooling PgBouncer |
| Migrasi RLS | Satu migration `enable_rls` mengiterasi array tabel dari config: `ENABLE` + `FORCE` + `CREATE POLICY`. Route baru tanpa entri array → test gagal |
| Trigger jurnal | `DB::unprepared()`: `assert_entry_balanced()` + `CREATE CONSTRAINT TRIGGER ... DEFERRABLE INITIALLY DEFERRED`; dievaluasi saat `COMMIT` (akhir `DB::transaction`) |
| Uang | Cast string; larangan cast `float`/`double`; decimal lib di service. `MoneyTypeTest`: tak ada kolom FLOAT/DOUBLE, `SUM(items)==total` |
| Urutan migrasi | (1) enum+extension → (2) tenancy+identity → (3) accounts+cash_accounts → (4) catalog → (5) inventory → (6) purchasing → (7) digital → (8) sales → (9) shift/EOD → (10) ledger+trigger → (11) AR/AP/expenses → (12) audit/outbox/idempotency/webhook/consent/dsr/settings → (13) RLS pass → (14) seed COA |
| Expand/contract | Kolom baru nullable dulu (expand) → backfill → `SET NOT NULL` (contract); setiap migration reversibel |
| Seeder | `AccountSeeder` upsert idempoten `(tenant_id,code)`; `RoleSeeder` 4 role; `PermissionSeeder` 43 `resource.action`; `document_counters` dibuat lazy |
| Audit | `REVOKE UPDATE,DELETE` dijalankan sebagai migrator; aplikasi hanya `INSERT` |

## Referensi verifikasi (dari lane @oracle)

- PG18 `uuidv7()` — https://www.postgresql.org/docs/18/functions-uuid.html
- RLS & FORCE (owner bypass) — https://www.postgresql.org/docs/current/ddl-rowsecurity.html
- Constraint trigger DEFERRABLE — https://www.postgresql.org/docs/current/sql-createtrigger.html
- Stored generated column — https://www.postgresql.org/docs/18/ddl-generated-columns.html
