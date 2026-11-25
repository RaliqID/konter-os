<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TenantSeeder extends Seeder
{
    public const DEFAULT_TENANT_ID = '01900000-0000-7000-8000-000000000001';

    public const DEFAULT_BRANCH_ID = '01900000-0000-7000-8000-000000000002';

    public function run(): void
    {
        $now = now();

        DB::table('tenants')->upsert(
            [[
                'id' => self::DEFAULT_TENANT_ID,
                'name' => 'Konter Pilot',
                'timezone' => 'Asia/Jakarta',
                'business_cutoff_time' => '03:00:00',
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['id'],
            ['name', 'timezone', 'business_cutoff_time', 'updated_at'],
        );

        DB::table('branches')->upsert(
            [[
                'id' => self::DEFAULT_BRANCH_ID,
                'tenant_id' => self::DEFAULT_TENANT_ID,
                'code' => 'MAIN',
                'name' => 'Cabang Utama',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['tenant_id', 'code'],
            ['name', 'timezone', 'is_active', 'updated_at'],
        );
    }
}
