<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Governance\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class SettingsController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        if (! $this->hasAnyRole($tenantId, $userId, ['owner', 'manager'])) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $migrator = DB::connection('pgsql_migrator');

        $tenant = $migrator->selectOne(
            'SELECT id, name, timezone, business_cutoff_time::text AS business_cutoff_time FROM tenants WHERE id = ?',
            [$tenantId],
        );

        $branches = $migrator->select(
            'SELECT id, code, name, is_active FROM branches WHERE tenant_id = ? ORDER BY code ASC',
            [$tenantId],
        );

        $userRows = $migrator->select(
            <<<'SQL'
                SELECT
                    u.id,
                    u.name,
                    u.email,
                    u.status,
                    COALESCE(string_agg(DISTINCT r.code, ','), '') AS role_codes
                FROM users u
                LEFT JOIN user_role_assignments ura
                    ON ura.user_id = u.id
                   AND ura.tenant_id = u.tenant_id
                LEFT JOIN roles r
                    ON r.id = ura.role_id
                WHERE u.tenant_id = ?
                GROUP BY u.id, u.name, u.email, u.status
                ORDER BY u.name ASC
            SQL,
            [$tenantId],
        );

        return response()->json([
            'data' => [
                'tenant' => $tenant === null ? null : [
                    'id' => (string) $tenant->id,
                    'name' => (string) $tenant->name,
                    'timezone' => (string) $tenant->timezone,
                    'business_cutoff_time' => (string) $tenant->business_cutoff_time,
                ],
                'branches' => array_map(static fn (object $b): array => [
                    'id' => (string) $b->id,
                    'code' => (string) $b->code,
                    'name' => (string) $b->name,
                    'is_active' => (bool) $b->is_active,
                ], $branches),
                'users' => array_map(static fn (object $u): array => [
                    'id' => (string) $u->id,
                    'name' => (string) $u->name,
                    'email' => (string) $u->email,
                    'status' => (string) $u->status,
                    'roles' => $u->role_codes === '' ? [] : explode(',', (string) $u->role_codes),
                ], $userRows),
            ],
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        if (! $this->hasAnyRole($tenantId, $userId, ['owner'])) {
            return response()->json(['message' => 'Hanya owner yang dapat mengubah profil toko.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'business_cutoff_time' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
        ]);

        $migrator = DB::connection('pgsql_migrator');
        $before = $migrator->selectOne(
            'SELECT name, business_cutoff_time::text AS business_cutoff_time FROM tenants WHERE id = ?',
            [$tenantId],
        );

        $cutoff = strlen((string) $validated['business_cutoff_time']) === 5
            ? $validated['business_cutoff_time'].':00'
            : (string) $validated['business_cutoff_time'];

        $migrator->table('tenants')
            ->where('id', $tenantId)
            ->update([
                'name' => trim((string) $validated['name']),
                'business_cutoff_time' => $cutoff,
                'updated_at' => now(),
            ]);

        $this->auditLogger->record(
            tenantId: $tenantId,
            action: 'tenant.profile.updated',
            resourceType: 'tenant',
            resourceId: $tenantId,
            before: $before === null ? null : [
                'name' => (string) $before->name,
                'business_cutoff_time' => (string) $before->business_cutoff_time,
            ],
            after: [
                'name' => trim((string) $validated['name']),
                'business_cutoff_time' => $cutoff,
            ],
            actorUserId: $userId,
        );

        return response()->json([
            'data' => [
                'id' => $tenantId,
                'name' => trim((string) $validated['name']),
                'business_cutoff_time' => $cutoff,
            ],
        ]);
    }

    public function createUser(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        if (! $this->hasAnyRole($tenantId, $userId, ['owner'])) {
            return response()->json(['message' => 'Hanya owner yang dapat menambah pengguna.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            // Unik per tenant, sesuai constraint users_tenant_id_email_key. Memakai
            // unique global akan menolak email sah yang dipakai di tenant lain.
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->where('tenant_id', $tenantId)],
            'password' => ['required', 'string', 'min:12', 'max:100'],
            'role_code' => ['required', 'string', Rule::in(['manager', 'kasir', 'staff'])],
        ]);

        $migrator = DB::connection('pgsql_migrator');
        // WAJIB difilter tenant_id: `roles` bersifat per-tenant, jadi lookup by code
        // saja bisa mengambil role milik tenant lain dan memberi permission yang salah.
        $role = $migrator->table('roles')
            ->where('tenant_id', $tenantId)
            ->where('code', (string) $validated['role_code'])
            ->first();

        if ($role === null) {
            return response()->json(['message' => 'Role tidak ditemukan.'], 422);
        }

        $defaultBranchId = (string) $migrator->table('branches')
            ->where('tenant_id', $tenantId)
            ->orderBy('created_at')
            ->value('id');

        $newUserId = (string) Str::uuid7();
        $email = strtolower(trim((string) $validated['email']));
        $name = trim((string) $validated['name']);

        $migrator->transaction(function () use ($migrator, $newUserId, $tenantId, $name, $email, $validated, $defaultBranchId, $role, $userId): void {
            $migrator->table('users')->insert([
                'id' => $newUserId,
                'tenant_id' => $tenantId,
                'name' => $name,
                'email' => $email,
                'password_hash' => Hash::make((string) $validated['password']),
                'status' => 'active',
                'default_branch_id' => $defaultBranchId !== '' ? $defaultBranchId : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $migrator->table('user_role_assignments')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'user_id' => $newUserId,
                'role_id' => (string) $role->id,
                'branch_id' => $defaultBranchId !== '' ? $defaultBranchId : null,
                'assigned_at' => now(),
            ]);

            $this->auditLogger->record(
                tenantId: $tenantId,
                action: 'user.created',
                resourceType: 'user',
                resourceId: $newUserId,
                after: [
                    'name' => $name,
                    'email' => $email,
                    'role_code' => (string) $validated['role_code'],
                ],
                branchId: $defaultBranchId !== '' ? $defaultBranchId : null,
                actorUserId: $userId,
            );
        });

        return response()->json([
            'data' => [
                'id' => $newUserId,
                'name' => $name,
                'email' => $email,
                'status' => 'active',
                'roles' => [(string) $validated['role_code']],
            ],
        ], 201);
    }

    /**
     * @param  list<string>  $roles
     */
    private function hasAnyRole(string $tenantId, string $userId, array $roles): bool
    {
        if ($userId === '') {
            return false;
        }

        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $row = DB::connection('pgsql_migrator')->selectOne(
            <<<SQL
                SELECT 1 AS ok
                FROM user_role_assignments ura
                INNER JOIN roles r
                    ON r.id = ura.role_id
                WHERE ura.tenant_id = ?
                  AND ura.user_id = ?
                  AND r.code IN ({$placeholders})
                LIMIT 1
            SQL,
            [$tenantId, $userId, ...$roles],
        );

        return $row !== null;
    }
}
