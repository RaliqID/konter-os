<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Governance\Services\AuditLogger;
use Database\Seeders\AccountSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Autentikasi SPA (Sanctum cookie mode, D-002 · 03-security-critique §6.1).
 *
 * Token tidak dikembalikan ke body: sesi hidup di cookie HttpOnly + CSRF cookie.
 * Hanya mode stateful (domain SPA terdaftar) yang dilayani di sini.
 */
final class AuthController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function register(Request $request): JsonResponse
    {
        if ($request->has('email') && is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower(trim((string) $request->input('email'))),
            ]);
        }

        $validated = $request->validate([
            'store_name' => ['required', 'string', 'min:2', 'max:120'],
            'branch_name' => ['nullable', 'string', 'max:80'],
            'owner_name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:100', 'confirmed'],
        ]);

        $storeName = trim((string) $validated['store_name']);
        $branchNameRaw = isset($validated['branch_name']) ? trim((string) $validated['branch_name']) : '';
        $branchName = $branchNameRaw !== '' ? $branchNameRaw : 'Toko Utama';
        $ownerName = trim((string) $validated['owner_name']);
        $email = strtolower(trim((string) $validated['email']));
        $password = (string) $validated['password'];

        $tenantId = (string) Str::uuid7();
        $branchId = (string) Str::uuid7();
        $userId = (string) Str::uuid7();

        $migrator = DB::connection('pgsql_migrator');
        $migrator->transaction(function () use (
            $migrator,
            $tenantId,
            $branchId,
            $userId,
            $storeName,
            $branchName,
            $ownerName,
            $email,
            $password,
        ): void {
            $now = now();

            $migrator->table('tenants')->insert([
                'id' => $tenantId,
                'name' => $storeName,
                'timezone' => 'Asia/Jakarta',
                'business_cutoff_time' => '23:59:59',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $migrator->table('branches')->insert([
                'id' => $branchId,
                'tenant_id' => $tenantId,
                'code' => 'MAIN',
                'name' => $branchName,
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $previousDefault = DB::getDefaultConnection();
            DB::setDefaultConnection('pgsql_migrator');

            try {
                (new AccountSeeder)->seedForTenant($tenantId);
                (new RoleSeeder)->seedForTenant($tenantId);

                $cashAccounts = [
                    ['code' => '1101', 'name' => 'Kas Laci (till)', 'kind' => 'till'],
                    ['code' => '1110', 'name' => 'Bank Utama', 'kind' => 'bank'],
                    ['code' => '1111', 'name' => 'E-Wallet / QRIS', 'kind' => 'ewallet'],
                ];

                foreach ($cashAccounts as $cashAccount) {
                    $accountId = $migrator->table('accounts')
                        ->where('tenant_id', $tenantId)
                        ->where('code', $cashAccount['code'])
                        ->value('id');

                    if (! is_string($accountId) || $accountId === '') {
                        throw new \RuntimeException('Akun kas default '.$cashAccount['code'].' tidak ditemukan.');
                    }

                    $migrator->table('cash_accounts')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'branch_id' => $branchId,
                        'account_id' => $accountId,
                        'name' => $cashAccount['name'],
                        'kind' => $cashAccount['kind'],
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $migrator->table('users')->insert([
                    'id' => $userId,
                    'tenant_id' => $tenantId,
                    'name' => $ownerName,
                    'email' => $email,
                    'password_hash' => Hash::make($password),
                    'status' => 'active',
                    'default_branch_id' => $branchId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $ownerRoleId = (string) $migrator->table('roles')
                    ->where('tenant_id', $tenantId)
                    ->where('code', 'owner')
                    ->value('id');

                if ($ownerRoleId === '') {
                    throw new \RuntimeException('Role owner tidak ditemukan.');
                }

                $migrator->table('user_role_assignments')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'role_id' => $ownerRoleId,
                    'branch_id' => null,
                    'assigned_at' => $now,
                ]);

                $this->auditLogger->record(
                    tenantId: $tenantId,
                    action: 'auth.register',
                    resourceType: 'tenant',
                    resourceId: $tenantId,
                    after: [
                        'store_name' => $storeName,
                        'owner_email' => $email,
                        'branch_id' => $branchId,
                    ],
                    branchId: $branchId,
                    actorUserId: $userId,
                );
            } finally {
                DB::setDefaultConnection($previousDefault);
            }
        });

        /** @var User $user */
        $user = User::query()->findOrFail($userId);
        $request->session()->regenerate();
        auth('web')->login($user);

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'tenant_id' => $user->tenant_id,
                'tenant_name' => $storeName,
                'roles' => ['owner'],
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        /** @var User|null $user */
        $user = User::query()
            ->where('email', $credentials['email'])
            ->first();

        if (! $user instanceof User || ! Hash::check($credentials['password'], (string) $user->password_hash)) {
            // Pesan seragam: jangan membocorkan email terdaftar atau tidak (user enumeration).
            throw ValidationException::withMessages([
                'email' => ['Kredensial tidak cocok.'],
            ]);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages([
                'email' => ['Akun tidak aktif. Hubungi pemilik toko.'],
            ]);
        }

        $request->session()->regenerate();
        auth('web')->login($user);

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'tenant_id' => $user->tenant_id,
                'tenant_name' => $this->resolveTenantName((string) $user->tenant_id),
                'roles' => $user->roleCodes(),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user('web');

        if (! $user instanceof User) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'tenant_id' => $user->tenant_id,
                'tenant_name' => $this->resolveTenantName((string) $user->tenant_id),
                'roles' => $user->roleCodes(),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        auth('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out.']);
    }

    private function resolveTenantName(string $tenantId): string
    {
        $name = DB::connection('pgsql_migrator')
            ->table('tenants')
            ->where('id', $tenantId)
            ->value('name');

        return is_string($name) && trim($name) !== '' ? $name : 'KONTER OS';
    }
}
