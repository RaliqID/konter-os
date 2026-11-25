<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE journal_entries (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid REFERENCES branches(id) ON DELETE RESTRICT,
                entry_no bigint NOT NULL,
                entry_date date NOT NULL,
                source_type text NOT NULL,
                source_id uuid,
                description text NOT NULL,
                reverses_entry_id uuid REFERENCES journal_entries(id) ON DELETE RESTRICT,
                posted_at timestamptz NOT NULL DEFAULT now(),
                posted_by uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                UNIQUE (tenant_id, entry_no)
            );
            CREATE INDEX idx_je_tenant_date ON journal_entries (tenant_id, entry_date);
            CREATE INDEX idx_je_tenant_branch_date ON journal_entries (tenant_id, branch_id, entry_date);
            CREATE INDEX idx_je_source ON journal_entries (tenant_id, source_type, source_id);

            CREATE TABLE journal_lines (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                entry_id uuid NOT NULL REFERENCES journal_entries(id) ON DELETE RESTRICT,
                line_no smallint NOT NULL,
                account_id uuid NOT NULL REFERENCES accounts(id) ON DELETE RESTRICT,
                debit numeric(19,2) NOT NULL DEFAULT 0 CHECK (debit >= 0),
                credit numeric(19,2) NOT NULL DEFAULT 0 CHECK (credit >= 0),
                memo text,
                CONSTRAINT chk_line_one_side CHECK (debit = 0 OR credit = 0),
                CONSTRAINT chk_line_nonzero CHECK (debit <> 0 OR credit <> 0),
                UNIQUE (entry_id, line_no)
            );
            CREATE INDEX idx_jl_entry ON journal_lines (entry_id);
            CREATE INDEX idx_jl_account ON journal_lines (tenant_id, account_id);

            CREATE TABLE expenses (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
                cash_account_id uuid NOT NULL REFERENCES cash_accounts(id) ON DELETE RESTRICT,
                category text NOT NULL,
                amount numeric(19,2) NOT NULL CHECK (amount > 0),
                paid_at timestamptz NOT NULL DEFAULT now(),
                attachment_path text,
                approved_by uuid REFERENCES users(id) ON DELETE RESTRICT,
                business_date date NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_expenses_tenant_date ON expenses (tenant_id, business_date);
            CREATE INDEX idx_expenses_tenant_branch_date ON expenses (tenant_id, branch_id, business_date);

            CREATE TABLE payables (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                supplier_id uuid NOT NULL REFERENCES suppliers(id) ON DELETE RESTRICT,
                purchase_id uuid REFERENCES purchases(id) ON DELETE RESTRICT,
                amount numeric(19,2) NOT NULL CHECK (amount > 0),
                paid_amount numeric(19,2) NOT NULL DEFAULT 0 CHECK (paid_amount >= 0 AND paid_amount <= amount),
                due_date date,
                status text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'partial', 'paid', 'void')),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_payables_tenant_status_due ON payables (tenant_id, status, due_date);
            CREATE INDEX idx_payables_tenant_supplier ON payables (tenant_id, supplier_id);

            CREATE TABLE payable_payments (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                payable_id uuid NOT NULL REFERENCES payables(id) ON DELETE RESTRICT,
                cash_account_id uuid NOT NULL REFERENCES cash_accounts(id) ON DELETE RESTRICT,
                amount numeric(19,2) NOT NULL CHECK (amount > 0),
                paid_at timestamptz NOT NULL DEFAULT now(),
                journal_entry_id uuid NOT NULL REFERENCES journal_entries(id) ON DELETE RESTRICT,
                created_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_payable_payments_tenant_payable ON payable_payments (tenant_id, payable_id);

            CREATE TABLE receivables (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                customer_id uuid NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
                transaction_id uuid REFERENCES transactions(id) ON DELETE RESTRICT,
                amount numeric(19,2) NOT NULL CHECK (amount > 0),
                paid_amount numeric(19,2) NOT NULL DEFAULT 0 CHECK (paid_amount >= 0 AND paid_amount <= amount),
                due_date date,
                status text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'partial', 'paid', 'written_off')),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_receivables_tenant_status_due ON receivables (tenant_id, status, due_date);
            CREATE INDEX idx_receivables_tenant_customer ON receivables (tenant_id, customer_id);

            CREATE TABLE receivable_payments (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                receivable_id uuid NOT NULL REFERENCES receivables(id) ON DELETE RESTRICT,
                cash_account_id uuid NOT NULL REFERENCES cash_accounts(id) ON DELETE RESTRICT,
                amount numeric(19,2) NOT NULL CHECK (amount > 0),
                paid_at timestamptz NOT NULL DEFAULT now(),
                journal_entry_id uuid NOT NULL REFERENCES journal_entries(id) ON DELETE RESTRICT,
                created_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_receivable_payments_tenant_receivable ON receivable_payments (tenant_id, receivable_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS receivable_payments;
            DROP TABLE IF EXISTS receivables;
            DROP TABLE IF EXISTS payable_payments;
            DROP TABLE IF EXISTS payables;
            DROP TABLE IF EXISTS expenses;
            DROP TABLE IF EXISTS journal_lines;
            DROP TABLE IF EXISTS journal_entries;
        SQL);
    }
};
