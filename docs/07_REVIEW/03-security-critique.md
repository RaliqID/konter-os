# 03 — Security & RBAC Critique (KONTER OS)

> Lane: @security-reviewer (read-only) · 2026-11-25 · Sumber: `docs/00_DISCOVERY/vision-input.md` + 7 skill keamanan (`security-master`, `threat-modeling`, `auth-security`, `owasp-top10-checklist`, `payments`, `secret-scan`, `sharp-edges`)
> Repo masih kosong — seluruh temuan adalah temuan **desain**, bukan temuan kode.
> Setiap klaim hukum/eksternal diberi URL. Sumber sekunder / belum terkonfirmasi ke naskah resmi ditandai `[PERLU VERIFIKASI]`.

---

## 1. Verdict ringkas

**Skor keamanan desain saat ini: 5/10.**

Naik dari baseline tipikal (2–3/10) karena vision-input sudah benar di beberapa titik kritis: larangan transaksi digital palsu, snapshot harga modal/jual saat transaksi, larangan hard-delete transaksi finansial, "semua endpoint memvalidasi kepemilikan toko & izin pengguna", dan "backup bisa dipulihkan, bukan hanya berhasil dibuat". Itu bahasa orang yang pernah kena.

Tapi 5/10 karena sistem ini menyimpan **uang orang lain** dan menopang **kepercayaan pemilik konter terhadap pegawainya**, sementara tiga fondasi terkuatnya masih berupa kata benda tanpa isi:

- "Butuh RBAC" — 3 role. Tidak cukup. Tidak ada approval berjenjang, tidak ada pemisahan "lihat harga modal" dari "ubah harga modal", tidak ada batas nominal diskon.
- "audit_logs" — tabel disebut, tapi tidak ada sifat append-only, tidak ada anti-tamper, tidak ada deteksi anomali. Audit log yang bisa diedit admin adalah dekorasi.
- Multi-tenant disebut sebagai arah, tapi tidak ada model isolasi. Untuk SaaS, isolasi bocor **satu kali** = kematian produk.

Ancaman yang tidak terlihat di dokumen sama sekali: **kasir adalah penyerang utama**, bukan hacker. Kasir punya akses sah, tahu alur, tahu celah proses, dan motif harian berupa uang tunai. Semua kontrol di bawah harus dirancang melawan insider dengan akses sah, bukan hanya melawan penyerang eksternal.

### Persona ancaman utama (urut prioritas dampak)

| # | Persona | Akses | Motif | Vektor khas |
|---|---|---|---|---|
| P1 | **Kasir nakal** | Authenticated, PC kasir, shift aktif | Uang tunai harian, tutup selisih kas | Void setelah pelanggan pulang, jual tanpa struk, markup pulsa, stok hilang dicatat "rusak" |
| P2 | **Pegawai mantan / disgruntled** | Sesi/token belum dicabut, tahu PIN, tahu proses | Balas dendam, jual data | Login pakai sesi lama, unduh data pelanggan, bocorkan kredensial |
| P3 | **Integrator/provider pulsa** | Kanal callback ke sistem | (a) gagal bayar senyap, (b) manipulasi saldo/markup | Callback palsu, replay callback, callback tanpa signature |
| P4 | **Penyerang eksternal** | Internet | Dump data, ransomware | Credential stuffing, IDOR scan, object storage terbuka, SSRF ke metadata VPS |
| P5 | **Pemilik konter sebagai penyewa SaaS** | Full akses tenant sendiri | Lihat data tenant lain | IDOR lintas tenant, eksploit `withoutGlobalScopes`, manipulasi header tenant |
| P6 | **Operator platform / VPS compromise** | Root VPS | — | Ambil `.env`, DB, API key provider, **tulis ulang audit log** |

---

## 2. Threat model (STRIDE)

Aset kritis + ancaman. Kolom "Kontrol" harus implementable dan punya lokasi.

| Aset | Ancaman (STRIDE) | Aktor | Dampak | Kontrol konkret (lokasi) |
|---|---|---|---|---|
| **Transaksi penjualan** | **T**ampering: ubah/void transaksi lama untuk hapus penjualan nyata (uang masuk kantong) | P1, P3 | Uang hilang tanpa jejak laporan | `transactions` immutable setelah `COMPLETED` (trigger Postgres `BEFORE UPDATE` menolak perubahan `amount_*`); koreksi hanya lewat baris `reversals`; `void` butuh approval + reason (`approval_requests`); audit hash-chain |
| **Transaksi penjualan** | **R**epudiation: kasir menyangkal pernah void transaksi | P1 | Sengketa tidak bisa diselesaikan | Audit append-only dengan actor snapshot + IP + device_id + reason wajib (`audit_logs`) |
| **Transaksi penjualan** | **S**poofing: kirim ulang request void/sale (replay) | P1, P4 | Double-void → stok dikembalikan dua kali | `Idempotency-Key` unik di DB (`UNIQUE(tenant_id, idempotency_key)`); `POST /api/v1/sales` idempoten |
| **Transaksi penjualan** | **T**ampering: race double-void dua tab/dua PC | P1 | Stok + kas korup | `UPDATE transactions SET status='VOIDED' WHERE id=$1 AND status='COMPLETED'` + cek `rowCount()`; `pg_advisory_xact_lock` per transaksi; `UNIQUE(transaction_id, product_id, movement_type)` di `stock_movements` |
| **Saldo kas** | **T**ampering: ambil kas, tutup shift dengan "pending"/selisih dibulatkan | P1 | Uang langsung hilang | Rekonsiliasi kas wajib: `shift_closings.cash_expected` vs `cash_counted`, selisih ≠ 0 **wajib alasan + approval manager**; `cash_movements` ledger append-only; alert selisih harian |
| **Saldo kas** | **I**nfo Disclosure: angka kas & profit terlihat oleh semua | P1, P6 | Kebocoran data bisnis | `report.profit.view`, `cash.view` permission terpisah; response API menyembunyikan kolom tanpa izin (API Resource `when()`), bukan hanya sembunyikan UI |
| **Stok** | **T**ampering: stok hilang dicatat `adjustment` "rusak"/"hilang" | P1 | Barang hilang disamarkan jadi selisih sistem | `stock_adjustments` butuh approval per nilai (mis. > Rp100.000 → owner); alasan terstruktur (dropdown + wajib foto bukti); rasio "rusak" per SKU/bulan dipantau vs baseline |
| **Stok** | **T**ampering: matikan validasi stok → jual stok minus lalu tulis ulang | P1/P5 | Stok tidak bisa dipercaya | `CHECK (quantity_on_hand >= 0)` di level DB (bukan hanya aplikasi); `stock_movements` sebagai sumber tunggal; opname rekonsiliasi terjadwal |
| **Piutang** | **T**ampering: hapus piutang pelanggan (kasih gratisan ke teman) | P1 | Kerugian langsung + data tidak akurat | Penghapusan piutang = `receivable_writeoff` **owner-only**, wajib reason + bukti; tidak pernah `DELETE`, hanya baris reversal; laporan write-off mingguan wajib dibaca ulang owner |
| **Saldo/markup produk digital** | **T**ampering: turunkan markup jual, jual ke diri sendiri, atau tandai `SUCCESS` padahal gagal | P1, P3 | Margin hilang / provider nagih biaya | Markup & harga modal digital = snapshot immutable per transaksi; status hanya berubah lewat state machine dari callback terverifikasi + re-fetch status API; rekonsiliasi harian saldo provider vs ledger |
| **Saldo/markup produk digital** | **S**poofing: callback palsu dari pihak ketiga | P3, P4 | Transaksi ditandai sukses padahal tidak ada | Verifikasi signature **wajib** (lihat §8); endpoint webhook tidak terekspos di UI; IP allowlist sebagai lapis tambahan (bukan pengganti) |
| **Kredensial** | **S**poofing: credential stuffing / brute force | P4 | Account takeover | Rate limit login (mis. 5/menit per IP+email) + lockout eksponensial; Argon2id; no user enumeration; 2FA owner wajib |
| **Kredensial** | **S**poofing: sesi kasir masih hidup setelah resign | P2 | Akses tak sah pasca-offboarding | `users.status='disabled'` + cabut **semua** token + hapus sesi Redis + unbind device dalam satu transaksi; jangan andalkan "lupa password" |
| **Kredensial** | **E**levation: kasir ubah role sendiri / pakai PIN owner | P1 | Naik ke akses penuh | Role **tidak pernah** dari request body; `$fillable` whitelist; PIN bersifat step-up per-aksi, bukan login; PIN tidak diwariskan antar user |
| **Audit log (aset itu sendiri)** | **R**epudiation / **T**ampering: admin/platform edit atau hapus log | P6, P5 | Semua bukti hilang, fraud tak terbukti | Append-only via `REVOKE UPDATE, DELETE` + trigger `RAISE EXCEPTION`; hash chain; anchor eksternal (lihat §5) |
| **PII pelanggan** | **I**nfo Disclosure: dump data pelanggan + nomor HP | P4, P6 | Kewajiban notifikasi UU PDP 3×24 jam + denda s.d. 2% pendapatan | Enkripsi kolom sensitif (nomor HP, NIK, alamat) + akses berbasis peran; RLS multi-tenant; audit akses ke data pelanggan |
| **PII pelanggan** | **T**ampering: hapus data pelanggan untuk menutupi piutang | P1 | Data tidak konsisten | Soft delete + audit; penghapusan permanen mengikuti hak subjek data UU PDP, bukan aksi bebas kasir |

