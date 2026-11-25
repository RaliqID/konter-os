# permissions.md — Model Otorisasi KONTER OS

> Dokumen **kanonik** untuk seeder `permissions`, seeder `role_permissions`, tabel `approval_rules`, dan Policy Laravel.
> Sumber mengikat: `DECISION_LOG.md` D-005 s.d. D-011 (khusus D-007, D-008, D-009, D-010, D-011).
> Turunan dari `docs/07_REVIEW/03-security-critique.md` §4 (matriks + approval), §7 (isolasi), §10 (gate rilis).
> **Status**: Accepted — menggantikan draf §4 03-security-critique sebagai rujukan implementasi.
> Tidak ada placeholder. Angka `[ASUMSI]` wajib dikonfirmasi owner sebelum rilis.

## A. Model otorisasi

### A.1 Role

| Role | Status seed | Realm | Cakupan data | Catatan |
|---|---|---|---|---|
| `owner` | ✅ di-seed | tenant | lintas cabang | Approver tertinggi; wajib 2FA (TOTP). |
| `manager` | ✅ di-seed | tenant | **hanya cabangnya** (`user_role_assignments.branch_id`) | Kepala cabang. Approver tingkat 1 ke bawah. |
| `kasir` | ✅ di-seed | tenant | **shift sendiri** untuk kas; produksi di cabangnya | Penjualan + rekonsiliasi shift. |
| `staff` | ✅ di-seed | tenant | cabangnya; baca katalog/stok, request non-finansial | Tidak boleh aksi finansial. |
| `auditor` | ⏸️ **ditunda** (bukan di-seed) | tenant | lintas cabang, read-only | Lihat §C catatan: izin yang nanti dipegang auditor ditandai `👁️*aud`. |
| `platform_admin` | ❌ tidak ada di tenant | **realm terpisah** | hanya metadata operasional | Dilarang membaca isi data tenant (D-007 lapis akhir). |

### A.2 Permission string

- Format baku: `resource.action` atau `resource.subresource.action` (contoh: `product.update.cost_price`).
- Disimpan di tabel `permissions`, dipetakan ke role lewat `role_permissions`, di-scope ke cabang lewat `user_role_assignments(user_id, role_id, branch_id)`.
- Policy Laravel memanggil `$user->can('<resource.action>')` + cek scope `branch_id`/kepemilikan sebelum `abort`.

### A.3 Aturan keras (dienforce by design, bukan UI)

1. **Role TIDAK PERNAH dari request body.** Kolom `role`, `role_id`, `permissions` tidak masuk `$fillable`; `MassAssignmentTest` menolak body yang memuatnya.
2. **Role tidak bisa menaikkan dirinya sendiri.** `user.manage` tidak boleh meng-assign role yang tidak dimilikinya ke user lain **dan** tidak boleh pada dirinya sendiri; `RoleEscalationTest`.
3. **Creator ≠ approver.** Approver sebuah `approval_request` tidak boleh user yang sama dengan `requested_by` (D-009, D-008 butir 5). Dienforce di service, diuji `ApprovalSoDTest`.
4. **Tenant dari sesi, bukan header/body.** `ResolveTenant` mengambil `tenant_id` dari sesi terverifikasi; `X-Tenant-Id` diabaikan (D-007).
5. **Scope cabang fail-closed.** user tanpa `branch_id` yang sah untuk resource cabang → 403 (bukan "semua cabang").
6. **Ketidakcocokan tenant = 404, aksi terlarang dalam tenant = 403** — 404 mencegah konfirmasi keberadaan ID.

## B. Daftar permission (seeder `permissions`)

