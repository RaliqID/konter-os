# Modul Backend — Aturan Boundary

Modular monolith (DECISION_LOG D-002, ADR-005). Setiap domain punya folder sendiri
dan hanya boleh berkomunikasi lewat service/event publik, **bukan** join database
lintas modul.

## Daftar modul

| Modul | Tanggung jawab | Boleh bergantung pada |
|---|---|---|
| `Identity` | user, role, permission, sesi, audit aktor | `Governance` (audit tulis) |
| `Catalog` | produk, kategori, harga, impor | `Identity` |
| `Inventory` | stock_lots, stock_movements, product_stock, opname | `Catalog` |
| `Purchasing` | supplier, PO, penerimaan parsial, utang supplier | `Catalog`, `Inventory` |
| `Sales` | transaksi, item, pembayaran, shift, void/reversal | `Catalog`, `Inventory`, `Finance` |
| `Finance` | COA, jurnal, saldo kas, beban, piutang, utang | `Identity` |
| `Digital` | provider, produk digital, transaksi digital, callback | `Finance` |
| `Customers` | pelanggan, piutang, aging, write-off | `Finance` |
| `Governance` | audit log, period close, idempotency, outbox | — (paling bawah) |

## Aturan yang mengikat

1. **Arah dependensi searah.** Modul bawah tidak boleh mengimpor modul atas
   (contoh: `Governance` dilarang mengimpor `Sales`).
2. **Dilarang join tabel milik modul lain.** Butuh data modul lain? Panggil
   service publiknya atau simpan snapshot (harga, biaya) di tabel modul sendiri.
3. **Snapshot lebih baik daripada join.** `transaction_items.unit_cost` ada supaya
   `Sales` tidak perlu membaca `product_stock` saat menghitung HPP historis.
4. **Satu DB transaction per aksi bisnis.** Penjualan = stok + jurnal + piutang +
   audit dalam satu transaksi (D-008 butir 5).
5. **Tabel baru wajib didaftarkan** di `config/tenancy.php` → `tables`, kalau tidak
   RLS tidak aktif dan `TenantIsolationTest` akan menagihnya.
6. **Model baru wajib `$fillable` eksplisit.** Dilarang `$guarded = []`.

## Runtime role

| Koneksi | Role DB | Dipakai untuk |
|---|---|---|
| `pgsql` / `pgsql_app` | `konter_app` | request HTTP, worker, job (NON-superuser, RLS aktif) |
| `pgsql_migrator` | `konter_migrator` | `php artisan migrate`, seeder, dan test invariant yang perlu menembus RLS |

Runtime **wajib** memakai `konter_app`. Kalau aplikasi berjalan sebagai
`konter_migrator` (owner tabel), `FORCE ROW LEVEL SECURITY` tetap bisa ditembus
dan seluruh jaminan isolasi tenant jadi ilusi.
