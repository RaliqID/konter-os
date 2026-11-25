<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->tenantTables() as $table) {
            DB::unprepared(<<<SQL
                ALTER TABLE "{$table}" ENABLE ROW LEVEL SECURITY;
                ALTER TABLE "{$table}" FORCE ROW LEVEL SECURITY;
                DROP POLICY IF EXISTS tenant_isolation ON "{$table}";
                CREATE POLICY tenant_isolation ON "{$table}"
                    USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)
                    WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid);
            SQL);
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tenantTables()) as $table) {
            DB::unprepared(<<<SQL
                DROP POLICY IF EXISTS tenant_isolation ON "{$table}";
                ALTER TABLE "{$table}" NO FORCE ROW LEVEL SECURITY;
                ALTER TABLE "{$table}" DISABLE ROW LEVEL SECURITY;
            SQL);
        }
    }

    /**
     * @return list<string>
     */
    private function tenantTables(): array
    {
        $configured = config('tenancy.tables', []);
        if (! is_array($configured)) {
            throw new RuntimeException('config(tenancy.tables) must be an array.');
        }

        $tables = [];
        foreach ($configured as $table) {
            if (! is_string($table) || preg_match('/^[a-z_][a-z0-9_]*$/', $table) !== 1) {
                throw new RuntimeException('Invalid tenant table identifier in config/tenancy.php.');
            }
            $tables[] = $table;
        }

        return $tables;
    }
};