| # | `resource.action` | Deskripsi | Kategori |
|---|---|---|---|
| 1 | `sale.create` | Buat transaksi penjualan (barang/jasa/digital) | sale |
| 2 | `sale.view` | Lihat daftar/detail transaksi | sale |
| 3 | `sale.void` | Batalkan transaksi `draft` (setelah confirmed hanya reversal) | sale |
| 4 | `sale.refund` | Refund / reversal transaksi terkonfirmasi | sale |
| 5 | `sale.discount.apply` | Terapkan diskon dalam batas role | sale |
| 6 | `sale.discount.override` | Diskon melebihi batas role (butuh approval) | sale |
| 7 | `sale.price_override` | Ubah harga jual per baris di bawah master | sale |
| 8 | `transaction.receipt.reprint` | Cetak ulang struk berjejak audit | sale |
| 9 | `product.view` | Lihat katalog & detail produk | product |
| 10 | `product.create` | Buat produk baru | product |
| 11 | `product.update.sell_price` | Ubah harga jual master | product |
| 12 | `product.update.cost_price` | Ubah harga modal (MAC / specific-id) | product |
| 13 | `product.cost_price.view` | **Lihat** harga modal & margin | product |
| 14 | `product.delete` | Soft-delete / arsip produk | product |
| 15 | `stock.adjust` | Koreksi stok (rusak/hilang/salah input) | stock |
| 16 | `stock.opname` | Sesi opname fisik & reconciliation | stock |
| 17 | `purchase.create` | Buat PO & terima barang | stock |
| 18 | `purchase.update.cost` | Ubah harga beli di PO | stock |
| 19 | `customer.view` | Lihat data pelanggan (non-PII sensitif) | customer |
| 20 | `customer.pii.view` | Lihat nomor HP/NIK/alamat pelanggan | customer |
| 21 | `customer.receivable.writeoff` | Hapus piutang via reversal (write-off) | finance |
| 22 | `cash.shift.open` | Buka shift kasir (opening float) | finance |
| 23 | `cash.shift.close` | Tutup shift (rekonsiliasi wajib) | finance |
| 24 | `cash.shift.close.variance` | Setujui tutup shift dengan selisih ≠ 0 | finance |
| 25 | `cash.reconcile` | Lihat/lakukan rekonsiliasi kas | finance |
| 26 | `cash.view` | Lihat saldo kas (scope shift/cabang) | finance |
| 27 | `finance.expense.create` | Catat pengeluaran | finance |
| 28 | `report.view` | Lihat laporan non-profit | finance |
| 29 | `report.profit.view` | Lihat profit & COGS | finance |
| 30 | `report.cost.view` | Lihat nilai modal per gerakan stok | finance |
| 31 | `data.export` | Ekspor data (diwatermark + audit) | settings |
| 32 | `user.manage` | Buat/ubah user & assign role | user |
| 33 | `user.reset_password` | Reset password bawahan | user |
| 34 | `device.enroll` | Enroll PC kasir baru | user |
| 35 | `settings.tax.update` | Ubah pengaturan pajak (step-up 2FA) | settings |
| 36 | `settings.discount_policy.update` | Ubah kebijakan batas diskon | settings |
| 37 | `settings.business.update` | Ubah profil toko/cabang/business_date cut-off | settings |
| 38 | `digital.provider.manage` | Kelola kredensial provider pulsa (step-up 2FA) | settings |
| 39 | `digital.markup.update` | Ubah markup/harga jual produk digital | product |
| 40 | `audit.view` | Lihat audit trail | audit |
| 41 | `audit.export` | Ekspor audit trail | audit |
| 42 | `backup.trigger` | Trigger backup (realm platform, 2 orang) | settings |
| 43 | `backup.restore` | Restore DB (realm platform, 2 orang + audit) | settings |

**Total: 43 permission.** Setiap baris dipakai ≥1 endpoint/aturan (kolom dipakai di §C, §D, §E, §F, atau §G). Permission 42–43 tidak pernah diberikan ke role tenant mana pun (nilai ❌ di semua kolom §C) — sengaja ada agar Policy menolak dan `backup.trigger`/`backup.restore` tetap tercatat sebagai aksi platform.

## C. Matriks role × permission

Legenda: ✅ diizinkan · ⚠️ batas (lihat kolom Batas) · 🔐 butuh approval berjenjang · ❌ ditolak · 👁️ read-only · 👁️*aud = izin yang **nanti** dipegang `auditor` (saat ini dipegang owner/manager), lewat read-only.

