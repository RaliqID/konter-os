# SESSION LOG — 2026-11-26 (kerja malam lanjutan, Orchestrator)

> Lanjutan dari `SESSION-LOG-2026-11-26.md` bagian pertama. Fokus: Gate 3 — inti penjualan.
> Semua angka **terukur**; setiap klaim punya perintah + exit code.

---

## 1. Yang selesai di sesi ini

| # | Pekerjaan | Bukti |
|---|---|---|
| 1 | `POST /api/v1/sales` atomik (G3-2) | 1 transaksi DB menulis 8 tabel; gagal 1 langkah = rollback total |
| 2 | Idempotency (`Idempotency-Key`) | `UNIQUE(tenant_id,scope,key)`; key sama → respons asli, bukan transaksi ke-2 |
| 3 | Jurnal double-entry otomatis | Kas/Piutang/Penjualan/HPP/Persediaan/Pembulatan; `Σdebit = Σkredit` dijaga trigger DB |
| 4 | Shift kasir: buka/tutup/rekonsiliasi (G3-3) | Selisih wajib alasan; approval berjenjang; SoD approver ≠ penutup |
| 5 | `bcmex` Money helper | `0.10 + 0.20 = 0.30` eksak; rounding half-up Rp100 terverifikasi |
| 6 | Seeder akun owner (G3-10) | Password dari env, tolak < 12 char, idempoten |
| 7 | Pemindai port sadar-konteks | `$port = 5000` tetap ditangkap; kode akun COA `5000` tidak lagi salah tangkap |
| 8 | Akun COA baru | `5400 Selisih Kas Shift (kurang)`, `4900` diperjelas |

**Baseline akhir:** `php artisan test` **57/57 lulus** (176 assertions, dijalankan 2×) · `verify.ps1` **exit 0** · `pint` bersih · `phpstan level 6` 0 error · commit `f45ffa1`.

---

## 2. Bug nyata yang ditemukan (dan siapa yang menemukan)

| Gejala | Akar masalah | Siapa yang menemukan |
|---|---|---|
| Semua Pest gagal `Predis\Connection\ConnectionException` | Redis `--protected-mode yes` tanpa password; klien host Windows dianggap eksternal | Saya (baca error mentah dari socket) |
| `postgres:18` restart-loop | Image PG18 butuh mount `/var/lib/postgresql`, bukan `/data` | Saya (log container) |
| Test invariant gagal berulang | Test yang `commit()` (untuk menguji trigger DEFERRED) tidak bisa rollback; `journal_lines` append-only | Saya (baca skema) |
| Email user uji tabrakan | Dua `uuidv7()` dalam 1 ms menghasilkan prefix sama | Saya (baca error unique) |
| **INV-4 melaporkan drift stok** | **Cache stok dibuat tanpa `stock_movements` pembuka** | **Harness invariant** — persis yang seharusnya ia deteksi |
| Pemindai port salah tangkap `5000` | Kode akun COA HPP Barang = `5000` | Saya (trace manual) |

**Poin penting:** bug nomor 5 ditemukan oleh **test yang saya tuliskan untuk menemukannya**. Itu bukti harness-nya bekerja, bukan sekadar lulus karena tidak ada yang diuji.

---

## 3. Aturan yang ditegakkan di kode (bukan hanya di dokumen)

| Aturan | Cara ditegakkan | Test |
|---|---|---|
| Σdebit = Σkredit | Constraint trigger DEFERRABLE di Postgres | INV-1 |
| Tidak ada stok negatif | `CHECK (qty_on_hand >= 0)` | INV-7 |
| Piutang tidak bisa overpaid | `CHECK (paid_amount <= amount)` | INV-6 |
| Audit tidak bisa diubah/dihapus | `REVOKE` + trigger `RAISE EXCEPTION` | INV-9 |
| Periode tutup menolak jurnal baru | trigger `assert_period_not_closed` | INV-8 |
| Selisih kas wajib alasan | `chk_variance_reason` | ShiftFlowTest |
| Approver ≠ penutup shift | `chk_variance_sod` | ShiftFlowTest |
| Harga bukan dari klien | whitelist FormRequest (422) | SalesFlowTest |
| Lintas tenant = 404 | Policy tenant + matriks route | TenantIsolation + RlsBypass |
| Data keuangan bukan cache | service worker hanya aset statis | (frontend, manual) |

---

## 4. Yang BELUM selesai (jujur)

| ID | Pekerjaan | Catatan penting |
|---|---|---|
| G3-4 | Piutang: cicilan, aging, write-off | Tabel `receivables` sudah terisi dari penjualan sebagian; belum ada endpoint pelunasan |
| G3-5 | Void/refund lewat reversal | Window 15 menit + Rp50k/Rp500k + batas keras 7 hari (D-019) belum dikode |
| G3-6 | Produk digital (pulsa) | `pending` ≠ sukses; saldo supplier; margin |
| G3-7 | POS UI di browser | Frontend masih scaffold; belum ada cart/bayar/struk |
| G3-8 | Import Excel + saldo awal | Syarat adopsi konter existing |
| G3-9 | PWA service worker | Cache aset saja + purge saat logout |
| G3-11 | Pengeluaran kas / petty cash | **`expected_cash` shift belum dikurangi pengeluaran** — begitu modul beban mendarat, rumus ini WAJIB diperluas atau tutup shift akan lapor selisih palsu |
| Q-1 | Verifikasi DJP + JDIH | PPN & UU PDP masih `[PERLU RISET]` |
| Q-2 | Pilot 14 hari | Wajib manusia |

---

## 5. Catatan penting untuk yang melanjutkan

1. **DB pengembangan menumpuk data uji.** Test invariant sengaja `commit()` supaya bisa menguji trigger DEFERRABLE, dan `journal_lines`/`audit_logs`/`stock_movements` append-only menolak cleanup. **CI wajib memakai database sekali pakai.** Kalau drift stok muncul lagi dari run lama, query pembersihnya ada di commit `f45ffa1`.
2. **`expected_cash` belum memperhitungkan pengeluaran kas.** Ini celah yang saya catat sendiri (G3-11) supaya tidak jadi bom waktu.
3. **Belum ada pengujian paralel sejati** untuk dua kasir menjual stok terakhir — yang ada: lock query `FOR UPDATE` urut `product_id ASC` dan test berurutan. Uji paralel nyata perlu jalur koneksi terpisah.
4. **Docker Desktop di mesin ini mati sendiri setelah idle.** Cek `docker ps` sebelum menyalahkan kode.
5. **Agent `fixer`/`devops` tidak tersedia** di runtime ini; `implementer` juga pernah gagal (`Agent not found` sekali, lalu berhasil). Error dispatch ≠ code failure.
