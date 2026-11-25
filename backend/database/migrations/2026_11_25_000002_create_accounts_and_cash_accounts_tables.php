<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE accounts (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                code text NOT NULL,
                name text NOT NULL,
                type text NOT NULL CHECK (type IN ('asset', 'liability', 'equity', 'revenue', 'contra_revenue', 'expense')),
                is_cash boolean NOT NULL DEFAULT false,
                is_active boolean NOT NULL DEFAULT true,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, code)
            );
            CREATE INDEX idx_accounts_tenant_type ON accounts (tenant_id, type);

            CREATE TABLE cash_accounts (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
                account_id uuid NOT NULL REFERENCES accounts(id) ON DELETE RESTRICT,
                name text NOT NULL,
                kind text NOT NULL CHECK (kind IN ('till', 'petty', 'bank', 'ewallet')),
                is_active boolean NOT NULL DEFAULT true,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, branch_id, name)
            );
            CREATE INDEX idx_cash_accounts_tenant_branch ON cash_accounts (tenant_id, branch_id);
            CREATE INDEX idx_cash_accounts_account ON cash_accounts (tenant_id, account_id);

            CREATE TABLE account_balances (
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                account_id uuid NOT NULL REFERENCES accounts(id) ON DELETE RESTRICT,
                balance numeric(19,2) NOT NULL DEFAULT 0,
                updated_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (tenant_id, account_id)
            );
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS account_balances;
            DROP TABLE IF EXISTS cash_accounts;
            DROP TABLE IF EXISTS accounts;
        SQL);
    }
};