| # | Permission | Owner | Manager | Kasir | Staff | Batas / Scope |
|---|---|---|---|---|---|---|
| 1 | `sale.create` | ✅ | ✅ | ✅ | ❌ | — |
| 2 | `sale.view` | ✅ | ✅ | ⚠️ | 👁️ | Kasir: **hanya shift sendiri**; Staff: read-only |
| 3 | `sale.void` | ✅ | 🔐 | 🔐 | ❌ | Manager ≤ Rp500.000; Kasir ≤ Rp50.000 & dalam window 15 menit shift aktif |
| 4 | `sale.refund` | ✅ | 🔐 | 🔐 | ❌ | Kasir ≤ Rp50.000; di atas itu Manager/Owner |
| 5 | `sale.discount.apply` | ⚠️ | ⚠️ | ⚠️ | ❌ | Batas keras 30% semua role. Owner ≤ 30%; Manager ≤ 15% / ≤ Rp200.000; Kasir ≤ 5% / ≤ Rp20.000 |
| 6 | `sale.discount.override` | 🔐 | 🔐 | ❌ | ❌ | Di atas batas role → approval. **Tidak ada yang boleh melewati batas keras 30%** (lihat `spec.md` §6.16) |
| 7 | `sale.price_override` | ✅ | 🔐 | ❌ | ❌ | Selalu ≥ price floor (margin ≥ 0) |
| 8 | `transaction.receipt.reprint` | ✅ | ✅ | ⚠️ | ❌ | Kasir: hanya struk shift sendiri + alasan wajib |
| 9 | `product.view` | ✅ | ✅ | ✅ | ✅ | — |
| 10 | `product.create` | ✅ | ✅ | ❌ | ❌ | — |
| 11 | `product.update.sell_price` | ✅ | ✅ | ❌ | ❌ | Tidak boleh < cost_price (price floor) |
| 12 | `product.update.cost_price` | ✅ | 🔐 | ❌ | ❌ | Delta > 20% perlu Owner |
| 13 | `product.cost_price.view` | ✅ | ✅ | ❌ | ❌ | 👁️*aud |
| 14 | `product.delete` | 🔐 | ❌ | ❌ | ❌ | Soft-delete; stok=0 & tanpa transaksi; kalau tidak → arsip |
| 15 | `stock.adjust` | ✅ | ✅ | ❌ | 🔐 | Staff request → Manager approve; loss > Rp100.000 → Owner |
| 16 | `stock.opname` | ✅ | ✅ | ❌ | ✅ | — |
| 17 | `purchase.create` | ✅ | ✅ | ❌ | ⚠️ | Staff: request saja (tanpa commit) |
| 18 | `purchase.update.cost` | ✅ | 🔐 | ❌ | ❌ | Ubah harga beli PO → approval |
| 19 | `customer.view` | ✅ | ✅ | ✅ | ❌ | — |
| 20 | `customer.pii.view` | ✅ | ✅ | ⚠️ | ❌ | Kasir: HANYA pelanggan transaksi aktif; 👁️*aud |
| 21 | `customer.receivable.writeoff` | 🔐 | ❌ | ❌ | ❌ | Owner-only + reason + bukti; tidak pernah `DELETE` |
| 22 | `cash.shift.open` | ✅ | ✅ | ✅ | ✅ | Hanya 1 shift aktif per user |
| 23 | `cash.shift.close` | ✅ | ✅ | ⚠️ | ✅ | Rekonsiliasi wajib; variance ≠ 0 → butuh #24 |
| 24 | `cash.shift.close.variance` | ✅ | ✅ | ❌ | ❌ | Approver ≠ kasir yang tutup (SoD, D-010) |
| 25 | `cash.reconcile` | ✅ | ✅ | ❌ | ❌ | 👁️*aud |
| 26 | `cash.view` | ✅ | ✅ | ⚠️ | ❌ | Kasir: saldo shift sendiri; 👁️*aud |
| 27 | `finance.expense.create` | ✅ | ⚠️ | ❌ | ❌ | Manager ≤ Rp500.000 + bukti |
| 28 | `report.view` | ✅ | ✅ | ❌ | ❌ | Manager: cabangnya; 👁️*aud |
| 29 | `report.profit.view` | ✅ | ✅ | ❌ | ❌ | 👁️*aud |
| 30 | `report.cost.view` | ✅ | ✅ | ❌ | ❌ | 👁️*aud |
| 31 | `data.export` | ✅ | ⚠️ | ❌ | ❌ | Diwatermark + audit + rate limit; Manager: cabangnya |
| 32 | `user.manage` | ✅ | ⚠️ | ❌ | ❌ | Manager: hanya kasir/staff cabangnya; tidak assign role > dirinya |
| 33 | `user.reset_password` | ✅ | ⚠️ | ❌ | ❌ | Manager: bawahan sendiri di cabangnya |
| 34 | `device.enroll` | ✅ | ✅ | ❌ | ❌ | PC baru → audit |
| 35 | `settings.tax.update` | 🔐 | ❌ | ❌ | ❌ | Step-up 2FA + effective-date + audit |
| 36 | `settings.discount_policy.update` | ✅ | ❌ | ❌ | ❌ | — |
| 37 | `settings.business.update` | ✅ | ❌ | ❌ | ❌ | 👁️*aud |
| 38 | `digital.provider.manage` | 🔐 | ❌ | ❌ | ❌ | Step-up 2FA + enkripsi kredensial |
| 39 | `digital.markup.update` | ✅ | ⚠️ | ❌ | ❌ | Manager: dalam batas margin policy |
| 40 | `audit.view` | ✅ | ⚠️ | ❌ | ❌ | Manager: cabangnya; 👁️*aud |
| 41 | `audit.export` | ✅ | ❌ | ❌ | ❌ | 👁️*aud |
| 42 | `backup.trigger` | ❌ | ❌ | ❌ | ❌ | Realm platform (2 orang) — tak di-seed ke tenant |
| 43 | `backup.restore` | ❌ | ❌ | ❌ | ❌ | Realm platform (2 orang + audit) — tak di-seed ke tenant |

