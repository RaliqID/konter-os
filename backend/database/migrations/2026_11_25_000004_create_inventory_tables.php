<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE stock_lots (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                product_id uuid NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
                serial_no text,
                qty_in numeric(18,3) NOT NULL CHECK (qty_in > 0),
                qty_remaining numeric(18,3) NOT NULL CHECK (qty_remaining BETWEEN 0 AND qty_in),
                unit_cost numeric(19,4) NOT NULL CHECK (unit_cost >= 0),
                received_at timestamptz NOT NULL DEFAULT now(),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, product_id, serial_no)
            );
            CREATE INDEX idx_stock_lots_tenant_product ON stock_lots (tenant_id, product_id);

            CREATE TABLE stock_movements (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
                product_id uuid NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
                lot_id uuid REFERENCES stock_lots(id) ON DELETE RESTRICT,
                qty_change numeric(18,3) NOT NULL CHECK (qty_change <> 0),
                unit_cost numeric(19,4) NOT NULL CHECK (unit_cost >= 0),
                reason text NOT NULL CHECK (reason IN (
                    'sale', 'purchase', 'return_in', 'return_out',
                    'adjustment', 'opname', 'transfer_in', 'transfer_out', 'damage'
                )),
                ref_type text,
                ref_id uuid,
                business_date date NOT NULL,
                occurred_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT
            );
            CREATE INDEX idx_sm_product_date ON stock_movements (tenant_id, product_id, business_date);
            CREATE INDEX idx_sm_branch_date ON stock_movements (tenant_id, branch_id, business_date);
            CREATE INDEX idx_sm_ref ON stock_movements (tenant_id, ref_type, ref_id);
            CREATE INDEX idx_sm_lot ON stock_movements (tenant_id, lot_id);

            CREATE TABLE product_stock (
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
                product_id uuid NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
                qty_on_hand numeric(18,3) NOT NULL DEFAULT 0 CHECK (qty_on_hand >= 0),
                avg_cost numeric(19,4) NOT NULL DEFAULT 0 CHECK (avg_cost >= 0),
                updated_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (tenant_id, branch_id, product_id)
            );
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS product_stock;
            DROP TABLE IF EXISTS stock_movements;
            DROP TABLE IF EXISTS stock_lots;
        SQL);
    }
};
