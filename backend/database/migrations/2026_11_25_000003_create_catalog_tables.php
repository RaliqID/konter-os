<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE categories (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                parent_id uuid REFERENCES categories(id) ON DELETE RESTRICT,
                name text NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, parent_id, name)
            );
            CREATE UNIQUE INDEX uq_categories_root_name
                ON categories (tenant_id, name)
                WHERE parent_id IS NULL;
            CREATE INDEX idx_categories_tenant ON categories (tenant_id);
            CREATE INDEX idx_categories_parent ON categories (tenant_id, parent_id);

            CREATE TABLE products (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                sku text NOT NULL,
                barcode text,
                name text NOT NULL,
                category_id uuid REFERENCES categories(id) ON DELETE RESTRICT,
                kind text NOT NULL CHECK (kind IN ('goods', 'digital', 'service')),
                track_serial boolean NOT NULL DEFAULT false,
                sell_price numeric(19,2) NOT NULL DEFAULT 0 CHECK (sell_price >= 0),
                cost_price numeric(19,4) NOT NULL DEFAULT 0 CHECK (cost_price >= 0),
                is_active boolean NOT NULL DEFAULT true,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, sku)
            );
            CREATE INDEX idx_products_tenant_active ON products (tenant_id, is_active);
            CREATE INDEX idx_products_tenant_barcode ON products (tenant_id, barcode);
            CREATE INDEX idx_products_tenant_category ON products (tenant_id, category_id);

            CREATE TABLE suppliers (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                name text NOT NULL,
                phone text,
                is_active boolean NOT NULL DEFAULT true,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_suppliers_tenant ON suppliers (tenant_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS suppliers;
            DROP TABLE IF EXISTS products;
            DROP TABLE IF EXISTS categories;
        SQL);
    }
};
