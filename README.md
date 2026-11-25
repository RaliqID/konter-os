# KONTER OS

Sistem manajemen konter HP: POS, stok, ledger keuangan, dan laporan untuk konter kecil.

## Apa ini

KONTER OS adalah aplikasi yang menjaga stok akurat, membuat kas bisa dipertanggungjawabkan, menghitung keuntungan dengan benar, dan memastikan transaksi tidak hilang. Ruang lingkup awal: POS, katalog & stok, keuangan (double-entry), pelanggan, laporan, plus pengaturan. Rujukan tujuan: `DECISION_LOG.md` D-001 dan D-014 (navigasi 7 item + 1 utility).

## Siapa penggunanya

- **Owner konter** — pemilik yang memegang kendali kas, harga modal, dan laporan.
- **Kasir** — pegawai yang melayani penjualan pada satu perangkat, bergantian lewat PIN.
- **Manager** — pengguna dengan kewenangan approval (pada pilot 1 konter, role ini dapat dipegang owner).
- **Staff** — pengguna operasional tanpa kewenangan keuangan.

Peran, izin, dan separation of duties: `DECISION_LOG.md` D-009. Segment target = konter HP kecil 1–2 pegawai (aksesoris + pulsa/paket data + servis ringan).

## Status proyek

**Gate 1 — Kontrak. Kode belum ada.**

Repo saat ini hanya berisi dokumentasi:

- `DECISION_LOG.md` — keputusan mengikat D-001..D-016 + asumsi terbuka A-1..A-9.
- `TODO.md` — papan kerja dan status lane.
- `docs/00_DISCOVERY/vision-input.md` — input visi mentah owner.
- `docs/07_REVIEW/` — enam artefak kritik + `00-RINGKASAN-KRITIK.md`.
- `AGENTS.md`, `ENGINEERING_LESSONS.md`, `REJECTED_APPROACHES.md`, `KNOWN_ISSUES.md` — berkas governance.

Belum ada: kode program, migrasi, CI, `scripts/verify.ps1`, maupun infrastruktur. Koding **dilarang dimulai** sebelum `SPEC.md` + `DECISION_LOG.md` disetujui (`DECISION_LOG.md` D-016). Urutan gate lengkap: `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` §6.

## Struktur folder yang direncanakan

Monorepo. Folder berikut **direncanakan**, belum dibuat.

| Folder | Isi yang direncanakan |
|---|---|
| `docs/` | Dokumentasi per fase (discovery, product, system design, UI/UX, development, testing, deployment) — struktur mengikuti `docs/00_DISCOVERY/vision-input.md` §13 |
| `frontend/` | Aplikasi Next.js + TypeScript (web responsive-first + PWA installable) |
| `backend/` | Aplikasi Laravel (API, Policy, ledger, job queue) |
| `infrastructure/` | Docker Compose, konfigurasi lingkungan, backup/PITR, monitoring |
| `tests/` | Fixture dan pengujian lintas-lapisan |
| `scripts/` | Gerbang verifikasi `scripts/verify.ps1` dan utilitas repo |

## Cara mulai

**Belum ada.** Repo belum punya kode, dependensi, kontainer, maupun skrip yang bisa dijalankan, sehingga tidak ada perintah instalasi atau menjalankan aplikasi yang sah saat ini. Perintah apa pun akan ditulis setelah scaffold dibuat pada Gate 2 — tidak ada perintah yang diarang di sini.

## Rujukan

| Kebutuhan | Berkas |
|---|---|
| Keputusan mengikat + asumsi terbuka | `DECISION_LOG.md` |
| Papan kerja aktif | `TODO.md` |
| Rekonsiliasi kritik, gap, urutan gate, aturan mengikat | `docs/07_REVIEW/00-RINGKASAN-KRITIK.md` |
| Visi mentah owner | `docs/00_DISCOVERY/vision-input.md` |
| Aturan lokal untuk agent & kontributor | `AGENTS.md` |
| Pelajaran kegagalan, pendekatan ditolak, isu terbuka | `ENGINEERING_LESSONS.md` · `REJECTED_APPROACHES.md` · `KNOWN_ISSUES.md` |
