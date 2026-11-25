<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tenants (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                name text NOT NULL,
                timezone text NOT NULL DEFAULT 'Asia/Jakarta',
                business_cutoff_time time NOT NULL DEFAULT '03:00:00',
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );

            CREATE TABLE branches (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                code text NOT NULL DEFAULT 'MAIN',
                name text NOT NULL,
                timezone text NOT NULL DEFAULT 'Asia/Jakarta',
                is_active boolean NOT NULL DEFAULT true,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, code)
            );
            CREATE INDEX idx_branches_tenant ON branches (tenant_id);

            CREATE TABLE users (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                name text NOT NULL,
                email text NOT NULL,
                email_verified_at timestamptz,
                password_hash text NOT NULL,
                pin_hash text,
                status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'disabled')),
                totp_secret_enc text,
                default_branch_id uuid REFERENCES branches(id) ON DELETE RESTRICT,
                remember_token varchar(100),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, email)
            );
            CREATE INDEX idx_users_tenant_status ON users (tenant_id, status);
            CREATE INDEX idx_users_default_branch ON users (tenant_id, default_branch_id);

            CREATE TABLE roles (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                code text NOT NULL,
                name text NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (tenant_id, code)
            );
            CREATE INDEX idx_roles_tenant ON roles (tenant_id);

            CREATE TABLE permissions (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                code text NOT NULL,
                category text NOT NULL,
                description text,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (code)
            );
            CREATE INDEX idx_permissions_category ON permissions (category);

            CREATE TABLE role_permissions (
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                role_id uuid NOT NULL REFERENCES roles(id) ON DELETE RESTRICT,
                permission_id uuid NOT NULL REFERENCES permissions(id) ON DELETE RESTRICT,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (role_id, permission_id)
            );
            CREATE INDEX idx_role_permissions_tenant_role ON role_permissions (tenant_id, role_id);
            CREATE INDEX idx_role_permissions_permission ON role_permissions (permission_id);

            CREATE TABLE user_role_assignments (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                user_id uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                role_id uuid NOT NULL REFERENCES roles(id) ON DELETE RESTRICT,
                branch_id uuid REFERENCES branches(id) ON DELETE RESTRICT,
                assigned_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (user_id, role_id, branch_id)
            );
            CREATE UNIQUE INDEX uq_user_role_global_branch
                ON user_role_assignments (user_id, role_id)
                WHERE branch_id IS NULL;
            CREATE INDEX idx_user_role_assignments_tenant_user ON user_role_assignments (tenant_id, user_id);
            CREATE INDEX idx_user_role_assignments_role ON user_role_assignments (tenant_id, role_id);
            CREATE INDEX idx_user_role_assignments_branch ON user_role_assignments (tenant_id, branch_id);

            CREATE TABLE approval_rules (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                action text NOT NULL,
                min_amount numeric(19,2) NOT NULL DEFAULT 0 CHECK (min_amount >= 0),
                max_amount numeric(19,2) CHECK (max_amount IS NULL OR max_amount >= min_amount),
                approver_role_id uuid NOT NULL REFERENCES roles(id) ON DELETE RESTRICT,
                requires_reason boolean NOT NULL DEFAULT true,
                requires_attachment boolean NOT NULL DEFAULT false,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_approval_rules_tenant_action ON approval_rules (tenant_id, action);
            CREATE INDEX idx_approval_rules_approver_role ON approval_rules (tenant_id, approver_role_id);

            CREATE TABLE approval_requests (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                requested_by uuid NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                action text NOT NULL,
                target_type text NOT NULL,
                target_id uuid NOT NULL,
                payload jsonb NOT NULL DEFAULT '{}'::jsonb,
                status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected', 'expired')),
                decided_by uuid REFERENCES users(id) ON DELETE RESTRICT,
                decided_at timestamptz,
                reason text,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT chk_approval_sod CHECK (decided_by <> requested_by)
            );
            CREATE INDEX idx_approval_requests_tenant_status ON approval_requests (tenant_id, status);
            CREATE INDEX idx_approval_requests_target ON approval_requests (tenant_id, target_type, target_id);
            CREATE INDEX idx_approval_requests_requested_by ON approval_requests (tenant_id, requested_by);

            CREATE TABLE customers (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
                name text NOT NULL,
                phone_enc text,
                phone_hash text,
                note text,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX idx_customers_tenant_name ON customers (tenant_id, name);
            CREATE INDEX idx_customers_tenant_phone_hash ON customers (tenant_id, phone_hash);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS customers;
            DROP TABLE IF EXISTS approval_requests;
            DROP TABLE IF EXISTS approval_rules;
            DROP TABLE IF EXISTS user_role_assignments;
            DROP TABLE IF EXISTS role_permissions;
            DROP TABLE IF EXISTS permissions;
            DROP TABLE IF EXISTS roles;
            DROP TABLE IF EXISTS users;
            DROP TABLE IF EXISTS branches;
            DROP TABLE IF EXISTS tenants;
        SQL);
    }
};
