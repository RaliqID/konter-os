-- Uji INV-1: jurnal TIDAK balance harus ditolak saat COMMIT (constraint trigger DEFERRABLE INITIALLY DEFERRED).
-- Semua dalam satu transaksi. Kalau trigger bekerja, COMMIT melempar exception dan tidak ada jejak tersisa.
-- Catatan: `users` dibuat di dalam transaksi ini karena `journal_entries.posted_by` NOT NULL.

BEGIN;

-- 1. Akun uji pada tenant pertama.
INSERT INTO accounts (id, tenant_id, code, name, type, is_cash, is_active, created_at, updated_at)
SELECT uuidv7(), id, 'TST01', 'Akun Uji Debit', 'asset', false, true, now(), now()
FROM tenants ORDER BY created_at LIMIT 1;

INSERT INTO accounts (id, tenant_id, code, name, type, is_cash, is_active, created_at, updated_at)
SELECT uuidv7(), id, 'TST02', 'Akun Uji Kredit', 'asset', false, true, now(), now()
FROM tenants ORDER BY created_at LIMIT 1;

-- 2. User uji (dipakai sebagai posted_by).
INSERT INTO users (id, tenant_id, name, email, password_hash, created_at, updated_at)
SELECT uuidv7(), id, 'Uji INV-1', 'inv1-uji@localhost', '$2y$04$invalidhashplaceholder000000000000000000000000000000000000', now(), now()
FROM tenants ORDER BY created_at LIMIT 1;

\echo '--- header jurnal: harus 1 baris ---'
INSERT INTO journal_entries (id, tenant_id, branch_id, entry_no, entry_date, source_type, source_id, description, posted_at, posted_by)
SELECT uuidv7(), t.id, NULL, 999001, CURRENT_DATE, 'manual', NULL, 'UJI BALANCE (harus gagal di COMMIT)', now(), u.id
FROM tenants t JOIN users u ON u.tenant_id = t.id AND u.email = 'inv1-uji@localhost'
ORDER BY t.created_at LIMIT 1;

\echo '--- baris jurnal: 2 baris, debit 1000 vs kredit 900 (TIDAK balance) ---'
INSERT INTO journal_lines (id, tenant_id, entry_id, line_no, account_id, debit, credit, memo)
SELECT uuidv7(), je.tenant_id, je.id, 1, a.id, 1000.00, 0, 'debit uji'
FROM journal_entries je
JOIN accounts a ON a.tenant_id = je.tenant_id AND a.code = 'TST01'
WHERE je.entry_no = 999001;

INSERT INTO journal_lines (id, tenant_id, entry_id, line_no, account_id, debit, credit, memo)
SELECT uuidv7(), je.tenant_id, je.id, 2, a.id, 0, 900.00, 'kredit uji'
FROM journal_entries je
JOIN accounts a ON a.tenant_id = je.tenant_id AND a.code = 'TST02'
WHERE je.entry_no = 999001;

\echo '--- COMMIT: expect ERROR (jurnal tidak balance) ---'
COMMIT;
