<?php

namespace App\Modules\Digital\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Digital\Exceptions\DigitalForbiddenException;
use App\Modules\Digital\Exceptions\DigitalNotFoundException;
use App\Modules\Digital\Exceptions\DigitalRejectedException;
use App\Modules\Digital\Services\DigitalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DigitalController extends Controller
{
    public function __construct(private readonly DigitalService $digital) {}

    public function products(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider_id' => ['nullable', 'uuid'],
        ]);

        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();
        $providerId = isset($validated['provider_id']) ? (string) $validated['provider_id'] : null;

        $products = $this->digital->listProducts(
            tenantId: $tenantId,
            providerId: $providerId,
            includeCost: $this->canViewCost($tenantId, $userId),
        );

        return response()->json([
            'data' => $products,
            'meta' => ['count' => count($products)],
        ]);
    }

    public function purchase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'digital_product_id' => ['required', 'uuid'],
            'destination' => ['required', 'string', 'min:6', 'max:30'],
            'payment_method' => ['nullable', 'in:cash,qris,transfer,ewallet'],
            'amount_paid' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
            'customer_id' => ['nullable', 'uuid'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();
        $idempotencyKey = $request->header('Idempotency-Key');

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            if (mb_strlen($idempotencyKey) < 8 || mb_strlen($idempotencyKey) > 190) {
                throw ValidationException::withMessages([
                    'idempotency_key' => ['Header Idempotency-Key harus 8-190 karakter bila disertakan.'],
                ]);
            }

            $validated['idempotency_key'] = $idempotencyKey;
        }

        try {
            $result = $this->digital->purchase(
                tenantId: $tenantId,
                userId: $userId,
                payload: $validated,
            );
        } catch (DigitalRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        if (! $this->canViewCost($tenantId, $userId)) {
            unset($result['cost_price_snapshot']);
        }

        return response()->json(['data' => $result], 201);
    }

    public function callback(Request $request, string $digitalTransaction): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:success,failed'],
            'provider_ref' => ['nullable', 'string', 'max:120'],
            'failure_reason' => ['nullable', 'string', 'max:255'],
            'raw_callback' => ['nullable', 'array'],
        ]);

        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = $request->user()?->getAuthIdentifier();

        /** @var array<string, mixed> $rawCallback */
        $rawCallback = isset($validated['raw_callback']) && is_array($validated['raw_callback'])
            ? $validated['raw_callback']
            : $request->all();

        if (isset($validated['failure_reason']) && is_string($validated['failure_reason'])) {
            $rawCallback['failure_reason'] = $validated['failure_reason'];
        }

        try {
            $result = $this->digital->processCallback(
                tenantId: $tenantId,
                digitalTransactionId: $digitalTransaction,
                status: (string) $validated['status'],
                providerRef: isset($validated['provider_ref']) ? (string) $validated['provider_ref'] : null,
                rawCallback: $rawCallback,
                actorUserId: $userId !== null ? (string) $userId : null,
            );
        } catch (DigitalNotFoundException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        } catch (DigitalRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $result]);
    }

    public function manualSettle(Request $request, string $digitalTransaction): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:success,failed'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'provider_ref' => ['nullable', 'string', 'max:120'],
        ]);

        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        try {
            $result = $this->digital->manualSettle(
                tenantId: $tenantId,
                userId: $userId,
                digitalTransactionId: $digitalTransaction,
                status: (string) $validated['status'],
                reason: (string) $validated['reason'],
                providerRef: isset($validated['provider_ref']) ? (string) $validated['provider_ref'] : null,
            );
        } catch (DigitalForbiddenException $exception) {
            return response()->json(['message' => $exception->getMessage()], 403);
        } catch (DigitalNotFoundException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        } catch (DigitalRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $result]);
    }

    private function canViewCost(string $tenantId, string $userId): bool
    {
        if ($userId === '') {
            return false;
        }

        $db = DB::connection(DB::getDefaultConnection());

        $hasOwnerRole = $db->table('user_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->where('r.code', 'owner')
            ->exists();

        if ($hasOwnerRole) {
            return true;
        }

        return $db->table('user_role_assignments as a')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'a.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.user_id', $userId)
            ->where('p.code', 'product.cost_price.view')
            ->exists();
    }
}
