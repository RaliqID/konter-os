<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE providers (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                code text NOT NULL,
                name text NOT NULL,
                credentials_enc text,
                is_active boolean NOT NULL DEFAULT true,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, code)
            );
            CREATE INDEX idx_providers_tenant ON providers (tenant_id);

            CREATE TABLE digital_products (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                provider_id uuid NOT NULL REFERENCES providers(id) ON DELETE RESTRICT,
                product_id uuid REFERENCES products(id) ON DELETE RESTRICT,
                denomination numeric(19,2) NOT NULL CHECK (denomination > 0),
                label text NOT NULL,
                provider_cost numeric(19,4) NOT NULL CHECK (provider_cost >= 0),
                sell_price numeric(19,2) NOT NULL CHECK (sell_price >= 0),
                is_active boolean NOT NULL DEFAULT true,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, provider_id, denomination)
            );
            CREATE INDEX idx_digital_products_tenant_provider ON digital_products (tenant_id, provider_id);
            CREATE INDEX idx_digital_products_tenant_product ON digital_products (tenant_id, product_id);

            CREATE TABLE transactions (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
                doc_no text NOT NULL,
                shift_id uuid NOT NULL REFERENCES cash_shifts(id) ON DELETE RESTRICT,
                customer_id uuid REFERENCES customers(id) ON DELETE RESTRICT,
                cashier_id uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                lifecycle text NOT NULL DEFAULT 'draft'
                    CHECK (lifecycle IN ('draft', 'confirmed', 'completed', 'voided')),
                payment_status text NOT NULL DEFAULT 'unpaid'
                    CHECK (payment_status IN ('unpaid', 'partial', 'paid', 'overpaid')),
                fulfillment text NOT NULL CHECK (fulfillment IN ('fisik', 'digital', 'jasa')),
                reversal_status text NOT NULL DEFAULT 'none'
                    CHECK (reversal_status IN ('none', 'reversed')),
                subtotal numeric(19,2) NOT NULL DEFAULT 0 CHECK (subtotal >= 0),
                discount_total numeric(19,2) NOT NULL DEFAULT 0 CHECK (discount_total >= 0),
                tax_scheme text NOT NULL DEFAULT 'none' CHECK (tax_scheme IN ('none', 'ppn')),
                tax_rate numeric(9,6) NOT NULL DEFAULT 0,
                tax_base numeric(19,2) NOT NULL DEFAULT 0,
                tax_amount numeric(19,2) NOT NULL DEFAULT 0,
                dpp_ratio numeric(9,6) NOT NULL DEFAULT 1,
                total numeric(19,2) NOT NULL DEFAULT 0,
                rounding_adjustment numeric(19,2) NOT NULL DEFAULT 0,
                business_date date NOT NULL,
                confirmed_at timestamptz,
                reverses_transaction_id uuid REFERENCES transactions(id) ON DELETE RESTRICT,
                void_reason text,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, doc_no),
                CONSTRAINT chk_void_requires_reason CHECK (lifecycle <> 'voided' OR void_reason IS NOT NULL)
            );
            CREATE INDEX idx_tx_branch_date ON transactions (tenant_id, branch_id, business_date);
            CREATE INDEX idx_tx_shift ON transactions (tenant_id, shift_id);
            CREATE INDEX idx_tx_paystatus ON transactions (tenant_id, payment_status);
            CREATE INDEX idx_tx_customer ON transactions (tenant_id, customer_id);
            CREATE INDEX idx_tx_cashier ON transactions (tenant_id, cashier_id);

            CREATE TABLE digital_transactions (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                digital_product_id uuid NOT NULL REFERENCES digital_products(id) ON DELETE RESTRICT,
                transaction_id uuid REFERENCES transactions(id) ON DELETE RESTRICT,
                destination text NOT NULL,
                cost_price_snapshot numeric(19,4) NOT NULL CHECK (cost_price_snapshot >= 0),
                sell_price_snapshot numeric(19,2) NOT NULL CHECK (sell_price_snapshot >= 0),
                status text NOT NULL DEFAULT 'created'
                    CHECK (status IN ('created', 'pending', 'success', 'failed')),
                provider_ref text,
                provider_status_raw text,
                raw_callback jsonb,
                failure_reason text,
                settled_at timestamptz,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, provider_ref)
            );
            CREATE INDEX idx_digital_tx_tenant_status ON digital_transactions (tenant_id, status);
            CREATE INDEX idx_digital_tx_tenant_transaction ON digital_transactions (tenant_id, transaction_id);

            CREATE TABLE transaction_items (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                transaction_id uuid NOT NULL REFERENCES transactions(id) ON DELETE RESTRICT,
                product_id uuid REFERENCES products(id) ON DELETE RESTRICT,
                kind text NOT NULL CHECK (kind IN ('goods', 'digital', 'service')),
                qty numeric(18,3) NOT NULL CHECK (qty > 0),
                unit_price numeric(19,2) NOT NULL CHECK (unit_price >= 0),
                unit_cost numeric(19,4) NOT NULL CHECK (unit_cost >= 0),
                line_discount numeric(19,2) NOT NULL DEFAULT 0 CHECK (line_discount >= 0),
                line_total numeric(19,2) NOT NULL CHECK (line_total >= 0),
                digital_transaction_id uuid REFERENCES digital_transactions(id) ON DELETE RESTRICT
            );
            CREATE INDEX idx_ti_tx ON transaction_items (transaction_id);
            CREATE INDEX idx_ti_product ON transaction_items (tenant_id, product_id);
            CREATE INDEX idx_ti_digital_tx ON transaction_items (tenant_id, digital_transaction_id);

            CREATE TABLE payments (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                transaction_id uuid NOT NULL REFERENCES transactions(id) ON DELETE RESTRICT,
                method text NOT NULL CHECK (method IN ('cash', 'qris', 'transfer', 'ewallet', 'store_credit')),
                cash_account_id uuid NOT NULL REFERENCES cash_accounts(id) ON DELETE RESTRICT,
                amount numeric(19,2) NOT NULL CHECK (amount > 0),
                paid_at timestamptz NOT NULL DEFAULT now(),
                reference text,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_payments_tenant_tx ON payments (tenant_id, transaction_id);
            CREATE INDEX idx_payments_tenant_cash_account ON payments (tenant_id, cash_account_id);

            CREATE TABLE webhook_events (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                provider_id uuid NOT NULL REFERENCES providers(id) ON DELETE RESTRICT,
                provider_event_id text NOT NULL,
                payload_hash text NOT NULL,
                signature_valid boolean NOT NULL DEFAULT false,
                received_at timestamptz NOT NULL DEFAULT now(),
                processed_at timestamptz,
                status text NOT NULL DEFAULT 'received'
                    CHECK (status IN ('received', 'processed', 'ignored', 'failed')),
                UNIQUE (provider_id, provider_event_id)
            );
            CREATE INDEX idx_webhook_events_tenant_received ON webhook_events (tenant_id, received_at);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS webhook_events;
            DROP TABLE IF EXISTS payments;
            DROP TABLE IF EXISTS transaction_items;
            DROP TABLE IF EXISTS digital_transactions;
            DROP TABLE IF EXISTS transactions;
            DROP TABLE IF EXISTS digital_products;
            DROP TABLE IF EXISTS providers;
        SQL);
    }
};