---

## 3. Vektor fraud konter & kontrol (preventif / detektif / forensik)

### V-01 — Transaksi void setelah pelanggan pulang

Skenario: pelanggan bayar tunai Rp500.000, kasir catat jual, lalu void transaksi dan kantongi uang; stok dikembalikan "seolah batal".

- **Preventif**: void hanya boleh selama shift aktif dan ≤ N menit setelah transaksi (default 15 menit); di luar itu butuh approval manager. `PATCH /api/v1/sales/{id}/void` memeriksa `shift_id == current_shift` **dan** `now() - completed_at <= window`.
- **Detektif**: rasio void per kasir/hari; void ≥ 2σ dari baseline 30 hari; alert jika void dilakukan setelah `shift_closed_at`. Job harian `DetectVoidAnomaly`.
- **Forensik**: `audit_logs` mencatat `before`/`after` status, actor, IP, device_id, alasan; rantai hash membuktikan log tidak diubah.

### V-02 — Jual tanpa struk (uang langsung kantong)

Skenario: pelanggan tidak minta struk, kasir tidak catat transaksi.

- **Preventif**: tidak ada kontrol teknis sempurna (transaksi yang tidak pernah dibuat tidak bisa di-void). Kontrol nyata: stok fisik berkurang tapi penjualan tidak nambah → **opname terjadwal** vs `stock_movements`; POS tidak boleh punya mode "jual tanpa simpan".
- **Detektif**: selisih stok harian/mingguan per SKU (opname cepat untuk barang bernilai tinggi: HP/aksesoris mahal); alert stok turun tanpa `sale`/`adjustment`/`purchase`.
- **Forensik**: `stock_movements` sebagai ledger; gap antara fisik dan ledger = titik investigasi; CCTV adalah kontrol organisasi, bukan sistem.

### V-03 — Markup pulsa dimanipulasi

Skenario: sistem punya `cost_price` & `sell_price` digital; kasir turunkan sell 25.000 → 23.000, sisa 2.000 diambil tunai dari pelanggan.

- **Preventif**: `digital_products.sell_price` hanya bisa diubah oleh role dengan `digital.markup.update`; tanpa permission, POS memakai `sell_price` server-side (bukan input kasir). **Harga dari klien tidak pernah dipercaya** (selaras `payments` skill: amount selalu dari server).
- **Detektif**: deteksi deviasi `sell_price` aktual vs harga master per kasir; rata-rata margin pulsa per kasir vs baseline; alert jika pola harga berubah.
- **Forensik**: struktur `digital_transactions` menyimpan `cost_price_snapshot` + `sell_price_snapshot` + `provider_ref` + actor; perubahan master harga tercatat di audit dengan effective date.

### V-04 — Stok hilang dicatat "rusak"

- **Preventif**: `stock_adjustments` alasan terstruktur (dropdown: rusak/expired/hilang/salah input); window wajib 30 hari; **approval berjenjang** berdasarkan nilai kerugian; foto bukti opsional-wajib untuk kerugian besar.
- **Detektif**: rasio `reason='rusak'` per SKU/bulan vs penjualan SKU; rasio adjustment-loss per pegawai vs baseline; alert jika pegawai tertentu selalu di akhir bulan.
- **Forensik**: setiap adjustment = baris `stock_movements` + `audit_logs` (before/after quantity, actor, approver).

### V-05 — Harga modal diturunkan lalu HPP dipalsukan

Skenario: turunkan `cost_price` produk → penjualan lama terlihat profit besar (atau sebaliknya, untuk menyembunyikan selisih).

- **Preventif**: `cost_price` change wajib permission `product.cost.update` (manager/owner); perubahan > X% dari harga modal terakhir butuh approval owner; perubahan HPP **tidak boleh mengubah transaksi lama** (snapshot price sudah ada).
- **Detektif**: audit track perubahan `cost_price` dengan delta % & actor; alert jika seorang user mengubah `cost_price` lalu terjadi penjualan produk itu dalam 24 jam.
- **Forensik**: `product_cost_history` append-only + audit; snapshot `cost_price_snapshot` di `transaction_items` menjadi pembanding independen.

### V-06 — Utang pelanggan dihapus (kasih ke teman)

- **Preventif**: `receivable_writeoff` **owner-only**; tidak ada endpoint `DELETE` untuk piutang; hanya reversal yang menambah baris.
- **Detektif**: laporan write-off mingguan; jumlah & nilai write-off per hari; alert jika write-off muncul untuk pelanggan dengan riwayat normal; alert jika write-off berkorelasi dengan kasir tertentu.
- **Forensik**: `receivables` + `receivable_payments` + reversal ledger + audit (reason wajib, mungkin foto/nota).

### V-07 — Uang kas diambil dan ditutup sebagai "pending"

- **Preventif**: `shift_closings` menyimpan `cash_expected`, `cash_counted`, `variance`; `variance != 0` **wajib** diisi penjelasan + approval manager; tidak bisa close shift tanpa rekonsiliasi.
- **Detektif**: tren variance per kasir (variance kecil dan konsisten = indikasi sistematis); alert jika variance berubah arah tiba-tiba.
- **Forensik**: `cash_movements` ledger append-only (semua masuk/keluar kas); audit + snapshot saldo awal/akhir shift.

### V-08 — Double-void / double-refund

- **Preventif**: state machine `COMPLETED → VOIDED` satu arah; guard `status='COMPLETED'` di `UPDATE ... WHERE`; `UNIQUE(transaction_id, movement_type)` di `stock_movements`; idempotency key.
- **Detektif**: jumlah reversal per transaksi (harus ≤ 1); alert jika ada 2 baris reversal untuk satu transaksi (harusnya mustahil).
- **Forensik**: audit mencatat tiap percobaan void (termasuk yang gagal) untuk melihat upaya berulang.

### V-09 — Transaksi digital ditandai sukses padahal gagal / pending disamarkan

- **Preventif**: state machine digital `PENDING → SUCCESS|FAILED`; perubahan hanya dari callback terverifikasi + re-fetch status ke API provider; `PENDING` **tidak pernah** dianggap sukses; job pengingat pending (`ReconcileProviderTransactions`).
- **Detektif**: rekonsiliasi harian saldo ledger vs saldo provider; hitung selisih success-rate; alert mismatch.
- **Forensik**: simpan payload callback mentah + `event_id` + signature status + timestamp (`webhook_events`), sehingga sengketa dengan provider bisa dibuktikan.

### V-10 — Pegawai mantan masih bisa masuk

- **Preventif**: offboarding = satu transaksi atomik: `status=disabled`, revoke token, purge session Redis, unbind device, rotate PIN.
- **Detektif**: alert jika login berhasil pada akun `disabled` (harusnya mustahil); alert login dari device baru.
- **Forensik**: audit login & akses pasca-status-disabled (jika ada, itu insiden).

### V-11 — Diskon sebagai jalur keluar uang

Skenario: kasir kasih diskon besar ke pelanggan komplotan/diri sendiri.

- **Preventif**: diskon punya batas nominal & persen per role; di atas batas → butuh approval PIN manager yang tercatat.
- **Detektif**: total diskon per kasir/hari; frekuensi diskon ke pelanggan yang sama; alert pola diskon.
- **Forensik**: `sales.discount_total` + approval record + audit.

### V-12 — Export data untuk dijual

- **Preventif**: `data.export` owner/manager only; export **diwatermark** + tercatat (siapa, kapan, filter apa, berapa baris); rate limit export.
- **Detektif**: alert export besar-besaran atau di luar jam operasi; alert export oleh akun yang baru dibuat.
- **Forensik**: `audit_logs` untuk setiap event export (parameter lengkap).

---

## 4. Matriks izin (resource × action × role + approval)

Model: **RBAC + scope + approval**, bukan 3 role datar.

**Role**: `owner`, `manager` (kepala cabang — **tambahan wajib**), `cashier`, `staff`, `auditor` (read-only, opsional). `platform_admin` berada di **realm berbeda** dan tidak boleh memiliki akses ke isi data tenant (hanya metadata operasional).

Permission disimpan di `permissions` (`resource.action`), di-assign lewat `role_permissions`, dan **di-scope** ke `branch_id` (kasir di cabang A tidak boleh aksi di cabang B).

### Legenda

`✅` = diizinkan · `⚠️` = diizinkan dengan batas · `🔐` = butuh approval berjenjang · `❌` = ditolak · `👁️` = read-only

