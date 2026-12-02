<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Governance\Services\AuditLogger;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CustomerController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();
        $canViewPii = $this->canViewPii($tenantId, $userId);
        $search = isset($validated['search'])
            ? (string) $validated['search']
            : (isset($validated['q']) ? (string) $validated['q'] : null);

        $query = DB::connection(DB::getDefaultConnection())
            ->table('customers')
            ->select(['id', 'name', 'phone_enc'])
            ->where('tenant_id', $tenantId);

        if ($search !== null && trim($search) !== '') {
            $escaped = addcslashes(trim($search), '%_\\');
            $query->where('name', 'ilike', '%'.$escaped.'%');
        }

        $rows = $query
            ->orderBy('name')
            ->limit(200)
            ->get();

        $data = [];
        foreach ($rows as $row) {
            $data[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'phone' => $this->resolvePhone($row->phone_enc, $canViewPii),
            ];
        }

        return response()->json([
            'data' => $data,
            'meta' => ['count' => count($data)],
        ]);
    }

    public function show(Request $request, string $customer): JsonResponse
    {
        if (! Str::isUuid($customer)) {
            return response()->json(['message' => 'Pelanggan tidak ditemukan.'], 404);
        }

        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();
        $canViewPii = $this->canViewPii($tenantId, $userId);

        $row = DB::connection(DB::getDefaultConnection())
            ->table('customers')
            ->select(['id', 'name', 'phone_enc', 'note'])
            ->where('tenant_id', $tenantId)
            ->where('id', $customer)
            ->first();

        if ($row === null) {
            return response()->json(['message' => 'Pelanggan tidak ditemukan.'], 404);
        }

        return response()->json([
            'data' => [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'phone' => $this->resolvePhone($row->phone_enc, $canViewPii),
                'note' => $row->note !== null ? (string) $row->note : null,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        if (! $this->canCreateCustomer($tenantId, $userId)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'min:6', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $name = trim((string) $validated['name']);
        $phone = isset($validated['phone']) && trim((string) $validated['phone']) !== ''
            ? trim((string) $validated['phone'])
            : null;
        $note = isset($validated['note']) && trim((string) $validated['note']) !== ''
            ? trim((string) $validated['note'])
            : null;

        $phoneEnc = $phone !== null ? Crypt::encryptString($phone) : null;
        $phoneDigits = $phone !== null ? (string) preg_replace('/\D+/', '', $phone) : '';
        $phoneHash = $phoneDigits !== '' ? hash('sha256', $phoneDigits) : null;

        $customerId = (string) Str::uuid7();
        $now = now();

        DB::connection(DB::getDefaultConnection())
            ->table('customers')
            ->insert([
                'id' => $customerId,
                'tenant_id' => $tenantId,
                'name' => $name,
                'phone_enc' => $phoneEnc,
                'phone_hash' => $phoneHash,
                'note' => $note,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        $this->auditLogger->record(
            tenantId: $tenantId,
            action: 'customer.create',
            resourceType: 'customer',
            resourceId: $customerId,
            after: [
                'name' => $name,
                'has_phone' => $phone !== null,
            ],
            actorUserId: $userId,
        );

        return response()->json([
            'data' => [
                'id' => $customerId,
                'name' => $name,
                'phone' => $phone,
                'note' => $note,
            ],
        ], 201);
    }

    private function canCreateCustomer(string $tenantId, string $userId): bool
    {
        if ($userId === '') {
            return false;
        }

        $db = DB::connection(DB::getDefaultConnection());

        $hasRole = $db->table('user_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->whereIn('r.code', ['owner', 'manager', 'kasir'])
            ->exists();

        if ($hasRole) {
            return true;
        }

        return $db->table('user_role_assignments as a')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'a.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->whereIn('p.code', ['customer.view', 'sale.create'])
            ->exists();
    }

    private function resolvePhone(mixed $phoneEnc, bool $canViewPii): ?string
    {
        if (! $canViewPii || $phoneEnc === null) {
            return null;
        }

        $raw = (string) $phoneEnc;

        try {
            return Crypt::decryptString($raw);
        } catch (DecryptException) {
            return $raw;
        }
    }

    private function canViewPii(string $tenantId, string $userId): bool
    {
        if ($userId === '') {
            return false;
        }

        $db = DB::connection(DB::getDefaultConnection());

        $hasRole = $db->table('user_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->whereIn('r.code', ['owner', 'manager'])
            ->exists();

        if ($hasRole) {
            return true;
        }

        return $db->table('user_role_assignments as a')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'a.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->where('p.code', 'customer.pii.view')
            ->exists();
    }
}