**Cek integritas**: 0 sel kosong; 0 permission tanpa role tenant (semua baris punya minimal satu ✅/⚠️/🔐/👁️; baris 42–43 sengaja ❌ semua karena realm platform, lihat catatan §B). `auditor` tidak masuk seeder; izin bertanda `👁️*aud` adalah izin read-only yang akan dipindah/ditambah ke `auditor` saat role diaktifkan (D-009 menunda auditor).

## D. Approval berjenjang (`approval_rules` + `approval_requests`)

Setiap approval menghasilkan baris `approval_requests(requested_by, action, target_type, target_id, payload, status, decided_by, decided_at, reason)` + entri `audit_logs`. **Creator ≠ approver** di semua baris (kolom "SoD test" merujuk §E).

| # | Aksi | Threshold | Approver role | Field wajib | Efek bila ditolak |
|---|---|---|---|---|---|
| D1 | `sale.void` | ≤ Rp50.000 **dan** ≤ 15 menit setelah transaksi | `manager` | reason | Transaksi tetap `confirmed`; 422 |
| D2 | `sale.void` | > Rp50.000 s.d. Rp500.000 | `manager` | reason + note | idem |
| D3 | `sale.void` | > Rp500.000 **atau** di luar window 15 menit | `owner` | reason + note + device_id | idem; alert `VoidAnomaly` |
| D4 | `sale.refund` | ≤ Rp50.000 | `manager` | reason | Refund tidak diproses; 422 |
| D5 | `sale.refund` | > Rp50.000 **atau** > jumlah dibayar | `owner` | reason + kontrol `SUM(refund) <= captured` | 422 |
| D5b | reversal/refund apa pun | > **7 hari bisnis** sejak transaksi | — | **tidak diizinkan sistem** (batas keras) | 403; koreksi hanya lewat jurnal manual owner + note |
| D6 | `sale.discount.apply` / `sale.discount.override` | > batas kasir (5% / Rp20.000) | `manager` | reason | Diskon ditolak; transaksi lanjut harga normal |
| D7 | `sale.discount.override` | > 15% **atau** > Rp200.000 | `owner` | reason + note | idem |
| D8 | `product.update.cost_price` | delta > **20%** dari cost terakhir | `owner` | reason + delta% | Cost tetap nilai lama; audit percobaan |
| D9 | `stock.adjust` (loss) | > **Rp100.000** per adjustment | `owner` | reason (dropdown) + **foto bukti** | Adjustment dibatalkan; stok tetap |
| D10 | `customer.receivable.writeoff` | **semua nominal** (> Rp0) | `owner` | reason + bukti | Piutang tetap terbuka; laporan write-off tidak dibuat |
| D11 | `cash.shift.close` | variance ≠ 0 **s.d. Rp10.000** | — (alasan wajib, tanpa approval) | penjelasan selisih | Shift tetap `open`; tidak bisa tutup buku |
| D11b | `cash.shift.close` | variance > **Rp10.000** s.d. Rp100.000 | `manager` (approver ≠ kasir penutup) | penjelasan selisih | Shift tetap `open`; tidak bisa tutup buku |
| D12 | `cash.shift.close.variance` (eskalasi) | variance > **Rp100.000** | `owner` | penjelasan + note | idem; alert Critical |
| D13 | `settings.tax.update` | semua perubahan | `owner` + **step-up 2FA** | effective_date + dasar (PKP/non-PKP) | Pengaturan pajak tidak berubah |
| D14 | `digital.provider.manage` | semua perubahan kredensial | `owner` + **step-up 2FA** | alasan rotasi + provider | Kredensial lama tetap; audit |
| D15 | `product.delete` | semua (soft-delete) | `owner` | reason + cek stok=0 & tanpa transaksi | Produk tidak dihapus; saran arsip |
| D16 | `finance.expense.create` (manager) | > Rp500.000 | `owner` | reason + bukti (nota) | Expense tidak tercatat |
| D17 | `data.export` (manager) | semua export cabang | `owner` | filter + jumlah baris | Export ditolak |