| Resource.Action | Owner | Manager | Kasir | Staff | Auditor |
|---|---|---|---|---|---|
| `sale.create` | ✅ | ✅ | ✅ | ❌ | ❌ |
| `sale.view` | ✅ | ✅ | ⚠️ shift sendiri | 👁️ | 👁️ |
| `sale.void` | ✅ | 🔐 (≤ Rp500.000) | 🔐 (≤ Rp50.000, dalam window shift) | ❌ | ❌ |
| `sale.refund` | ✅ | 🔐 | 🔐 (≤ Rp50.000) | ❌ | ❌ |
| `sale.discount.apply` | ✅ (tanpa batas) | ⚠️ ≤ 15% / ≤ Rp200.000 | ⚠️ ≤ 5% / ≤ Rp20.000 | ❌ | ❌ |
| `sale.discount.override` | ✅ | 🔐 (≤ 15%) | ❌ | ❌ | ❌ |
| `sale.price_override` | ✅ | 🔐 | ❌ | ❌ | ❌ |
| `product.view` | ✅ | ✅ | ✅ | ✅ | 👁️ |
| `product.create` | ✅ | ✅ | ❌ | ❌ | ❌ |
| `product.update.sell_price` | ✅ | ✅ | ❌ | ❌ | ❌ |
| `product.update.cost_price` | ✅ | 🔐 (ubah > 20% perlu owner) | ❌ | ❌ | ❌ |
| `product.delete` | 🔐 (soft-delete only; stok=0 & tanpa transaksi; kalau tidak → arsip) | ❌ | ❌ | ❌ | ❌ |
| `product.cost_price.view` | ✅ | ✅ | ❌ | ❌ | ✅ |
| `stock.adjust` | ✅ | ✅ | ❌ | 🔐 (request, manager approve) | ❌ |
| `stock.opname` | ✅ | ✅ | ❌ | ✅ | ❌ |
| `purchase.create` | ✅ | ✅ | ❌ | ⚠️ request | ❌ |
| `purchase.update.cost` | ✅ | 🔐 | ❌ | ❌ | ❌ |
| `customer.receivable.writeoff` | 🔐 (wajib reason + bukti) | ❌ | ❌ | ❌ | ❌ |
| `customer.pii.view` | ✅ | ✅ | ⚠️ HANYA untuk transaksi aktif | ❌ | ✅ |
| `cash.shift.open` | ✅ | ✅ | ✅ | ✅ | ❌ |
| `cash.shift.close` | ✅ | ✅ | ⚠️ + rekonsiliasi wajib (variance≠0 → approval) | ✅ | ❌ |
| `cash.reconcile` | ✅ | ✅ | ❌ | ❌ | 👁️ |
| `cash.view` | ✅ | ✅ | ⚠️ saldo shift sendiri | ❌ | 👁️ |
| `finance.expense.create` | ✅ | ⚠️ ≤ Rp500.000 | ❌ | ❌ | ❌ |
| `report.profit.view` | ✅ | ✅ | ❌ | ❌ | 👁️ |
| `report.cost.view` | ✅ | ✅ | ❌ | ❌ | 👁️ |
| `data.export` | ✅ | ⚠️ (diwatermark + audit) | ❌ | ❌ | ❌ |
| `user.manage` | ✅ | ⚠️ (hanya kasir/staff di cabangnya) | ❌ | ❌ | ❌ |
| `user.reset_password` | ✅ | ⚠️ (bawahan sendiri) | ❌ | ❌ | ❌ |
| `settings.tax.update` | 🔐 (2FA step-up; effective-date; audit) | ❌ | ❌ | ❌ | ❌ |
| `settings.discount_policy.update` | ✅ | ❌ | ❌ | ❌ | ❌ |
| `settings.business.update` | ✅ | ❌ | ❌ | ❌ | 👁️ |
| `digital.provider.manage` | 🔐 (2FA step-up) | ❌ | ❌ | ❌ | ❌ |
| `digital.markup.update` | ✅ | ⚠️ | ❌ | ❌ | 👁️ |
| `audit.view` | ✅ | ⚠️ (cabangnya) | ❌ | ❌ | ✅ |
| `audit.export` | ✅ | ❌ | ❌ | ❌ | ✅ |
| `backup.trigger` | ❌ (platform/devops, 2 orang) | ❌ | ❌ | ❌ | ❌ |
| `backup.restore` | ❌ (platform/devops, 2 orang + audit) | ❌ | ❌ | ❌ | ❌ |

### Approval berjenjang (`approval_rules` + `approval_requests`)

| Aksi | Threshold | Approver | Wajib |
|---|---|---|---|
| `sale.void` | ≤ Rp50.000 | Manager (atau PIN manager) | reason |
| `sale.void` | > Rp50.000 | Owner | reason + note |
| `sale.void` | di luar shift/window | Owner | reason + note |
| `sale.discount` | > batas kasir | Manager | reason |
| `product.update.cost_price` | delta > 20% | Owner | reason |
| `stock.adjust` (loss) | > Rp100.000 | Owner | reason + foto |
| `customer.receivable.writeoff` | semua nominal | Owner | reason + bukti |
| `shift.close` | variance ≠ 0 | Manager | penjelasan selisih |
| `settings.tax.update` | semua | Owner + 2FA | effective date |
| `digital.provider.manage` | semua | Owner + 2FA | — |

Tabel DB: `roles`, `permissions`, `role_permissions`, `user_role_assignments(user_id, role_id, branch_id)`, `approval_rules(action, scope, threshold_amount, approver_role)`, `approval_requests(requested_by, action, target_type, target_id, payload, status, decided_by, decided_at, reason)`. Setiap approval menghasilkan `audit_logs` entry.

---

## 5. Audit trail forensik (desain + deteksi anomali)

`audit_logs` sebagai kata benda tidak berguna. Desain konkret:

### 5.1 Skema

```
audit_logs (
  id            BIGSERIAL PRIMARY KEY,
  tenant_id     UUID NOT NULL,
  branch_id     UUID NULL,
  seq           BIGINT NOT NULL,          -- urut per tenant
  actor_user_id UUID NULL,                -- NULL = sistem/job
  actor_role    TEXT NOT NULL,            -- snapshot role saat aksi
  actor_label   TEXT NOT NULL,            -- nama + username snapshot
  action        TEXT NOT NULL,            -- 'sale.void', 'product.update.cost_price'
  resource_type TEXT NOT NULL,
  resource_id   TEXT NOT NULL,
  before        JSONB NULL,
  after         JSONB NULL,
  reason        TEXT NULL,                -- wajib untuk aksi berisiko (dienforce di app)
  ip            INET NULL,
  user_agent    TEXT NULL,
  device_id     TEXT NULL,
  request_id    TEXT NOT NULL,            -- korelasi lintas layanan
  result        TEXT NOT NULL,            -- 'ok' | 'denied' | 'error'
  created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
  prev_hash     CHAR(64) NULL,
  hash          CHAR(64) NOT NULL,
  UNIQUE (tenant_id, seq)
)
```

### 5.2 Append-only (3 lapis)

