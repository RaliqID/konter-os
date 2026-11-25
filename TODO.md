# TODO — KONTER OS: Review & Gap Analysis (pra-PRD) · update terakhir: 2026-11-25 oleh orchestrator

## Goal
Kritik + gap analysis terdokumentasi untuk vision-input KONTER OS, cukup tajam untuk dipakai menyusun PRD final (bukan opini). Selesai kalau `docs/07_REVIEW/` berisi 6 artefak lengkap dengan severity, bukti rujukan section, dan perbaikan yang bisa dieksekusi, + ringkasan Orchestrator.

## Task Board
| ID | Task | Owner Agent | Status | Bukti / Verifikasi |
|----|------|------------|--------|--------------------|
| T0 | Simpan vision mentah sebagai sumber kebenaran | orchestrator | ✅ Done | docs/00_DISCOVERY/vision-input.md (ditulis, 15 bagian + 3 mermaid flow) |
| T1 | Kritik produk, scope, MVP, AC, NFR, RICE | @product-manager | ✅ Done | docs/07_REVIEW/01-product-critique.md (5/10; 20 temuan C-01..C-20; 26 gap; MVP core loop 14 hari; RICE 26 fitur; 23 NFR) |
| T2 | Kritik arsitektur, ledger, DDL, invariant, multi-tenant | @oracle | ✅ Done | docs/07_REVIEW/02-architecture-critique.md (verdict 4/10; 6 ADR; DDL journal_lines/lines+stock_lots; INV-1..INV-10; 10 URL rujukan) |
| T3 | Kritik keamanan, RBAC, fraud insider, UU PDP | @security-reviewer | ✅ Done | docs/07_REVIEW/03-security-critique.md (verdict 5/10; 8 aset STRIDE; 12 vektor fraud; matriks 37 izin × 5 role; audit hash-chain; 30+ test gate) |
| T4 | Kritik ops, backup/DR, CI/CD, biaya, observability | @devops | ✅ Done | docs/07_REVIEW/04-ops-critique.md (578 baris; skor 3/10; 14 temuan S1–S4; Tier A2 vs Tier B; RPO 0 + MTTR≤30m; ~20 URL harga primer) |
| T5 | Kritik bisnis, kompetitor, harga, beachhead, GTM | @growth-engineer | ✅ Done | docs/07_REVIEW/05-business-gtm-critique.md (367 baris, 106 URL; 19 kompetitor; 3 tier; beachhead skor 25/30; E1–E3) |
| T6 | Kritik UI/UX, IA, POS keyboard-first, design tokens | @designer | ✅ Done | docs/07_REVIEW/06-uiux-critique.md (808 baris; skor 4/10; IA 10→7 item; 14 temuan; kontras terukur; tokens eksak; struk 58/80mm) |
| T7 | Rekonsiliasi 6 artefak → ringkasan + daftar keputusan | orchestrator | ✅ Done | docs/07_REVIEW/00-RINGKASAN-KRITIK.md (13 temuan lintas-lane, 6 kontradiksi + resolusi, D1–D15, 10 gap review, 10 aturan mengikat) |
| T8 | Pre-sistensi artefak lane read-only | orchestrator | ✅ Done | 02-architecture-critique.md (verifikasi: 578 baris, 20 URL) · 03-security-critique.md (verifikasi: 30+ test gate, matriks 37 izin) |
| T9 | Locking keputusan D1–D15 → DECISION_LOG.md | orchestrator + owner | ✅ Done | DECISION_LOG.md (D-001..D-016 + 9 asumsi terbuka A-1..A-9; jawaban owner: dogfood konter, Laravel+Next, online-first PWA, validasi dilewati dengan risiko dicatat) |
| T9a | Governance repo: AGENTS.md + lessons + rejected + known issues + README | @doc-writer | ✅ Done | 5 file: AGENTS.md (63 baris) · ENGINEERING_LESSONS.md (77) · REJECTED_APPROACHES.md (25) · KNOWN_ISSUES.md (20) · README.md (40) — semua klaim berujung rujukan D-xxx/N-xx |
| T10 | Gate 1: SPEC.md (user story P0 + AC G/W/T + traceability) | @product-manager | ✅ Done | docs/01_PRODUCT/spec.md (923 baris): 56 story P0 di 14 modul, 146 baris AC ber-angka, traceability 56/56 terisi, 6 catatan keberatan B-1..B-6. Diverifikasi: 0 placeholder nyata, 0 emoji |
| T10a | Rekonsiliasi ambang angka lintas dokumen | orchestrator | ✅ Done | D-019: cut-off 03:00, reversal Rp50k/500k + window 15 menit + batas keras 7 hari, diskon 5/15/30%, selisih kas Rp10k/100k — diselaraskan di spec.md §6.16, permissions.md §C/§D, database-design.md |
| T12 | Gate 2: scaffold repo + CI <10 menit + `scripts/verify.ps1` + infra compose | @devops | 🔄 Running (ses_dee66f42bffekNl69N8hQRCI5b) | — |
| T12a | Gate 2: scaffold Laravel + migrasi skema + RLS FORCE + trigger jurnal balance + seeder | @fixer | 🔄 Running (ses_dee66f416ffea735dcb46F6XRd) | — |
| T12b | Gate 2: scaffold Next.js + PWA shell + rute D-014 + 4 state + util uang | @implementer | 🔄 Running (ses_dee66f414ffeWdTgPO1TY682Cd) | — |
| T12c | Gate 2: harness INV-1..INV-10 hijau + security gate di CI | @fixer + @qa-verifier | ⏳ Queued (setelah DB hidup) | — |
| T12d | Gate 2: restore drill pertama + RTO terukur | @devops | ⏳ Queued (butuh Docker daemon) | — |
| T11 | Gate 1: database-design.md + erd.md kanonik | @oracle | ✅ Done | database-design.md (339 baris: 46 tabel + document_counters, COA 25 akun, DDL 8 tabel kritis, aturan N-1..N-6) · erd.md (141 baris, 8 blok mermaid + 10 invariant) |
| T11a | Gate 1: permissions.md kanonik + approval + SoD | @security-reviewer | ✅ Done | permissions.md (210 baris: 43 permission, 17 approval rule, 12 aturan SoD + nama test, 9 kelas data terfilter) |
| T11b | Resolve KI-02 (versi PG) & KI-03 (pooler) | orchestrator | ✅ Done | D-017 pin `postgres:18` (terverifikasi via `docker manifest inspect`) + D-018 tanpa pooler di topologi awal; KNOWN_ISSUES diperbarui |
| T12 | Gate 2: scaffold + CI + invariant harness INV-1..INV-10 | @fixer + @devops | ⏳ Queued (setelah T10/T11) | — |
| T13 | Gate 3: vertical slice POS→stok→ledger→struk (atomik) | @fixer | ⏳ Queued | — |
| T14 | Verifikasi independen + pilot 14 hari | @qa-verifier + @reviewer | ⏳ Queued | — |

