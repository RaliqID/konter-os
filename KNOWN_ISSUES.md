# KNOWN_ISSUES.md — KONTER OS

> Register isu terbuka. Jujur, bukan daftar harapan.
> Aturan: isu ditutup hanya dengan bukti (verifikasi sumber primer, hasil pilot, atau artefak teruji) — bukan dengan asumsi.
> Format: **ID | Isu | Dampak | Status | Pemilik | Cara menutup**.
> Dibuka: 2026-11-25 · Semua isu di bawah **terbuka** saat seed; tidak ada yang diklaim selesai.

---

| ID | Isu | Dampak | Status | Pemilik | Cara menutup |
|---|---|---|---|---|---|
| KI-01 | **Verifikasi tertunda D-013**: tarif PPN yang berlaku saat implementasi dan kewajiban teknis UU PDP/PP pelaksana belum dicek ke sumber primer. Klaim internal menyebut nominal 12% / efektif 11% via DPP 11/12 (PMK 131/2024 + PMK 11/2025), status `[PERLU VERIFIKASI]`. | Modul pajak bisa dibangun di atas tarif/kewajiban yang salah → sengketa pajak atau sanksi UU PDP | **Terbuka** — memblokir modul pajak | `@librarian` (riset) + `@security-reviewer` (PDP) + owner | Cek sumber primer ke **DJP** (tarif PPN berlaku) dan **JDIH** (UU PDP + PP pelaksana); catat URL + tanggal akses; perbarui `DECISION_LOG.md` D-013 |
| KI-02 | ~~**Versi PostgreSQL host belum dipastikan.**~~ **DITUTUP 2026-11-25** → D-017: pin `postgres:18`; image terverifikasi via `docker manifest inspect`. Sisa: `uuidv7()` belum diuji runtime | — | **Tertutup** (D-017) | `@oracle` | Sisa verifikasi runtime di Gate 2 (`verify.ps1`) |
| KI-03 | ~~**Mode connection pooler (PgBouncer) memengaruhi keamanan RLS.**~~ **DITUTUP 2026-11-25** → D-018: topologi awal tanpa pooler; `SET LOCAL` tetap wajib | — | **Tertutup** (D-018) | `@oracle` + `@security-reviewer` | Bila pooler ditambahkan nanti, buktikan dengan `RlsBypassTest` pada konfigurasi nyata |
| KI-04 | **Gap review N-1..N-10 belum masuk SPEC**: (N-1) definisi tanggal bisnis & cut-off, (N-2) pembulatan kembalian, (N-3) penomoran dokumen, (N-4) PO parsial/backorder, (N-5) sengketa provider pulsa, (N-6) petty cash/float awal shift, (N-7) matriks hardware, (N-8) dedup pelanggan, (N-9) SLA dukungan pelanggan, (N-10) ekspor data penuh & exit | Fitur inti berpotensi dibangun tanpa aturan untuk kasus nyata konter → laporan salah hari, selisih kas palsu, utang supplier salah, kerugian pulsa tak terdokumentasi | **Terbuka** | `@product-manager` (aturan bisnis) + `@oracle` (desain) | Masukkan N-1..N-10 ke `SPEC.md` v1 sebagai user story + AC bernomor dan traceability 100% (Gate 1); bila ditunda, catat alasan + pemiliknya di sini |
| KI-05 | **Asumsi terbuka A-1..A-9 belum divalidasi** (owner mau input harian, profit = alasan membayar, kasir bisa pakai tanpa pelatihan, NFR, RICE, tarif pajak/PDP, jam operasional, ukuran pasar 321k–642k, churn 5–8%). Dilarang dipakai sebagai dasar klaim. | Keputusan turunan (prioritas fitur, bahasa UI, onboarding) bisa berubah setelah pilot; MVP berisiko besar tidak dipakai bila A-1/A-3 salah | **Terbuka** — validasi pasar eksplisit **dilewati** (D-004), risiko disadari | owner + `@product-manager` | Jalankan pilot 14 hari (D-004) + task test prototipe (5 partisipan); catat hasil nyata di `ENGINEERING_LESSONS.md` dan perbarui `DECISION_LOG.md` |
| KI-06 | **Repo belum punya kode, CI, maupun `scripts/verify.ps1`.** Repo saat ini hanya berisi dokumentasi: `DECISION_LOG.md`, `TODO.md`, `docs/00_DISCOVERY/`, `docs/07_REVIEW/`, dan berkas governance ini. | Tidak ada gerbang mekanis (exit 0) yang bisa dijalankan; klaim "selesai" belum bisa diverifikasi otomatis sampai Gate 2 | **Terbuka** — sesuai jadwal (Gate 2) | `@fixer` + `@devops` | Buat scaffold monorepo + CI (< 10 menit) + `scripts/verify.ps1` (lint, typecheck, unit, migration up/down, build FE, cek port hardcode, cek `.env.example`) pada Gate 2; jalankan sampai exit 0 |

---

## Rujukan

- `DECISION_LOG.md` — D-004, D-005, D-006, D-007, D-008, D-012, D-013 + asumsi terbuka A-1..A-9.
- `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` — §5 gap N-1..N-10, §6 urutan gate.
- `docs/07_REVIEW/04-ops-critique.md` — §4 backup & restore drill, §5 CI/CD & gerbang verifikasi.
- `TODO.md` — status lane & blokir aktif.