1. **Hak akses DB**: `REVOKE UPDATE, DELETE, TRUNCATE ON audit_logs FROM app_role;` — aplikasi hanya punya `INSERT` + `SELECT` pada tabel ini. Gunakan role DB terpisah `audit_writer` dengan hanya `INSERT`.
2. **Trigger**: `BEFORE UPDATE OR DELETE ON audit_logs` → `RAISE EXCEPTION 'audit_logs is append-only'`. Pastikan role aplikasi bukan owner tabel dan tabel di-`FORCE ROW LEVEL SECURITY` bila perlu (owner menembus RLS kecuali FORCE) — lihat §7 dan [Postgres Row Security Policies](https://www.postgresql.org/docs/current/ddl-rowsecurity.html).
3. **Hash chain**: `hash = SHA256(prev_hash || seq || tenant_id || action || resource_type || resource_id || canonical_json(before) || canonical_json(after) || actor_user_id || created_at || reason)`. `prev_hash` diambil dari `audit_chain_heads(tenant_id, last_seq, last_hash)` dengan `SELECT ... FOR UPDATE` di dalam transaksi penulisan → serialisasi per tenant.

### 5.3 Anchor eksternal (anti-rewrite oleh admin/platform)

Rantai hash di dalam DB yang sama **tidak** melindungi dari admin/superuser yang bisa menulis ulang seluruh rantai (dan hitung ulang semua hash). Mitigasi:

- Job harian (`AnchorAuditChain`) menulis `(tenant_id, last_seq, last_hash, anchored_at)` ke **object storage dengan Object Lock (WORM)** atau log sink append-only eksternal, ditandatangani dengan kunci di luar VPS.
- Verifikasi: job `VerifyAuditChain` menghitung ulang rantai dan membandingkan `last_hash` dengan anchor terakhir. Mismatch = insiden P1, bukan sekadar log warning.

### 5.4 Deteksi anomali (apa yang owner lihat)

`DetectAnomalies` — job harian, output ke tabel `alerts` + notifikasi owner:

| Rule | Kondisi | Severity |
|---|---|---|
| Void rate | void/kasir/hari > 3% ATAU > 2σ baseline 30 hari | High |
| Void pasca-shift | void dengan `created_at` setelah `shift_closed_at` | Critical |
| Void lambat | void > window N menit | High |
| Diskon | total diskon/kasir/hari > ambang | Medium |
| Cost change + sale | `cost_price` diubah lalu ada sale produk itu dalam 24 jam | High |
| Adjustment rusak | rasio `reason='rusak'` per SKU > 1%/bulan | Medium |
| Write-off piutang | semua write-off (selalu lapor) | High |
| Cash variance | `abs(variance) > 0` → lapor; > Rp100.000 → Critical | High |
| Device baru | login kasir dari `device_id` tak dikenal | Medium |
| Login disabled | login sukses akun `disabled` | Critical |
| Digital mismatch | selisih ledger vs saldo provider | Critical |
| Export besar | export > N baris atau di luar jam | Medium |
| DB write gagal audit | `audit_logs` insert gagal tapi aksi berlanjut | Critical |

Setiap alert menyimpan referensi `audit_logs.id` agar bisa drill-down.

---

## 6. AuthN/AuthZ & sesi

### 6.1 Pilihan: Sanctum token vs SPA cookie/CSRF

**Untuk PC kasir & dashboard web: cookie sesi (Sanctum SPA mode), bukan bearer token.**

Alasan: bearer token yang disimpan di `localStorage` bisa dicuri XSS dan dipakai dari mana saja. Sanctum SPA mode memakai cookie sesi + CSRF + `HttpOnly`, sehingga XSS tidak langsung memberi token ([Laravel Sanctum docs](https://laravel.com/docs/12.x/sanctum)).

Konfigurasi wajib (`config/sanctum.php`, `config/session.php`, `config/cors.php`):

| Setelan | Nilai | Alasan |
|---|---|---|
| `SANCTUM_STATEFUL_DOMAINS` | daftar eksplisit domain SPA | Ini **adalah** batas kepercayaan; jangan masukkan domain yang tidak dikendalikan |
| `SESSION_DOMAIN` | `.domain.com` | Cookie lintas subdomain SPA↔API |
| `SESSION_SECURE_COOKIE` | `true` | HTTPS only |
| `SESSION_HTTP_ONLY` | `true` (default) | Anti-XSS |
| `SESSION_SAME_SITE` | `lax` | Blokir CSRF dasar |
| `SESSION_ENCRYPT` | `true` | Cookie opsional terenkripsi |
| `SESSION_LIFETIME` | 15 (idle) | Kasir tinggalkan PC |
| `SESSION_DRIVER` | `redis` | Mendukung purge sesi saat offboarding |
| `supports_credentials` (CORS) | `true` + origin allowlist eksplisit | Tidak boleh `*` |

**Catatan**: `SESSION_SAME_SITE=strict` bisa merusak alur redirect; uji dulu. Jangan pernah `SameSite=None` tanpa `Secure` + token.

**Mobile owner & integrasi (tokens)**: Sanctum personal access token, dengan `abilities` spesifik, `expires_at` wajib, dan **tidak** boleh `['*']`. Token hanya untuk: aplikasi mobile owner, integrasi internal. Jangan pakai token untuk web dashboard.

### 6.2 Device binding untuk PC kasir

Problem nyata: PC kasir berbagi satu layar; satu orang login, lalu ditinggal. Solusi:

- Tabel `cashier_devices(id, tenant_id, branch_id, device_id (UUID), label, enrolled_by, enrolled_at, last_seen_at, revoked_at)`.
- Saat login, klien mengirim `device_id` (UUID yang digenerate sekali, disimpan di PWA, **bukan** fingerprint browser yang bisa dipalsukan).
- Sesi menyimpan `device_id`; middleware `BindSessionToDevice` menolak request jika `device_id` sesi ≠ `device_id` request.
- PC baru harus di-enroll oleh owner/manager (`device.enroll`) dan tercatat di audit.
- Efek samping positif: mencabut device = mematikan sesi di PC itu.

Batas kejujuran: ini bukan jaminan kriptografis (klien bisa memalsukan header). Nilainya sebagai **kontrol organisasi + deteksi**, bukan anti-hacker. Untuk jaminan lebih kuat diperlukan mTLS/kunci privat per perangkat, di luar MVP.

### 6.3 PIN cepat untuk kasir (risiko + kontrol)

Masalah yang benar: kasir butuh konfirmasi cepat untuk diskon/void tanpa login-ulang penuh. Risiko PIN: *shoulder surfing* di layar terbuka, PIN dibagikan antar pegawai, PIN jadi jalur privilege escalation.

Kontrol:

- PIN **hanya step-up re-auth** untuk aksi yang sudah diizinkan role; PIN **tidak** bisa menaikkan role. Tidak ada "login dengan PIN saja" sebagai satu-satunya faktor kecuali dipaksa (mis. mode shift) dan harus tetap terikat sesi + device.
- PIN milik **user**, bukan milik toko. Dilarang ada "PIN semua pegawai = 123456".
- PIN di-hash Argon2id seperti password (PIN = rahasia, jangan disimpan plaintext).
- Maks 5 percobaan → lockout + audit + notifikasi.
- PIN expires (mis. 90 hari) dan dirotasi saat offboarding.
- Aksi yang di-approve via PIN tetap ditulis ke `audit_logs` dengan `approved_by=<user yang PIN-nya dipakai>`, plus `requested_by`.

### 6.4 2FA owner

- **Wajib** TOTP untuk `owner` (dan direkomendasikan `manager`). WebAuthn lebih baik jika tim mau menambah dependensi.
- Recovery code sekali-pakai, disimpan ter-hash, ditampilkan sekali.
- Aksi `settings.tax.update`, `digital.provider.manage`, `backup.restore`, `user.manage` (buat owner baru) → **step-up 2FA** meski sesi sudah aktif (re-verify, bukan hanya login).

### 6.5 Reset password, offboarding, rate limit

| Kontrol | Implementasi |
|---|---|
| Reset password | Token bertanda tangan, berlaku 60 menit, sekali pakai, dicatat audit; sukses reset → **invalidasi semua sesi** |
| Rate limit login | `ThrottleRequests` per IP **dan** per email; mis. 5/menit, lockout eksponensial ([Laravel rate limiting](https://laravel.com/docs/12.x/routing#rate-limiting)) |
| User enumeration | Pesan error login seragam |
| Lockout | Setelah 10 gagal/15 menit → kunci 30 menit; notifikasi owner bila akun ber-role owner terkunci |
| Offboarding atomik | `users.status='disabled'`, hapus semua `personal_access_tokens`, `Redis::del` sesi user, `cashier_devices.revoked_at`, reset `remember_token`, reset PIN — dalam satu DB transaction + audit |
| Idle timeout | 15 menit kasir, 30 menit owner |
| Absolute lifetime | Sesi mati di akhir shift / 12 jam, mana lebih dulu |
| Session fixation | `session()->regenerate()` saat login dan saat elevasi (step-up 2FA) |
| Concurrent sessions | Batasi 1 sesi aktif per user `cashier` (shared PC) |

---

## 7. Isolasi multi-tenant & cabang

**Model: satu database, setiap baris punya `tenant_id` (dan `branch_id`), isolasi bertingkat 4 lapis.** Satu DB per tenant ditolak untuk MVP karena biaya operasional (migrasi N kali, backup N kali) — keputusan ini harus ditulis sebagai ADR.

### 7.1 Titik gagal konkret (di mana kebocoran terjadi)

| # | Titik gagal | Kenapa bocor | Lokasi |
|---|---|---|---|
| G1 | **Route model binding** resolve sebelum tenant context ada | `SubstituteBindings` jalan sebelum middleware tenant → `{sale}` ter-resolve lintas tenant | `bootstrap/app.php` middleware priority |
| G2 | `withoutGlobalScopes()` tanpa argumen | Menghapus **semua** global scope (termasuk `SoftDeletes`), bukan hanya tenant scope | report/export code |
| G3 | Raw SQL / query builder tanpa filter tenant | ORM scope tidak berlaku pada `DB::select()` | reports, dashboards |
| G4 | Queue job / console command | Job dijalankan di konteks tanpa user → tenant konteks hilang | `app/Jobs/*` |
| G5 | Validasi `exists:` rule | `exists:products,id` tidak memfilter tenant → validasi bisa mengonfirmasi keberadaan ID tenant lain | `FormRequests/*` |
| G6 | Eager loading relasi lintas-tenant | `with('sales')` pada relasi yang tidak di-scope | controllers |
| G7 | Object storage path | Foto produk/struk disimpan di path yang bisa ditebak dan publik | `filesystems.php` |
| G8 | Cache/Redis key | Key cache tanpa prefiks tenant → data silang | cache usage |
| G9 | Signed URL tanpa scope | URL struk bisa dipakai tenant lain bila tidak diverifikasi | receipt download |
| G10 | Cross-tenant admin (`platform_admin`) | Punya bypass untuk "admin" tapi dipakai untuk data tenant | admin panel |
| G11 | Nested route binding | `/branches/{branch}/sales/{sale}` — child tidak di-scope ke parent | routes/api.php |
| G12 | Header/param tenant dari klien | `X-Tenant-Id` dipercaya dari request | middleware |

### 7.2 Strategi 4 lapis

**Lapis 1 — Middleware tenant + urutan yang benar.**

`bootstrap/app.php`:

```
->withMiddleware(function (Middleware $middleware) {
    $middleware->priority([
        \Illuminate\Auth\Middleware\Authenticate::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \App\Http\Middleware\ResolveTenant::class,       // set tenant dari SESI, sekali
        \App\Http\Middleware\SetTenantContext::class,    // SET LOCAL app.tenant_id di koneksi DB
        \Illuminate\Routing\Middleware\SubstituteBindings::class, // BARU binding
    ]);
})
```

`ResolveTenant` **wajib** mengambil `tenant_id` dari `auth()->user()` / sesi terverifikasi — **tidak pernah** dari header, body, atau query.

**Lapis 2 — Eloquent global scope + auto-stamp.**

`app/Models/Concerns/BelongsToTenant.php`: `addGlobalScope(new TenantScope)` + hook `creating` yang mengisi `tenant_id`/`branch_id` dari konteks. **Fail closed**: bila konteks tenant tidak ada dan bukan job khusus → throw, bukan query tanpa filter.
`withoutGlobalScope(TenantScope::class)` (argumen eksplisit) hanya boleh muncul di namespace `App\Admin\*` atau `App\Reports\CrossTenant\*`, dan grep `TenantScope::class` harus bisa menunjukkan **semua** bypass.

**Lapis 3 — PostgreSQL Row-Level Security (jaring pengaman terakhir).**
Ini pertahanan terhadap G3/G6/G10 (satu `WHERE` lupa). Pola: `SET LOCAL app.tenant_id` per transaksi (penting dengan connection pool/PgBouncer — `SET LOCAL`, bukan `SET`, agar tidak bocor antar-request) ([Row Security Policies](https://www.postgresql.org/docs/current/ddl-rowsecurity.html), [CREATE POLICY](https://www.postgresql.org/docs/current/sql-createpolicy.html)):

```sql
-- contoh kebijakan, diterapkan pada SEMUA tabel ber-tenant_id
ALTER TABLE sales ENABLE ROW LEVEL SECURITY;
ALTER TABLE sales FORCE ROW LEVEL SECURITY;   -- owner pun tunduk
CREATE POLICY sales_tenant_read ON sales
  FOR SELECT USING (tenant_id = current_setting('app.tenant_id', true)::uuid);
CREATE POLICY sales_tenant_write ON sales
  FOR INSERT WITH CHECK (tenant_id = current_setting('app.tenant_id', true)::uuid);
CREATE POLICY sales_tenant_update ON sales
  FOR UPDATE USING (tenant_id = current_setting('app.tenant_id', true)::uuid)
             WITH CHECK (tenant_id = current_setting('app.tenant_id', true)::uuid);
```

Catatan kejujuran yang sering dilewatkan (dan ini jebakan):

- **Superuser & role `BYPASSRLS` selalu menembus RLS.** Role aplikasi harus **bukan** superuser.
- **Owner tabel juga menembus RLS** kecuali `FORCE ROW LEVEL SECURITY`. Role aplikasi tidak boleh menjadi owner tabel produksi.
- `row_security = off` **tidak** mematikan RLS; ia justru melempar error `SQLSTATE 42501` — perilaku fail-closed yang kita inginkan.
- RLS bergantung pada `current_setting` yang **bisa diset siapa saja yang bisa menjalankan SQL**. Artinya RLS menahan *query yang lupa filter* (G2/G3/G6), **bukan** penyerang yang sudah bisa mengeksekusi SQL sewenang-wenang (SQLi). Jadi RLS melengkapi, bukan menggantikan, sanitasi input.

**Lapis 4 — Unique index komposit + kunci alami.**
`UNIQUE(tenant_id, sku)`, `UNIQUE(tenant_id, invoice_no)`, `UNIQUE(tenant_id, provider_ref)`, `UNIQUE(tenant_id, idempotency_key)`. Ini mencegah tabrakan lintas tenant pada nomor dokumen/hash.

### 7.3 Cross-branch (cabang)

`branch_id` adalah dimensi scope kedua. Aturan:

- Kasir/staff hanya melihat & bertindak pada cabang tempat ia ditugaskan (`user_role_assignments.branch_id`).
- Owner & auditor lintas cabang.
- Report lintas cabang hanya `owner`/`manager` (scope `manager` dibatasi cabangnya).
- Approval void/diskon/reset password harus mencocokkan `branch_id` approver dan target.

### 7.4 Cara test isolasi (test yang GAGAL bila bocor)

Isolasi tanpa test = harapan.

1. **`TenantIsolationTest` berbasis matriks route**: seed Tenant A & B; untuk **setiap** route yang punya parameter `{id}`/`{uuid}`, jalankan sebagai user Tenant B terhadap resource Tenant A → **assert 404** (bukan 403; 403 mengonfirmasi ID itu nyata). Data-set dari `Route::getRoutes()` agar route baru otomatis masuk tanpa ditulis manual — **test ini gagal jika ada route baru yang tidak terdaftar di matriks** (snapshot route list).
2. **`RlsBypassTest`**: connect sebagai role aplikasi non-superuser (di dalam test: `SET ROLE app_tester;` — karena superuser menembus RLS dan akan membuat test palsu-lulus), set `app.tenant_id=A`, `SELECT` tenant B → 0 baris. Pola `SET ROLE` ini penting agar test benar-benar menguji RLS.
3. **`JobTenantTest`**: setiap job queue menerima `tenant_id` eksplisit; test bahwa job tidak bisa query lintas tenant bila `tenant_id` salah.
4. **`ValidationRuleTest`**: `exists:products,id` dengan ID tenant lain → 422 (bukan lolos).
5. **`StorageIsolationTest`**: URL foto/struk tenant A diakses user tenant B → 403; tanpa signed URL → 403.
6. **`NotWithoutGlobalScopesTest`**: test statis (lint) yang gagal bila `withoutGlobalScopes()` dipanggil di luar namespace whitelist.
7. **`BranchScopeTest`**: kasir cabang A tidak bisa void transaksi cabang B → 404/403.

---

## 8. API, integrasi provider, secrets, supply chain

### 8.1 Otorisasi per endpoint

- Setiap endpoint: `middleware(['auth:sanctum', 'tenant', 'device'])` + **Policy** per model (`SalePolicy`, `ProductPolicy`, `ReceivablePolicy`). "Authenticated" ≠ "authorized".
- Laravel Route Model Binding **tidak** pengganti Policy: binding hanya menyelesaikan baris dalam scope tenant; Policy tetap memeriksa aksi (mis. kasir boleh lihat transaksi, tapi tidak boleh void).
- `abort(404)` untuk lintas tenant, `abort(403)` untuk aksi dilarang dalam tenant sendiri.

### 8.2 Mass assignment & input validation

- **`$fillable` eksplisit di semua model. Dilarang `$guarded = []`.**
- **Dilarang** `$model->update($request->all())`. Gunakan `$request->validated()` dari FormRequest, dan pilih field.
- **Dilarang** menerima `role`, `tenant_id`, `branch_id`, `cost_price`, `status` finansial, `created_at`, `id` dari body di endpoint umum.
- FormRequest ketat: `exists` dengan filter tenant, `numeric|min:0`, `decimal:0,2`, tanggal valid, enum untuk status.
- Tolak field tak dikenal (`array:...` whitelist) agar mass-assignment tidak "nyempil".

### 8.3 File upload (gambar produk, struk, bukti)

- Validasi **isi**, bukan ekstensi: `getimagesize()`/`finfo`; ekstensi saja bisa dipalsukan.
- Batas ukuran (mis. gambar ≤ 5 MB, PDF struk ≤ 2 MB).
- **Strip EXIF** — foto produk dari HP bisa memuat GPS & metadata perangkat (kebocoran lokasi + identitas). Proses ulang gambar server-side.
- Nama file = UUID acak, bukan nama asli.
- Simpan di **bucket privat** (S3/MinIO). **Dilarang** di web root / folder `public/`.
- Akses via **signed URL berumur pendek** (mis. 5 menit), bukan URL publik permanen.
- Dilarang menyajikan file dengan `Content-Type` dari input klien.

### 8.4 Object storage & signed URL

- Seluruh dokumen (foto, struk PDF, bukti adjustment) privat.
- Signed URL dibuat **setelah** verifikasi Policy (user berhak atas resource itu) dan **di-scope** tenant.
- Signed URL **tidak boleh** bisa di-guess atau di-reuse lintas user → tandai dengan `user_id`/`tenant_id` di payload atau verifikasi ulang saat akses (mis. endpoint proxy yang memeriksa Policy lalu stream).

### 8.5 SSRF di integrasi provider

- Base URL provider berasal dari **konfigurasi/server**, **tidak pernah** dari input user. Tidak ada fitur "test URL webhook sembarang".
- Setiap outbound fetch: allowlist skema (`https` only), blokir IP privat/link-local (`127.0.0.0/8`, `10/8`, `172.16/12`, `192.168/16`, `169.254/16`, `::1`, `fc00::/7`), resolve DNS lalu cek IP hasil resolve (anti DNS-rebinding), redirect dimatikan atau di-revalidasi tiap hop, timeout rendah, batas ukuran respons. Metadata VPS (`169.254.169.254`) adalah target klasik pencurian kredensial IAM.
- Kredensial provider **tidak** dikirim ke host yang tidak di-allowlist.

### 8.6 Webhook/callback provider pulsa (signature, replay, idempotency, allowlist)

Tabel `webhook_events(provider, event_id, payload_hash, signature_valid, received_at, processed_at, status)` dengan `UNIQUE(provider, event_id)`.

**Verifikasi signature — per provider, berdasarkan dokumentasi resmi:**

| Provider | Mekanisme | Catatan kritis |
|---|---|---|
| Midtrans | `signature_key = SHA512(order_id + status_code + gross_amount + SignatureSecretKey)`; bandingkan timing-safe; verifikasi terhadap **raw body** | Per 28 Okt 2026, verifikasi notifikasi memakai **Signature Secret Key** (bukan lagi Server Key). Selama rotasi, terima kunci lama **dan** baru. Sumber: [Handle Notifications](https://docs.midtrans.com/reference/handle-notifications), [HTTP(S) Notification/Webhooks](https://docs.midtrans.com/docs/https-notification-webhooks), [Access Keys](https://docs.midtrans.com/docs/access-keys). Midtrans menganjurkan **verifikasi ulang via GET Status API** — jangan hanya percaya isi callback. |
| Xendit | Header `x-callback-token` dibandingkan **constant-time** dengan token akun; **fail closed bila token belum diset** | Xendit **tidak menandatangani body** (tidak ada signature body, tidak ada replay window per token). Karena itu dedup berbasis `payment_id`/`capture_id` dan re-fetch status wajib. Sumber: [Integration security](https://docs.xendit.co/docs/integration-security), [Handling webhooks](https://docs.xendit.co/docs/handling-webhooks). |
| Digiflazz | Header `X-Hub-Signature: sha1=<HMAC-SHA1(body, secret)>`; verifikasi terhadap raw body | **Kritis:** header ini **hanya dikirim jika webhook dikonfigurasi memakai `secret`**. Bila secret tidak diset di dashboard Digiflazz, callback datang **tanpa** signature apa pun → handler yang "percaya bila header ada" akan menerima callback palsu. Handler harus menolak callback **tanpa** signature yang valid. Sumber: [Webhooks](https://developer.digiflazz.com/api/buyer/webhook), [Topup](https://developer.digiflazz.com/api/buyer/topup). |

**Aturan webhook yang mengikat semua provider:**

1. **Verifikasi signature atas RAW body**, bukan JSON yang sudah di-serialize ulang (re-serialisasi mengubah byte dan mematahkan HMAC).
2. **Verify-then-parse**: gagal signature → `401`, jangan parse/tulis apa pun.
3. **Fail closed**: bila secret belum dikonfigurasi untuk provider yang mendukung signature → tolak (`503`/`401`) dan alert, jangan proses.
4. **Idempotency**: `UNIQUE(provider, event_id)`; duplikat = no-op `200` (jangan `4xx`, nanti provider retry selamanya).
5. **Replay**: tolak event dengan timestamp lebih tua dari window (bila provider menyediakan); untuk provider tanpa timestamp, andalkan idempotency + re-fetch status.
6. **State machine**: status digital hanya berubah `PENDING → SUCCESS|FAILED`; `PENDING` tidak pernah jadi sukses tanpa bukti; terminal state immutable.
7. **Rekonsiliasi**: job harian membandingkan ledger internal vs saldo/status provider; drift = alert.
8. **IP allowlist**: hanya sebagai lapis tambahan. Xendit menyebut IP allowlist tersedia **atas permintaan CS** (daftar IP tidak dijamin publik), Midtrans tidak menjanjikan IP stabil → jangan jadikan IP allowlist pengganti signature. `[PERLU VERIFIKASI]` untuk daftar IP aktual tiap provider.
9. **Endpoint webhook tidak diekspos di UI/JS bundle** dan tidak dipakai di klien.

### 8.7 Secrets management

- `.env` **tidak pernah** masuk git; `.gitignore` + `.env.example` placeholder.
- Scan pre-commit & CI: `gitleaks detect` ([gitleaks](https://github.com/gitleaks/gitleaks)), `trufflehog`, dan rule secret `aislop`.
- **Dilarang** menaruh rahasia di `NEXT_PUBLIC_*`, `VITE_*`, atau apa pun yang sampai ke browser (server key Midtrans, API key Xendit/Digiflazz = rahasia server).
- Logger redaction terpusat (`config/logging.php` processor) — jangan redact per-call-site, satu call-site yang lupa = bocor. Rahasia yang pernah ter-commit harus **di-rotate**; hapus dari commit terakhir tidak menghapus sejarah.
- **Rahasia per environment**; kunci staging tidak boleh berlaku di produksi.
- Untuk SaaS: kredensial provider **per tenant** disimpan terenkripsi (Laravel `encrypted` cast + kunci `PROVIDER_CREDENTIALS_KEY` terpisah dari `APP_KEY`), bukan di file config.

### 8.8 Supply chain & dependensi

- Commit lockfile (`composer.lock`, `package-lock.json`); instal reproducible (`composer install`, `npm ci`).
- **`npm ci --ignore-scripts`** (dan allowlist script `postinstall` yang benar-benar perlu) — script install menjalankan kode arbitrer.
- CI: `composer audit`, `npm audit --omit=dev`; tambah Renovate/Dependabot.
- Pin versi eksak di produksi. Review dependensi baru: maintainer, rilis terakhir, jumlah unduhan, kebutuhan `postinstall`, cek typosquatting karakter per karakter.
- Hasilkan SBOM (CycloneDX) per rilis; verifikasi checksum paket binary (PHP extension, dsb.).
- Jangan menambah library kriptografi/otentikasi sendiri — pakai bawaan framework.

### 8.9 Header keamanan, CSP, CORS

`infrastructure/nginx/security-headers.conf` + header Next.js:

```
Strict-Transport-Security: max-age=63072000; includeSubDomains; preload
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: geolocation=(), camera=(), microphone=()
Content-Security-Policy:
  default-src 'self';
  script-src 'self' 'nonce-{random}';
  style-src 'self' 'nonce-{random}';
  img-src 'self' data: blob:;
  connect-src 'self';
  object-src 'none';
  base-uri 'none';
  frame-ancestors 'none';
  form-action 'self'
```

- Tanpa `unsafe-inline`/`unsafe-eval`; gunakan nonce.
- CORS: **origin allowlist eksplisit**, tidak pernah `*` bersamaan dengan credentials. Refleksi `Origin` = lubang yang sama dengan cara lain.
- Response error generik ke klien, detail ke log (jangan bocorkan stack/schema/path).
- `/api/*` yang memuat data finansial/PII → `Cache-Control: no-store`.

### 8.10 PWA cache berisi data keuangan

Ini risiko nyata dan spesifik konteks: **PC kasir dipakai bergantian**, dan PWA yang meng-cache data finansial membuat data kasir sebelumnya terlihat oleh kasir berikutnya.

Aturan:

- Service worker **hanya** meng-cache static asset (shell, ikon, font). **Dilarang** meng-cache respons API `/api/*` yang memuat transaksi, struk, kas, pelanggan, atau PII.
- Semua endpoint sensitif mengirim `Cache-Control: no-store`.
- **Logout / pindah user** → `caches.delete('*')` + hapus IndexedDB + hapus state TanStack Query (`queryClient.clear()`); jangan andalkan TTL.
- Bila offline-first dipakai, data offline disimpan terenkripsi dan **di-scope per user**, serta dihapus saat logout. Untuk MVP, **tidak** menyimpan data finansial di offline store lebih aman.
- Cache versioning: naikkan versi & purge saat deploy agar sesi lama tidak menyajikan data usang.

---

## 9. Kepatuhan (UU PDP, pajak) & implikasi desain

> Bagian ini memetakan kewajiban ke keputusan desain. Bukan nasihat hukum; verifikasi ke penasihat hukum sebelum klaim patuh.

### 9.1 UU PDP (UU No. 27 Tahun 2022)

Sumber: [JDIH BPK](https://peraturan.bpk.go.id/Details/229798/uu-no-27-tahun-2022) dan [JDIH Kemkomdigi](https://jdih.komdigi.go.id/produk_hukum/view/id/832/t/undangundang+nomor+27+tahun+2022). Berlakunya penuh sejak **17 Oktober 2024** (masa penyesuaian 2 tahun Pasal 74 berakhir).

**Implikasi data yang disimpan KONTER OS:**

| Data | Kategori | Konsekuensi desain |
|---|---|---|
| Nomor HP pelanggan | Data pribadi (umum; dapat mengidentifikasi orang) | Dasar pemrosesan, pembatasan tujuan, masa retensi, hak subjek data |
| Nama/alamat/NIK pelanggan | Data pribadi | idem + minimalisasi |
| **Data keuangan pribadi** (piutang pelanggan, riwayat pembayaran) | Data pribadi **spesifik** menurut ringkasan resmi BPK | Perlindungan lebih tinggi; akses lebih ketat; dasar pemrosesan jelas |
| Data pegawai (termasuk KTP, gaji bila ada) | Data pribadi | Dasar pemrosesan dari hubungan kerja; akses terbatas peran |

**Kontrol wajib (dengan lokasi):**

1. **Dasar pemrosesan + bukti persetujuan.** Tabel `consent_records(subject_id, purpose, policy_version, granted_at, ip, method, evidence_ref)`. Simpan versi kebijakan privasi yang disetujui. Tujuan terpisah (transaksi vs. marketing) — persetujuan marketing **tidak** mencakup operasional.
2. **Hak subjek data (akses, koreksi, hapus, tarik persetujuan).** Endpoint `POST /api/v1/data-subject-requests` + tabel `dsr_requests(status, type, received_at, due_at, completed_at)`. Tenggat koreksi/akses **3×24 jam** — `[PERLU VERIFIKASI]` nomor pasal tepat (kutipan sekunder: [artihukum.com](https://www.artihukum.com/notifikasi-insiden)).
3. **Notifikasi kegagalan pelindungan data 3×24 jam** ke subjek data **dan** lembaga, memuat: data yang terungkap, kapan & bagaimana, upaya penanganan/pemulihan. Siapkan playbook + templat + penanggung jawab **sebelum** insiden. Sumber: [UU PDP JDIH Komdigi](https://jdih.komdigi.go.id/produk_hukum/view/id/832/t/undangundang+nomor+27+tahun+2022).
4. **Sanksi administratif** s.d. **2% pendapatan/penerimaan tahunan** (Pasal 57). Sumber: [pasal.id Pasal 57](https://pasal.id/peraturan/uu/uu-no-27-tahun-2022/pasal-57).
5. **DPO** bila memenuhi kriteria; **DPIA** untuk pemrosesan berisiko tinggi. Kriteria & kewajiban teknis dirinci di peraturan pelaksana — `[PERLU VERIFIKASI]`.
6. **Peraturan pelaksana PP 33/2026**: sumber sekunder menyebut diundangkan 16 Juli 2026 dan berlaku **16 Januari 2027**, merinci notifikasi insiden, DPO, privacy-by-design, dan prosedur subjek data. `[PERLU VERIFIKASI]` — teks belum terkonfirmasi ada di `peraturan.go.id`/JDIH BPK pada sumber yang dicek. Sumber sekunder: [frans.training](https://frans.training/artikel/pp-33-2026-uu-pdp-kewajiban-perusahaan), [matthewswong.com](https://www.matthewswong.com/en/indonesia/compliance).
7. **PSE (Penyelenggara Sistem Elektronik).** Registrasi lewat OSS untuk penyelenggara sistem elektronik — `[PERLU VERIFIKASI]` kewajiban & cakupan untuk SaaS privat; dasar PP 71/2019.
8. **Enkripsi** kolom PII sensitif (nomor HP, NIK, alamat) at-rest, TLS in-transit, dan **redaksi log** (log tidak boleh memuat nomor HP penuh/token).

### 9.2 Konflik retensi: Pajak (10 tahun) vs. PDP (hak hapus)

Konflik desain nyata yang harus diputuskan eksplisit:

- **UU KUP Pasal 28 ayat (11)**: buku, catatan, dokumen dasar pembukuan (termasuk yang dikelola elektronik/online) wajib disimpan **10 tahun** di Indonesia. Sumber: [DDTC konsolidasi UU KUP](https://perpajakan.ddtc.co.id/id/sumber-hukum/peraturan-pusat/undang-undang-konsolidasi-kup-setelah-uu-hpp), [pajak.go.id](https://www.pajak.go.id/id/berita/lakukan-visit-kp2kp-enrekang-imbau-simpan-pembukuan-minimal-10-tahun).
- **UU PDP** memberi hak penghapusan.

**Keputusan desain**: pisahkan **catatan transaksi/akuntansi** (dasar hukum: kewajiban hukum/pajak, retensi 10 tahun, boleh dipertahankan) dari **data identitas pelanggan yang tidak lagi diperlukan** (nomor HP untuk loyalitas/marketing → hapus/dianonimkan setelah tak diperlukan, atau setelah persetujuan dicabut). Terapkan **pseudonimisasi**: transaksi tetap ada secara finansial, identitas pelanggan diganti token bila subjek data meminta penghapusan dan tidak ada kewajiban retensi lain. Dokumentasikan keputusan ini di `DECISION_LOG.md`.

### 9.3 Pajak: PPN & e-Faktur (implikasi struk & retensi)

1. **Tarif PPN**: nominal **12%**, dengan **tarif efektif 11%** untuk barang/jasa **non-mewah** lewat mekanisme DPP nilai lain **11/12** (12% × 11/12 × harga jual). PMK 131/2024 berlaku 1 Jan 2025; barang mewah 12% (penuh sejak 1 Feb 2025). Sumber: [PMK 131/2024](https://pajak.go.id/id/artikel/pmk-1312024-tarif-ppn-sebelas-dua-belas), [PDF PMK 131/2024](https://jdih.kemenkeu.go.id/api/download/ad276b82-94bd-4197-b409-af33e2842cd6/2024pmkeuangan131.pdf), [PMK 11/2025 DPP nilai lain](https://pajak.go.id/id/siaran-pers/pemerintah-terbitkan-aturan-dpp-nilai-lain-dan-besaran-tertentu-ppn).
   **Implikasi**: `tax_rate` dan `tax_base` disimpan **per transaksi** (snapshot), bukan dihitung ulang dari aturan hari ini. Kolom: `tax_scheme` (`normal` | `dpp_nilai_lain`), `tax_rate`, `tax_base`, `tax_amount`, `dpp_ratio`.
2. **PKP**: wajib PKP bila peredaran bruto > **Rp4,8 miliar/tahun buku** (PMK 197/PMK.03/2013 jo. PMK 164/2023). Sumber: [pajak.go.id](https://pajak.go.id/id/artikel/cermati-3-hal-ini-saat-omzet-lebihi-rp48-miliar).
   **Implikasi**: `businesses.is_pkp`, `npwp`, `pkp_registered_at`. Non-PKP tidak memungut PPN; struk non-PKP **tidak** boleh mencetak "PPN" palsu. Tenant harus bisa berpindah status tanpa merusak transaksi lama.
3. **Faktur Pajak (e-Faktur/Coretax) ≠ struk.** Per Des 2024/2025 faktur diterbitkan lewat Coretax/e-Faktur/Host-to-Host (KEP-54/PJ/2025), dengan pengelolaan retur/pembatalan & pelaporan SPT Masa PPN tetap via Coretax. Sumber: [pajak.go.id Coretax](https://pajak.go.id/reformdjp/coretax).
   **Implikasi**: KONTER OS **tidak** mengklaim menerbitkan faktur pajak. Sediakan **eksportir/adapter** ke Coretax/e-Faktur (CSV/XML) dengan skema & validasi yang benar, simpan `tax_invoice_no` (NSFP) bila ada. Jangan meniru format faktur sepihak — format berubah (mis. 16 → 17 digit NSFP; kode transaksi 01–10). `[PERLU VERIFIKASI]` detail format terkini sebelum implementasi ekspor.
4. **Struk & bukti transaksi.** Kewajiban pelaku usaha memberi informasi benar, jelas, jujur (UU 8/1999 Pasal 7 huruf b; [teks UU](https://peraturan.bpk.go.id/Download/33784/UU%208%20Tahun%201999.pdf)). Penjelasan Pasal 46 mengakui gugatan konsumen dengan syarat antara lain **adanya bukti transaksi** — struk punya fungsi hukum, bukan hanya operasional. Catatan: ada putusan MK terkait Pasal 7 dan perubahan UU 8/1999 via UU 1/2026 menurut sumber sekunder — `[PERLU VERIFIKASI]` sebelum mengutip status pasal. Implikasi: struk harus bisa diambil ulang (arsip server), immutable, memuat snapshot harga/pajak/waktu/toko.

### 9.4 Ringkasan tabel kewajiban → fitur

| Kewajiban | Sumber | Fitur/Desain di KONTER OS |
|---|---|---|
| Dasar pemrosesan + bukti persetujuan | UU PDP | `consent_records`, halaman privasi berversi |
| Hak akses/koreksi/hapus/tarik (3×24 jam) | UU PDP | `dsr_requests` + SLA timer + alert |
| Notifikasi insiden 3×24 jam | UU PDP | Playbook + templat + `incidents` |
| Denda s.d. 2% pendapatan | UU PDP | Alasan budaya kepatuhan (design driver) |
| Enkripsi & keamanan | UU PDP (kewajiban keamanan) | Enkripsi kolom, RLS, audit, TLS |
| Retensi dokumen 10 tahun | UU KUP Pasal 28(11) | Kebijakan retensi + arsip dingin |
| PPN tarif & snapshot | PMK 131/2024, PMK 11/2025 | Kolom pajak per transaksi |
| PKP threshold | PMK 197/2013 jo. 164/2023 | Flag PKP per tenant |
| Faktur pajak | Coretax/KEP-54/PJ/2025 | Adapter ekspor, bukan reimplementasi |
| Bukti transaksi untuk konsumen | UU 8/1999 Pasal 7(b), Penjelasan Pasal 46 | Struk immutable + arsip |

---

## 10. Security gate rilis (checklist test mekanis)

Test ini **wajib** lulus (exit code 0) sebelum rilis.

**Akses & isolasi**

- [ ] `TenantIsolationTest` — matriks seluruh route ber-`{id}`: user Tenant B akses resource Tenant A → **404**. Gagal bila ada route baru tanpa entri matriks.
- [ ] `RlsBypassTest` — role aplikasi non-superuser, `app.tenant_id=A`, `SELECT` baris B → 0.
- [ ] `BranchScopeTest` — kasir cabang A akses resource cabang B → 404/403.
- [ ] `IdorReceiptTest` — unduh struk/foto tenant lain → 403; tanpa signed URL → 403.
- [ ] `SignedUrlExpiryTest` — signed URL kedaluwarsa → 403.
- [ ] `NotWithoutGlobalScopesTest` — lint gagal bila `withoutGlobalScopes()` di luar whitelist.

**Role & privilege**

- [ ] `RoleEscalationTest` — kasir `PATCH /api/v1/users/{self}` dengan `role=owner` → role **tidak berubah**.
- [ ] `MassAssignmentTest` — body memuat `tenant_id`, `branch_id`, `cost_price`, `status`, `created_at` → diabaikan/ditolak.
- [ ] `PermissionMatrixTest` — tabel test untuk matriks §4; setiap `❌` → 403.
- [ ] `ApprovalBypassTest` — void > threshold tanpa approval → 403/422.
- [ ] `PinLockoutTest` — 5 PIN salah → terkunci + audit.
- [ ] `StepUp2FATest` — `settings.tax.update` tanpa step-up 2FA → 403.

**Konsistensi uang & stok**

- [ ] `DoubleVoidRaceTest` — 2 request void paralel → tepat 1 sukses, stok dikembalikan sekali.
- [ ] `DoubleSubmitTest` — 2 request `POST /api/v1/sales` dengan `Idempotency-Key` sama → 1 transaksi.
- [ ] `NegativeStockTest` — jual melebihi stok → ditolak (constraint DB), bukan hanya validasi app.
- [ ] `RefundCapTest` — refund > jumlah dibayar → ditolak; `SUM(refund) <= captured` dijaga constraint.
- [ ] `MoneyTypeTest` — tidak ada kolom `FLOAT`/`DOUBLE`; `SUM(items) == sales.total`.
- [ ] `LedgerBalanceTest` — `cash_movements`, piutang, dan `journal_lines` konsisten (invariant diuji).

**Webhook & integrasi**

- [ ] `WebhookSignatureTest` — body diubah → 401; signature hilang → 401 (**fail closed**).
- [ ] `DigiflazzNoSecretTest` — webhook tanpa secret dikonfigurasi → handler menolak, bukan memproses.
- [ ] `MidtransSignatureSecretTest` — verifikasi pakai Signature Secret Key; kunci lama & baru diterima selama rotasi.
- [ ] `WebhookReplayTest` — event sama dikirim 2× → 1 perubahan state, yang kedua `200` no-op.
- [ ] `WebhookOutOfOrderTest` — `update` sebelum `create` → state tidak korup.
- [ ] `SsrfTest` — URL provider/tujuan mengarah ke `169.254.169.254`/IP privat → ditolak.
- [ ] `ReconcileProviderTest` — drift ledger vs provider memicu alert.

**Kredensial & sesi**

- [ ] `RateLimitLoginTest` — 6 percobaan/menit → 429.
- [ ] `UserEnumerationTest` — pesan error login seragam.
- [ ] `OffboardingTest` — nonaktifkan user → token 401 & sesi Redis hilang dalam < 5 detik.
- [ ] `SessionFixationTest` — ID sesi berubah setelah login & step-up.
- [ ] `DeviceBindingTest` — sesi dipakai dari `device_id` lain → ditolak.

**Audit**

- [ ] `AuditTamperTest` — `UPDATE audit_logs`/`DELETE` → error DB; entri baru tetap bisa insert.
- [ ] `AuditChainVerifyTest` — modifikasi manual hash → `VerifyAuditChain` gagal & alert.
- [ ] `AuditPiiRedactionTest` — log tidak memuat PIN/token/nomor HP penuh.

**Upload, storage, frontend, supply chain**

- [ ] `FileUploadTest` — `.php` di-rename `.jpg` → ditolak; EXIF GPS terhapus; URL publik → 403.
- [ ] `PwaCacheTest` — setelah logout, CacheStorage & IndexedDB kosong; respons `/api/*` sensitif `Cache-Control: no-store`.
- [ ] `CspHeaderTest` — header ada, tanpa `unsafe-inline`/`unsafe-eval`.
- [ ] `CorsTest` — origin tak dikenal → tanpa `Access-Control-Allow-Origin`; tidak ada `*` + credentials.
- [ ] `ProdConfigTest` — `APP_DEBUG=false`, stack trace tidak bocor, endpoint debug mati.
- [ ] `DependencyAuditTest` — `composer audit` + `npm audit --omit=dev` exit 0.
- [ ] `SecretsScanTest` — `gitleaks detect` exit 0; tidak ada rahasia di `NEXT_PUBLIC_*`.

---

## 11. 10 langkah pengamanan berikutnya (urut, prioritas)

1. **Kunci model tenant + isolasi 4 lapis (§7).** Deliverable: ADR model tenant, `ResolveTenant` + middleware priority, `TenantScope`, migrasi RLS + `FORCE ROW LEVEL SECURITY`, `TenantIsolationTest` + `RlsBypassTest` hijau lebih dulu.
2. **Audit log append-only + hash chain + anchor eksternal + job deteksi (§5).** Deliverable: skema `audit_logs`, `REVOKE`/trigger, `AnchorAuditChain`, `VerifyAuditChain`, `DetectAnomalies`.
3. **RBAC berjenjang: tabel permission + scope cabang + `approval_requests` (§4).** Deliverable: seeder permission, Policy per model, `PermissionMatrixTest`.
4. **Perkuat AuthN/AuthZ untuk kasir berbagi PC (§6).** Cookie Sanctum SPA (bukan token), device binding, idle timeout 15 menit, PIN step-up + lockout, 2FA owner + step-up untuk aksi sensitif, offboarding atomik. Deliverable: konfigurasi `sanctum`/`session`/`cors`, `BindSessionToDevice`, `OffboardingService`.
5. **State machine + idempotency untuk uang & stok (§3).** Transaksi immutable, reversal-only, `Idempotency-Key`, guard `UPDATE ... WHERE status`, `UNIQUE` komposit, `CHECK(quantity >= 0)`, hierarki approval. Deliverable: constraint/trigger Postgres, `DoubleVoidRaceTest`, `DoubleSubmitTest`, `MoneyTypeTest`.
6. **Hardening webhook provider (§8.6).** Deliverable: `MidtransWebhookController`, `XenditWebhookController`, `DigiflazzWebhookController`, `ReconcileProviderTransactions`, `WebhookSignatureTest`.
7. **Storage & upload privat + signed URL + strip EXIF (§8.3–8.4).** Deliverable: bucket privat, kebijakan signed URL ber-scope user/tenant, `FileUploadTest`, `SignedUrlExpiryTest`.
8. **Secrets, header, CSP/CORS, PWA cache purge (§8.7, §8.9–8.10).** Deliverable: gitleaks di CI, `.env.example`, header nginx/Next, service worker hanya cache static, purge saat logout, `PwaCacheTest`, `CspHeaderTest`.
9. **Kepatuhan UU PDP + pajak sebagai fitur, bukan dokumen (§9).** Deliverable: `consent_records`, `dsr_requests` + SLA 3×24 jam, playbook notifikasi insiden, kolom pajak per transaksi, flag PKP, adapter ekspor Coretax/e-Faktur, kebijakan retensi (10 tahun vs hak hapus, pseudonimisasi).
10. **Backup/restore & ketahanan VPS compromise + security gate rilis (§10) di CI.** Deliverable: backup terenkripsi klien (`age`/KMS, kunci **di luar** VPS), 3-2-1, Object Lock, drill restore terjadwal dengan RTO terukur, restore = aksi devops 2-orang + audit, seluruh test §10 menjadi gate wajib CI.

### Lampiran: backup & kredensial operasional (rincian langkah 10)

- **Siapa boleh restore**: `tenant.owner` **tidak** memegang hak restore DB. Restore adalah aksi platform/devops, **dua orang** (four-eyes), tercatat di audit, dengan snapshot sebelum restore. "Restore data toko saya" bukan restore DB — itu fitur ekspor/point-in-time per tenant, dan harus dibedakan tegas.
- **Enkripsi backup**: dump terenkripsi **di sisi klien** (`age`/GPG) sebelum dikirim ke object storage; **kunci enkripsi disimpan terpisah dari VPS** (offline/KMS). Backup yang kuncinya ada di VPS yang sama dengan datanya bukan backup.
- **3-2-1 + immutability**: 3 salinan, 2 media, 1 offsite; Object Lock/WORM untuk menahan ransomware. Uji restore terjadwal (bukan hanya "backup berhasil") — inilah acceptance criterion yang sudah benar ditulis di vision doc.
- **VPS dikuasai = seluruh tenant bocor**: root di VPS memberi `.env` (`APP_KEY`, kredensial DB), akses DB, kredensial provider **semua tenant**, dan kemampuan menulis ulang `audit_logs`. Mitigasi berlapis: DB tidak diekspos ke internet (hanya jaringan privat), secret manager eksternal (mis. Vault/Infisical/Doppler) sehingga `APP_KEY` & kredensial provider tidak ada di disk VPS, enkripsi kolom PII dengan kunci dari KMS, anchor audit di luar VPS, file-integrity monitoring, MFA pada penyedia VPS, akses SSH least-privilege + kunci saja, snapshot sebelum deploy.
- **Keterbatasan jujur (residual risk)**: bila penyerang mendapat root **dan** akses KMS, ia bisa mendekripsi kolom PII dan memalsukan anchor berikutnya. Mitigasi sejati = HSM/KMS dengan audit penggunaan kunci + enkripsi amplop per-tenant (kunci data dienkripsi kunci induk di KMS) sehingga DB dump **saja** tidak setara plaintext semua tenant. Untuk MVP, pecah kunci dan pisahkan VPS; jangan klaim lebih dari itu.