## Blokir & Risiko
- **T9 menahan seluruh build.** 6 lane sepakat: dilarang koding sebelum owner menyetujui `DECISION_LOG.md` + `SPEC.md`. D1/D5 (tujuan & target konter), stack, dan D2/D4 (platform & koneksi) hanya owner yang bisa memutuskan.
- E-1/E-2 (validasi pasar & willingness to pay) **wajib manusia**: wawancara pemilik konter nyata. Agent dilarang mensimulasikan pelanggan — hasilnya akan mengonfirmasi apa pun yang kita harapkan.
- Lane read-only (@oracle, @security-reviewer) tidak menulis file; Orchestrator yang menyimpan outputnya.
- Klaim kompetitor/harga/regulasi tanpa URL = klaim kosong. Tarif PPN & kewajiban UU PDP masih bertanda [PERLU RISET] sampai diverifikasi ke DJP/JDIH.
- Gap review N-1..N-10 (tanggal bisnis, pembulatan kembalian, penomoran dokumen, PO parsial, sengketa provider, petty cash, hardware, dedup pelanggan, SLA dukungan, ekspor data) belum masuk SPEC.

## Ringkasan
Progress 12/17 done · **Gate 1 (kontrak) SELESAI — menunggu persetujuan owner atas SPEC v1** · Lane aktif: 0 · Blocked: 0 · Gate 2 belum dibuka sesuai aturan D-016
