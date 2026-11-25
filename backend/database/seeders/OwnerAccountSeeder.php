<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Akun awal agar konter bisa mulai tanpa tinker (D-004 pilot butuh akun nyata).
 *
 * Password DIAMBIL dari environment (`KONTER_OWNER_PASSWORD`), tidak pernah hardcode.
 * Kalau variabel tidak diisi, seeder menolak jalan dan mencetak instruksi —
 * lebih baik gagal jelas daripada membuat akun dengan password default yang bisa ditebak.
 */
final class OwnerAccountSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) config('konter.owner.email', 'owner@konter.local');
        $password = (string) config('konter.owner.password', '');

        if ($password === '') {
            $this->command?->warn(
                'OwnerAccountSeeder dilewati: set KONTER_OWNER_EMAIL dan KONTER_OWNER_PASSWORD di environment (config/konter.php).',
            );

            return;
        }

        if (mb_strlen($password) < 12) {
            $this->command?->warn('OwnerAccountSeeder dilewati: KONTER_OWNER_PASSWORD minimal 12 karakter.');

            return;
        }

        $connection = DB::connection('pgsql_migrator');
        $tenantId = (string) TenantSeeder::DEFAULT_TENANT_ID;

        $branchId = (string) $connection->table('branches')
            ->where('tenant_id', $tenantId)
            ->value('id');

        if ($branchId === '') {
            $branchId = (string) Str::uuid7();
            $connection->table('branches')->insert([
                'id' => $branchId,
                'tenant_id' => $tenantId,
                'code' => 'MAIN',
                'name' => 'Toko Utama',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
            ]);
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing instanceof User) {
            $existing->forceFill(['password_hash' => Hash::make($password), 'status' => 'active'])->save();
            $userId = (string) $existing->id;
            $this->command?->info("Akun owner diperbarui: {$email}");
        } else {
            $userId = (string) Str::uuid7();
            $connection->table('users')->insert([
                'id' => $userId,
                'tenant_id' => $tenantId,
                'name' => 'Pemilik',
                'email' => $email,
                'password_hash' => Hash::make($password),
                'status' => 'active',
                'default_branch_id' => $branchId,
            ]);
            $this->command?->info("Akun owner dibuat: {$email}");
        }

        $ownerRoleId = (string) $connection->table('roles')
            ->where('tenant_id', $tenantId)
            ->where('code', 'owner')
            ->value('id');

        if ($ownerRoleId === '') {
            $this->command?->warn('Role owner tidak ditemukan. Jalankan RoleSeeder lebih dulu.');

            return;
        }

        $alreadyAssigned = $connection->table('user_role_assignments')
            ->where('user_id', $userId)
            ->where('role_id', $ownerRoleId)
            ->exists();

        if (! $alreadyAssigned) {
            $connection->table('user_role_assignments')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'role_id' => $ownerRoleId,
                'branch_id' => null,
                'assigned_at' => now(),
            ]);
            $this->command?->info('Role owner ditetapkan (lintas cabang).');
        }
    }
}