**Aturan threshold**: angka eksak di atas; yang ditandai `[ASUMSI]` (D12, D8%, D9, D2/D3 batas Rp500.000) belum dikonfirmasi owner dan dapat direvisi lewat DECISION_LOG tanpa mengubah struktur tabel. Diskon %, void nominal, dan window 15 menit mengikuti 03-security-critique §3 (V-01, V-11).

## E. Separation of duties (dapat diuji)

| # | Aturan | Enforcement | Nama test |
|---|---|---|---|
| E1 | **Creator ≠ approver** untuk void/refund/diskon/writeoff/variance | service menolak bila `decided_by == requested_by` | `ApprovalSoDTest` |
| E2 | **Larangan hard delete** catatan finansial (transaksi, jurnal, audit, mutasi stok) | trigger `RAISE EXCEPTION` + reversal-only | `NoHardDeleteTest` |
| E3 | **Kasir hanya melihat shift sendiri** (`sale.view`, `cash.view`, reprint) | scope query `shift_id = current_shift` | `CashierShiftScopeTest` |
| E4 | **Manager hanya cabangnya** (semua resource ber-`branch_id`) | `BranchScopeTest` matriks route | `BranchScopeTest` |
| E5 | **Hanya owner/manager boleh ubah harga modal**; delta > 20% → owner | Policy `product.update.cost_price` + D8 | `CostPricePermissionTest` |
| E6 | **Hanya owner/manager boleh lihat profit**; kasir/staff tidak menerima field profit | Policy `report.profit.view` + API Resource `when()` | `ProfitVisibilityTest` |
| E7 | **Approver tutup shift ≠ kasir penutup** (variance) | `cash.shift.close.variance` menolak self-close | `ShiftVarianceSoDTest` |
| E8 | **Kasir tidak bisa naikkan role sendiri** | `user.manage` scope + `RoleEscalationTest` | `RoleEscalationTest` |
| E9 | **Kasir tidak bisa approve aksi finansial di atas batasnya** | `ApprovalBypassTest` | `ApprovalBypassTest` |
| E10 | **Cross-tenant selalu 404**, cross-cabang 403 | Policy + tenant scope | `TenantIsolationTest` / `BranchScopeTest` |
| E11 | **Audit append-only**; platform_admin tidak bisa hapus | `AuditTamperTest` | `AuditTamperTest` |
| E12 | **Step-up 2FA wajib** untuk tax/provider/backup | middleware step-up | `StepUp2FATest` |

## F. Kolom/data yang tidak boleh dikirim ke klien

Aturan tunggal: **filter di lapisan API/Resource (`when()`/`whenHas()` + FormRequest whitelist), bukan CSS/JS.** Data sensitif tidak boleh ada di response JSON untuk role tanpa izin.

| Data | Role yang BOLEH menerima | Role yang HARUS difilter di API | Contoh endpoint |
|---|---|---|---|
| `cost_price` (harga modal) | owner, manager | kasir, staff | `GET /api/v1/products`, `GET /api/v1/products/{id}` |
| `margin`, `profit` per baris | owner, manager | kasir, staff | `GET /api/v1/transactions`, `GET /api/v1/reports/profit` |
| `nilai_stok` (stok × modal) | owner, manager | kasir, staff | `GET /api/v1/products/stock-value` |
| Saldo kas & `cash_expected` (selain shift sendiri) | owner, manager (+ kasir shift sendiri) | kasir (shift lain), staff | `GET /api/v1/finance/cash` |
| `cash_counted`/`variance` shift lain | owner, manager | kasir (shift lain) | `GET /api/v1/shifts` |
| PII pelanggan (HP, NIK, alamat) | owner, manager (+ kasir pelanggan transaksi aktif) | kasir (di luar transaksi aktif), staff | `GET /api/v1/customers` |
| Audit log detail (`before`/`after`, IP) | owner (+ auditor nanti) | manager (cabangnya saja), kasir, staff | `GET /api/v1/audit-logs` |
| Kredensial provider (API key/secret) | **tidak ada** (server-side hanya; tidak pernah di response) | semua role | `GET /api/v1/digital/providers` |
| Stack trace / SQL detail | **tidak ada** | semua role | semua endpoint error |

