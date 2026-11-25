# erd.md — Entity Relationship KONTER OS

> Status: **KANONIK** · Sumber kebenaran visual: dokumen ini. Kolom detail ada di `database-design.md` §B.
> Legenda: `||--o{` one-to-many · `||--o|` one-to-zero-or-one. Hanya relasi penting yang digambar.
> Semua tabel punya `tenant_id` (kecuali `permissions` yang global); relasi lintas tenant dilarang oleh RLS.

## Identity & Governance

```mermaid
erDiagram
  tenants ||--o{ branches : has
  tenants ||--o{ users : has
  tenants ||--o{ roles : has
  tenants ||--o{ permissions : has
  roles ||--o{ role_permissions : grants
  permissions ||--o{ role_permissions : "granted to"
  users ||--o{ user_role_assignments : assigned
  roles ||--o{ user_role_assignments : via
  branches ||--o{ user_role_assignments : scoped
  tenants ||--o{ approval_rules : defines
  tenants ||--o{ approval_requests : has
  users ||--o{ approval_requests : requests
  tenants ||--o{ settings : has
  tenants ||--o{ audit_logs : has
  users ||--o{ audit_logs : actor
  tenants ||--o{ idempotency_keys : has
  tenants ||--o{ outbox_events : has
  tenants ||--o{ consent_records : has
  customers ||--o{ consent_records : consents
  customers ||--o{ dsr_requests : requests
```

## Catalog & Inventory

```mermaid
erDiagram
  tenants ||--o{ categories : has
  categories ||--o{ categories : parent_of
  tenants ||--o{ products : has
  categories ||--o{ products : classifies
  products ||--o{ stock_lots : costed_in
  products ||--o{ stock_movements : moves
  branches ||--o{ stock_movements : at
  stock_lots ||--o{ stock_movements : from
  products ||--o{ product_stock : cached_as
  branches ||--o{ product_stock : at
```

## Purchasing (termasuk penerimaan parsial — N-4)

```mermaid
erDiagram
  tenants ||--o{ suppliers : has
  suppliers ||--o{ purchases : receives
  branches ||--o{ purchases : at
  purchases ||--o{ purchase_items : contains
  products ||--o{ purchase_items : ordered
  purchases ||--o{ purchase_receipts : fulfilled_by
  purchase_receipts ||--o{ purchase_receipt_items : contains
  purchase_items ||--o{ purchase_receipt_items : received_in
  purchases ||--o| payables : generates
```

## Sales

```mermaid
erDiagram
  tenants ||--o{ transactions : has
  branches ||--o{ transactions : at
  customers ||--o{ transactions : buys
  cash_shifts ||--o{ transactions : during
  users ||--o{ transactions : cashier
  transactions ||--o{ transaction_items : contains
  products ||--o{ transaction_items : of
  transactions ||--o{ payments : paid_by
  accounts ||--o{ payments : into
  transactions ||--o| journal_entries : posts
  transactions ||--o{ transactions : reverses
```

## Shift & EOD (D-010, N-6)

```mermaid
erDiagram
  branches ||--o{ cash_shifts : opens
  users ||--o{ cash_shifts : opened_by
  cash_accounts ||--o{ cash_shifts : till
  cash_shifts ||--o| shift_closings : closed_by
  shift_closings ||--o| journal_entries : posts
  tenants ||--o{ period_closes : locks
```

## Finance / Ledger

```mermaid
erDiagram
  tenants ||--o{ accounts : has
  accounts ||--o{ cash_accounts : registered_as
  branches ||--o{ cash_accounts : at
  journal_entries ||--o{ journal_lines : contains
  accounts ||--o{ journal_lines : debited_credited
  journal_entries ||--o{ journal_entries : reverses
  accounts ||--o| account_balances : cached_as
  transactions ||--o| journal_entries : from_sale
  purchases ||--o| journal_entries : from_purchase
  expenses ||--o| journal_entries : from_expense
```

## Customer & Debt

```mermaid
erDiagram
  tenants ||--o{ customers : has
  customers ||--o{ receivables : owes
  transactions ||--o| receivables : creates
  receivables ||--o{ receivable_payments : settled_by
  cash_accounts ||--o{ receivable_payments : into
  suppliers ||--o{ payables : owed
  payables ||--o{ payable_payments : settled_by
  cash_accounts ||--o{ payable_payments : into
  tenants ||--o{ expenses : incurs
  cash_accounts ||--o{ expenses : paid_via
```

## Digital & Providers (N-5)

```mermaid
erDiagram
  tenants ||--o{ providers : has
  providers ||--o{ digital_products : offers
  products ||--o{ digital_products : maps
  digital_products ||--o{ digital_transactions : sold_as
  transactions ||--o| digital_transactions : includes
  providers ||--o{ webhook_events : sends
  digital_transactions ||--o| journal_entries : loss_posts
```

## Alur data uang (ringkas)

```
Penjualan        → transactions + transaction_items + payments
                 → stock_movements (reason='sale', unit_cost snapshot)
                 → journal_entries + journal_lines   (kas ↑, penjualan ↑, HPP ↑, persediaan ↓)
                 → account_balances (cache)
                 → outbox_events (struk, notifikasi)

Pembayaran utang → receivable_payments → journal_entries (kas ↑, piutang ↓)
Tutup shift      → shift_closings (expected vs counted) → journal_entries bila ada selisih
Tutup buku       → period_closes → menolak jurnal bertanggal dalam periode tertutup
```

**Invariant yang dijaga skema ini** (diuji oleh `INV-1..INV-10`, lihat `docs/07_REVIEW/02-architecture-critique.md` §10):

1. Setiap `journal_entries` balance (Σ debit = Σ credit) — ditegakkan constraint trigger deferred.
2. `product_stock.qty_on_hand` = Σ `stock_movements.qty_change` per produk+cabang.
3. `account_balances.balance` = Σ (`journal_lines.debit − credit`) per akun.
4. Tidak ada `product_stock.qty_on_hand < 0` — dijaga CHECK + lock terurut.
5. Tidak ada `receivables.paid_amount > amount` (idem `payables`).
6. Tidak ada duplikat `(tenant_id, scope, key)` di `idempotency_keys`.
7. Tidak ada jurnal baru bertanggal dalam `period_closes`.
8. `audit_logs` tidak bisa diubah/dihapus (REVOKE + trigger + hash chain).
9. Reversal: Σ jurnal asli + Σ jurnal reversal = 0; stok kembali ke nilai sebelum.
10. Tidak ada kolom FLOAT/DOUBLE; `SUM(transaction_items.line_total) = transactions.total` (setelah alokasi diskon & pembulatan).
