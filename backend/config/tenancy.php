<?php

return [
    'runtime_connection' => env('DB_RUNTIME_CONNECTION', 'pgsql_app'),

    /*
    |--------------------------------------------------------------------------
    | Authoritative Tenant-Scoped Tables (D-007 & database-design.md §B, §F)
    |--------------------------------------------------------------------------
    | Every table below carries a `tenant_id` column and receives ENABLE + FORCE
    | ROW LEVEL SECURITY with fail-closed policy on `app.tenant_id`.
    */
    'tables' => [
        // Identity & Governance
        'branches',
        'users',
        'roles',
        'role_permissions',
        'user_role_assignments',
        'approval_rules',
        'approval_requests',
        'settings',
        'customers',
        'consent_records',
        'dsr_requests',

        // Catalog & Inventory
        'categories',
        'products',
        'suppliers',
        'stock_lots',
        'stock_movements',
        'product_stock',

        // Purchasing
        'purchases',
        'purchase_items',
        'purchase_receipts',
        'purchase_receipt_items',

        // Shift & EOD
        'cash_shifts',
        'shift_closings',
        'period_closes',

        // Sales & Digital
        'providers',
        'digital_products',
        'transactions',
        'digital_transactions',
        'transaction_items',
        'payments',
        'webhook_events',

        // Finance / Ledger
        'accounts',
        'cash_accounts',
        'account_balances',
        'journal_entries',
        'journal_lines',
        'expenses',
        'payables',
        'payable_payments',
        'receivables',
        'receivable_payments',

        // Infrastructure
        'idempotency_keys',
        'outbox_events',
        'audit_logs',
        'document_counters',
    ],

    /*
    |--------------------------------------------------------------------------
    | Append-Only Immutable Tables (D-008 & permissions.md §E2)
    |--------------------------------------------------------------------------
    */
    'immutable_tables' => [
        'audit_logs',
        'journal_entries',
        'journal_lines',
        'stock_movements',
    ],
];
