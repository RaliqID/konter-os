<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Financial tables where hard DELETE is prohibited (reversal-only per D-008 & permissions.md §E2).
     *
     * @var list<string>
     */
    private const NO_DELETE_TABLES = [
        'transactions',
        'transaction_items',
        'payments',
        'shift_closings',
        'expenses',
        'payable_payments',
        'receivable_payments',
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION assert_entry_balanced()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            DECLARE
                v_entry_id uuid;
                v_line_count bigint;
                v_total_debit numeric(19,2);
                v_total_credit numeric(19,2);
            BEGIN
                IF TG_TABLE_NAME = 'journal_entries' THEN
                    v_entry_id := NEW.id;
                ELSE
                    v_entry_id := COALESCE(NEW.entry_id, OLD.entry_id);
                END IF;

                SELECT
                    COUNT(*),
                    COALESCE(SUM(debit), 0),
                    COALESCE(SUM(credit), 0)
                INTO v_line_count, v_total_debit, v_total_credit
                FROM journal_lines
                WHERE entry_id = v_entry_id;

                IF v_line_count < 2 THEN
                    RAISE EXCEPTION 'Journal entry % must have at least 2 lines (found %)', v_entry_id, v_line_count
                        USING ERRCODE = '23514';
                END IF;

                IF v_total_debit <> v_total_credit THEN
                    RAISE EXCEPTION 'Journal entry % is unbalanced: debit=% credit=%', v_entry_id, v_total_debit, v_total_credit
                        USING ERRCODE = '23514';
                END IF;

                RETURN NULL;
            END;
            $$;

            CREATE CONSTRAINT TRIGGER trg_journal_lines_balanced
                AFTER INSERT OR UPDATE OR DELETE ON journal_lines
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW
                EXECUTE FUNCTION assert_entry_balanced();

            CREATE CONSTRAINT TRIGGER trg_journal_entries_balanced
                AFTER INSERT ON journal_entries
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW
                EXECUTE FUNCTION assert_entry_balanced();

            CREATE OR REPLACE FUNCTION assert_period_not_closed()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1
                    FROM period_closes pc
                    WHERE pc.tenant_id = NEW.tenant_id
                      AND NEW.entry_date BETWEEN pc.period_start AND pc.period_end
                ) THEN
                    RAISE EXCEPTION 'Cannot post journal entry on %: accounting period is closed', NEW.entry_date
                        USING ERRCODE = '23514';
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER trg_journal_entries_period_lock
                BEFORE INSERT ON journal_entries
                FOR EACH ROW
                EXECUTE FUNCTION assert_period_not_closed();

            CREATE OR REPLACE FUNCTION prevent_immutable_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'Table % is append-only; % is prohibited', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = '42501';
            END;
            $$;

            CREATE OR REPLACE FUNCTION prevent_financial_delete()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'Hard delete on % is prohibited; use reversal instead', TG_TABLE_NAME
                    USING ERRCODE = '42501';
            END;
            $$;
        SQL);

        foreach ($this->immutableTables() as $table) {
            DB::unprepared(<<<SQL
                CREATE TRIGGER "trg_{$table}_append_only"
                    BEFORE UPDATE OR DELETE ON "{$table}"
                    FOR EACH ROW
                    EXECUTE FUNCTION prevent_immutable_mutation();
            SQL);
        }

        foreach (self::NO_DELETE_TABLES as $table) {
            DB::unprepared(<<<SQL
                CREATE TRIGGER "trg_{$table}_no_delete"
                    BEFORE DELETE ON "{$table}"
                    FOR EACH ROW
                    EXECUTE FUNCTION prevent_financial_delete();
            SQL);
        }

        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'konter_app') THEN
                    REVOKE UPDATE, DELETE ON audit_logs FROM konter_app;
                    REVOKE UPDATE, DELETE ON journal_entries FROM konter_app;
                    REVOKE UPDATE, DELETE ON journal_lines FROM konter_app;
                    REVOKE UPDATE, DELETE ON stock_movements FROM konter_app;
                END IF;
            END
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'konter_app') THEN
                    GRANT UPDATE, DELETE ON audit_logs TO konter_app;
                    GRANT UPDATE, DELETE ON journal_entries TO konter_app;
                    GRANT UPDATE, DELETE ON journal_lines TO konter_app;
                    GRANT UPDATE, DELETE ON stock_movements TO konter_app;
                END IF;
            END
            $$;
        SQL);

        foreach (array_reverse(self::NO_DELETE_TABLES) as $table) {
            DB::unprepared(<<<SQL
                DROP TRIGGER IF EXISTS "trg_{$table}_no_delete" ON "{$table}";
            SQL);
        }

        foreach (array_reverse($this->immutableTables()) as $table) {
            DB::unprepared(<<<SQL
                DROP TRIGGER IF EXISTS "trg_{$table}_append_only" ON "{$table}";
            SQL);
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_journal_entries_period_lock ON journal_entries;
            DROP TRIGGER IF EXISTS trg_journal_entries_balanced ON journal_entries;
            DROP TRIGGER IF EXISTS trg_journal_lines_balanced ON journal_lines;
            DROP FUNCTION IF EXISTS prevent_financial_delete();
            DROP FUNCTION IF EXISTS prevent_immutable_mutation();
            DROP FUNCTION IF EXISTS assert_period_not_closed();
            DROP FUNCTION IF EXISTS assert_entry_balanced();
        SQL);
    }

    /**
     * @return list<string>
     */
    private function immutableTables(): array
    {
        $configured = config('tenancy.immutable_tables', []);
        if (! is_array($configured)) {
            throw new RuntimeException('config(tenancy.immutable_tables) must be an array.');
        }

        $tables = [];
        foreach ($configured as $table) {
            if (! is_string($table) || preg_match('/^[a-z_][a-z0-9_]*$/', $table) !== 1) {
                throw new RuntimeException('Invalid immutable table identifier in config/tenancy.php.');
            }
            $tables[] = $table;
        }

        return $tables;
    }
};
