<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE cash_shifts (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
                cash_account_id uuid NOT NULL REFERENCES cash_accounts(id) ON DELETE RESTRICT,
                opened_by uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                opened_at timestamptz NOT NULL DEFAULT now(),
                opening_float numeric(19,2) NOT NULL DEFAULT 0 CHECK (opening_float >= 0),
                business_date date NOT NULL,
                status text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'closed')),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE UNIQUE INDEX uq_cash_shifts_one_open_per_user
                ON cash_shifts (tenant_id, branch_id, opened_by)
                WHERE status = 'open';
            CREATE INDEX idx_cash_shifts_tenant_branch_status ON cash_shifts (tenant_id, branch_id, status);
            CREATE INDEX idx_cash_shifts_tenant_branch_date ON cash_shifts (tenant_id, branch_id, business_date);

            CREATE TABLE shift_closings (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                shift_id uuid NOT NULL UNIQUE REFERENCES cash_shifts(id) ON DELETE RESTRICT,
                closed_by uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                cash_expected numeric(19,2) NOT NULL CHECK (cash_expected >= 0),
                cash_counted numeric(19,2) NOT NULL CHECK (cash_counted >= 0),
                variance numeric(19,2) GENERATED ALWAYS AS (cash_counted - cash_expected) STORED,
                variance_reason text,
                approved_by uuid REFERENCES users(id) ON DELETE RESTRICT,
                closed_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT chk_variance_reason CHECK (variance = 0 OR variance_reason IS NOT NULL),
                CONSTRAINT chk_variance_approver CHECK (abs(variance) <= 10000 OR approved_by IS NOT NULL),
                CONSTRAINT chk_variance_sod CHECK (approved_by IS NULL OR approved_by <> closed_by)
            );
            CREATE INDEX idx_shift_closings_tenant ON shift_closings (tenant_id);

            CREATE TABLE period_closes (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                period_start date NOT NULL,
                period_end date NOT NULL,
                closed_by uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                closed_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT chk_period_range CHECK (period_end >= period_start),
                UNIQUE (tenant_id, period_start, period_end)
            );
            CREATE INDEX idx_period_closes_tenant_end ON period_closes (tenant_id, period_end);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS period_closes;
            DROP TABLE IF EXISTS shift_closings;
            DROP TABLE IF EXISTS cash_shifts;
        SQL);
    }
};
