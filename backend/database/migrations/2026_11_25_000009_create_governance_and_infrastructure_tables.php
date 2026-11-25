<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE settings (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                key text NOT NULL,
                value jsonb NOT NULL DEFAULT '{}'::jsonb,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, key)
            );
            CREATE INDEX idx_settings_tenant ON settings (tenant_id);

            CREATE TABLE consent_records (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                customer_id uuid REFERENCES customers(id) ON DELETE RESTRICT,
                subject_type text NOT NULL,
                purpose text NOT NULL,
                policy_version text NOT NULL,
                granted_at timestamptz NOT NULL DEFAULT now(),
                revoked_at timestamptz,
                method text NOT NULL,
                ip inet,
                evidence_ref text
            );
            CREATE INDEX idx_consent_records_tenant_customer ON consent_records (tenant_id, customer_id);

            CREATE TABLE dsr_requests (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                customer_id uuid NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
                type text NOT NULL CHECK (type IN ('access', 'rectify', 'erase', 'withdraw')),
                received_at timestamptz NOT NULL DEFAULT now(),
                due_at timestamptz NOT NULL,
                completed_at timestamptz,
                status text NOT NULL DEFAULT 'open'
                    CHECK (status IN ('open', 'in_progress', 'completed', 'rejected'))
            );
            CREATE INDEX idx_dsr_requests_tenant_status ON dsr_requests (tenant_id, status);
            CREATE INDEX idx_dsr_requests_tenant_customer ON dsr_requests (tenant_id, customer_id);

            CREATE TABLE idempotency_keys (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                scope text NOT NULL,
                key text NOT NULL,
                request_hash text NOT NULL,
                response_body jsonb,
                status_code integer,
                created_at timestamptz NOT NULL DEFAULT now(),
                expires_at timestamptz NOT NULL,
                UNIQUE (tenant_id, scope, key)
            );
            CREATE INDEX idx_idem_expiry ON idempotency_keys (expires_at);

            CREATE TABLE outbox_events (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                aggregate_type text NOT NULL,
                aggregate_id uuid NOT NULL,
                event_type text NOT NULL,
                payload jsonb NOT NULL,
                status text NOT NULL DEFAULT 'pending'
                    CHECK (status IN ('pending', 'processing', 'done', 'failed')),
                attempts integer NOT NULL DEFAULT 0 CHECK (attempts >= 0),
                available_at timestamptz NOT NULL DEFAULT now(),
                processed_at timestamptz,
                created_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_outbox_pending
                ON outbox_events (status, available_at)
                WHERE status IN ('pending', 'failed');
            CREATE INDEX idx_outbox_tenant_status ON outbox_events (tenant_id, status, available_at);

            CREATE TABLE audit_logs (
                id bigserial PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid REFERENCES branches(id) ON DELETE RESTRICT,
                seq bigint NOT NULL,
                actor_user_id uuid,
                actor_role text NOT NULL,
                actor_label text NOT NULL,
                action text NOT NULL,
                resource_type text NOT NULL,
                resource_id text NOT NULL,
                before jsonb,
                after jsonb,
                reason text,
                ip inet,
                user_agent text,
                device_id text,
                request_id text NOT NULL,
                result text NOT NULL CHECK (result IN ('ok', 'denied', 'error')),
                created_at timestamptz NOT NULL DEFAULT now(),
                prev_hash char(64),
                hash char(64) NOT NULL,
                UNIQUE (tenant_id, seq)
            );
            CREATE INDEX idx_audit_tenant_time ON audit_logs (tenant_id, created_at);
            CREATE INDEX idx_audit_resource ON audit_logs (tenant_id, resource_type, resource_id);

            CREATE TABLE document_counters (
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                branch_id uuid NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
                doc_type text NOT NULL,
                period char(6) NOT NULL CHECK (period ~ '^[0-9]{6}$'),
                last_no bigint NOT NULL DEFAULT 0 CHECK (last_no >= 0),
                PRIMARY KEY (tenant_id, branch_id, doc_type, period)
            );
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS document_counters;
            DROP TABLE IF EXISTS audit_logs;
            DROP TABLE IF EXISTS outbox_events;
            DROP TABLE IF EXISTS idempotency_keys;
            DROP TABLE IF EXISTS dsr_requests;
            DROP TABLE IF EXISTS consent_records;
            DROP TABLE IF EXISTS settings;
        SQL);
    }
};