**Bukti uji**: `ProfitVisibilityTest` + `PiiFieldFilterTest` memverifikasi response JSON kasir **tidak mengandung** key `cost_price`/`margin`/`profit`/`hp`/`nik`. Bila key bocor walau tersembunyi di UI → test gagal.

## G. Security gate rilis (masuk CI, wajib exit 0)

Checklist mekanis dari 03-security-critique §10 yang **relevan dengan izin & isolasi** (bukan duplikasi seluruh gate).

**Akses & isolasi**

- [ ] `TenantIsolationTest` — user Tenant B → resource Tenant A = **404**; gagal bila route baru tanpa entri matriks.
- [ ] `RlsBypassTest` — role aplikasi non-superuser, `app.tenant_id=A`, `SELECT` baris B = 0.
- [ ] `BranchScopeTest` — kasir cabang A → resource cabang B = 404/403.
- [ ] `IdorReceiptTest` — unduh struk/foto tenant lain = 403.
- [ ] `NotWithoutGlobalScopesTest` — lint gagal bila `withoutGlobalScopes()` di luar whitelist.

**Role & privilege**

- [ ] `RoleEscalationTest` — `PATCH /users/{self}` `role=owner` → role tidak berubah.
- [ ] `MassAssignmentTest` — body memuat `role`/`tenant_id`/`branch_id`/`cost_price`/`status` → ditolak/diabaikan.
- [ ] `PermissionMatrixTest` — setiap sel ❌ di §C → 403; setiap sel ✅ → 2xx.
- [ ] `ApprovalBypassTest` — void/refund > threshold tanpa approval → 403/422.
- [ ] `ApprovalSoDTest` — approver = requester → ditolak.
- [ ] `ShiftVarianceSoDTest` — kasir penutup tidak bisa approve variance-nya sendiri.
- [ ] `StepUp2FATest` — `settings.tax.update`/`digital.provider.manage` tanpa step-up → 403.
- [ ] `PinLockoutTest` — 5 PIN salah → lockout + audit.

**Field filtering (data tidak boleh bocor)**

- [ ] `ProfitVisibilityTest` — response kasir tanpa `cost_price`/`margin`/`profit`.
- [ ] `PiiFieldFilterTest` — response tanpa izin `customer.pii.view` tanpa `hp`/`nik`/`alamat`.
- [ ] `CostPricePermissionTest` — staff/kasir ubah cost → 403; delta > 20% tanpa owner → 422.

**Audit & durability**

- [ ] `AuditTamperTest` — `UPDATE`/`DELETE audit_logs` → error DB.
- [ ] `AuditChainVerifyTest` — hash dimodifikasi → `VerifyAuditChain` gagal & alert.
- [ ] `NoHardDeleteTest` — `DELETE` pada catatan finansial ditolak; reversal diterima.
- [ ] `AuditPiiRedactionTest` — log tidak memuat PIN/token/nomor HP penuh.

**Konsistensi uang (dampak izin approval)**

- [ ] `DoubleVoidRaceTest` — 2 void paralel → tepat 1 sukses.
- [ ] `DoubleSubmitTest` — `Idempotency-Key` sama → 1 transaksi.
- [ ] `RefundCapTest` — `SUM(refund) <= captured`.
- [ ] `MoneyTypeTest` — tidak ada FLOAT/DOUBLE; `SUM(items) == total`.

---

## Catatan penutup

1. **Perbedaan dengan draf 03-security-critique §4**: draf memakai nama role `cashier`; dokumen kanonik ini memakai `kasir` (selaras D-009). Draf juga menampilkan kolom `Auditor`; sesuai D-009, `auditor` **ditunda** dan dikeluarkan dari seeder `role_permissions` — izin read-only yang nanti dipegangnya ditandai `👁️*aud` di §C.
2. Draf `sale.void` untuk manager tanpa batas nominal; dokumen kanonik memberi batas `≤ Rp500.000` (D3 = > Rp500.000 → owner) agar konsisten dengan D-008 butir 5 (approval berjenjang untuk void di atas threshold).
3. Permission `cash.shift.close.variance` dan `report.view` adalah penambahan dari draf §4 karena D-010 butir 1 membutuhkan izin approver variance eksplisit dan §D butuh laporan non-profit terpisah dari profit.
4. Seluruh threshold nominal yang belum dikonfirmasi owner ditandai `[ASUMSI]` di §D; wajib ditutup sebelum rilis (selaras DECISION_LOG A-4).
