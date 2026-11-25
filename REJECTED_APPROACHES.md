# REJECTED_APPROACHES.md — KONTER OS

> Daftar pendekatan yang **sudah ditolak** beserta alasannya. Tujuan: mencegah pengulangan.
> Aturan: menghidupkan kembali salah satu pendekatan di tabel ini wajib melalui usul eksplisit + persetujuan owner + entri baru di `DECISION_LOG.md`.
> Format: **Pendekatan ditolak | Alasan | Digantikan oleh | Tanggal**.

---

| # | Pendekatan ditolak | Alasan | Digantikan oleh | Tanggal |
|---|---|---|---|---|
| R-01 | `financial_entries` single-entry (tabel entri + saldo agregat) | Tidak ada trial balance; saldo kas/piutang/laba tidak akan pernah menutup; tutup buku mustahil; audit pajak gagal | `journal_entries` + `journal_lines` (double-entry) + COA + period lock (D-005) | 2026-11-25 |
| R-02 | Uang sebagai integer rupiah polos | Unit cost rata-rata bergerak tidak bulat (7 unit @ Rp1.500.000 = Rp214.285,714/unit) → HPP error terakumulasi, diskon/penjualan parsial tidak bisa dialokasikan | `numeric(19,2)` uang, `numeric(19,4)` unit cost, `numeric(18,3)` qty; uang lintas API = string (D-006) | 2026-11-25 |
| R-03 | Kolom `store_id` sebagai penanda tenant | Penamaan campur memicu kebingungan permanen; retrofit isolasi setelah ada data produksi mahal dan berisiko data loss | `tenant_id` di setiap tabel + `branch_id` di tabel operasional + RLS `FORCE` (D-007) | 2026-11-25 |
| R-04 | Offline-first di MVP (tulis offline + sinkronisasi) | Konflik sinkronisasi, ID client-side, clock skew, risiko oversell; MVP mundur berbulan-bulan | Online-first: tulis = online only, baca = cache, semua endpoint tulis idempoten + retry aman; PWA installable dengan state offline/partial (D-003) | 2026-11-25 |
| R-05 | 3 role datar (owner, kasir, staff) | Tidak bisa mencegah fraud kasir — justru alasan produk ini dibangun | Skema 5 role, seed 4 (owner, manager, kasir, staff); auditor ditunda (D-009) | 2026-11-25 |
| R-06 | RBAC tanpa separation of duties (creator boleh jadi approver) | Audit trail ada tetapi tidak mencegah apa pun; fraud insider lolos | `approval_rules` + `approval_requests`, creator ≠ approver; `product.cost_price.view` terpisah dari `product.update.cost_price` (D-009) | 2026-11-25 |
| R-07 | Multi-cabang / SaaS-first di MVP | Waktu habis di billing/isolasi sebelum nilai terbukti; tidak melayani kriteria sukses pilot | Dogfood 1 konter dengan arsitektur siap-SaaS (`tenant_id` sejak awal); multi-cabang/SaaS ditunda (D-001) | 2026-11-25 |
| R-08 | Microservices sejak awal | Overhead operasional dan kontrak jaringan yang tidak dibayar pada skala 1 konter/1 developer | Modular monolith: Laravel + Next.js + PostgreSQL + Redis, deployment Docker (D-002) | 2026-11-25 |
| R-09 | Driver ESC/POS langsung ke printer thermal di MVP (termasuk struk pajak) | Menghabiskan waktu di driver hardware sebelum status PKP diputuskan | MVP = cetak lewat share/PDF + layout 58/80mm siap; ESC/POS & struk pajak masuk Tier 2 (D-015) | 2026-11-25 |
| R-10 | Audit log tanpa anchor eksternal (tabel biasa yang bisa diedit admin) | Riwayat dapat diubah/dihapus; semua bukti fraud hilang | `audit_logs` append-only: `REVOKE UPDATE, DELETE` + trigger `RAISE EXCEPTION` + hash chain + anchor harian ke object storage WORM di luar VPS (D-008) | 2026-11-25 |
| R-11 | Backup tanpa restore drill (backup dianggap aman begitu berhasil dibuat) | Dump bisa rusak, terenkripsi tanpa kunci, atau berada di disk/akun yang sama; baru ketahuan saat butuh | Backup 3-2-1 terenkripsi (kunci di luar VPS) + Object Lock; backup dianggap tidak ada sampai restore drill pertama lulus, drill bulanan dengan RTO terukur (D-012) | 2026-11-25 |
| R-12 | `99,5% uptime 24/7` sebagai KPI/SLA | Mengukur 24/7 padahal konter buka 08:00–21:00; satu insiden ekor menjebol anggaran tanpa terlihat di angka bulanan; angka itu vanity | MTTR ≤ 30 menit pada jam operasional + RPO 0 untuk transaksi terkonfirmasi (D-012) | 2026-11-25 |
| R-13 | LIFO sebagai metode costing | Dilarang standar akuntansi | MAC (perpetual moving average) untuk aksesoris/consumable; specific identification per IMEI/serial untuk device (D-006) | 2026-11-25 |

---

## Rujukan

- `DECISION_LOG.md` — D-001, D-002, D-003, D-005, D-006, D-007, D-008, D-009, D-012, D-015.
- `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` — §3 kontradiksi K-1..K-6, §4 keputusan D1–D15, §2 temuan lintas-lane.
- `docs/07_REVIEW/04-ops-critique.md` — §3 jujur soal 99,5%, §4 backup & DR.
