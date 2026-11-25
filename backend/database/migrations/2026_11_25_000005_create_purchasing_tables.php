<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE purchases (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
                supplier_id uuid NOT NULL REFERENCES suppliers(id) ON DELETE RESTRICT,
                doc_no text NOT NULL,
                status text NOT NULL DEFAULT 'draft' CHECK (status IN (
                    'draft', 'ordered', 'partially_received', 'received', 'cancelled'
                )),
                ordered_at timestamptz,
                total numeric(19,2) NOT NULL DEFAULT 0 CHECK (total >= 0),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, doc_no)
            );
            CREATE INDEX idx_purchases_tenant_branch_status ON purchases (tenant_id, branch_id, status);
            CREATE INDEX idx_purchases_tenant_supplier ON purchases (tenant_id, supplier_id);

            CREATE TABLE purchase_items (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                purchase_id uuid NOT NULL REFERENCES purchases(id) ON DELETE RESTRICT,
                product_id uuid NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
                qty_ordered numeric(18,3) NOT NULL CHECK (qty_ordered > 0),
                qty_received numeric(18,3) NOT NULL DEFAULT 0 CHECK (qty_received >= 0 AND qty_received <= qty_ordered),
                unit_cost numeric(19,4) NOT NULL CHECK (unit_cost >= 0),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_purchase_items_tenant_purchase ON purchase_items (tenant_id, purchase_id);
            CREATE INDEX idx_purchase_items_purchase ON purchase_items (purchase_id);
            CREATE INDEX idx_purchase_items_product ON purchase_items (tenant_id, product_id);

            CREATE TABLE purchase_receipts (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                purchase_id uuid NOT NULL REFERENCES purchases(id) ON DELETE RESTRICT,
                doc_no text NOT NULL,
                received_at timestamptz NOT NULL DEFAULT now(),
                received_by uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, doc_no)
            );
            CREATE INDEX idx_purchase_receipts_tenant_purchase ON purchase_receipts (tenant_id, purchase_id);

            CREATE TABLE purchase_receipt_items (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                receipt_id uuid NOT NULL REFERENCES purchase_receipts(id) ON DELETE RESTRICT,
                purchase_item_id uuid NOT NULL REFERENCES purchase_items(id) ON DELETE RESTRICT,
                qty numeric(18,3) NOT NULL CHECK (qty > 0),
                unit_cost numeric(19,4) NOT NULL CHECK (unit_cost >= 0),
                lot_id uuid REFERENCES stock_lots(id) ON DELETE RESTRICT,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_purchase_receipt_items_tenant_receipt ON purchase_receipt_items (tenant_id, receipt_id);
            CREATE INDEX idx_purchase_receipt_items_receipt ON purchase_receipt_items (receipt_id);
            CREATE INDEX idx_purchase_receipt_items_item ON purchase_receipt_items (tenant_id, purchase_item_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS purchase_receipt_items;
            DROP TABLE IF EXISTS purchase_receipts;
            DROP TABLE IF EXISTS purchase_items;
            DROP TABLE IF EXISTS purchases;
        SQL);
    }
};
