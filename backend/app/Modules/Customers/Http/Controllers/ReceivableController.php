<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Services\ReceivableForbiddenException;
use App\Modules\Customers\Services\ReceivableNotFoundException;
use App\Modules\Customers\Services\ReceivableRejectedException;
use App\Modules\Customers\Services\ReceivableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ReceivableController extends Controller
{
    public function __construct(private readonly ReceivableService $receivables) {}

    public function index(Request $request): JsonResponse
    {
        $rows = $this->receivables->openReceivables((string) $request->attributes->get('tenant_id'));

        return response()->json([
            'data' => $rows,
            'meta' => ['count' => count($rows)],
        ]);
    }

    public function show(Request $request, string $receivable): JsonResponse
    {
        try {
            $detail = $this->receivables->find(
                tenantId: (string) $request->attributes->get('tenant_id'),
                receivableId: $receivable,
            );
        } catch (ReceivableNotFoundException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        }

        return response()->json(['data' => $detail]);
    }

    public function pay(Request $request, string $receivable): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'method' => ['required', 'in:cash,qris,transfer,ewallet'],
            'cash_account_id' => ['nullable', 'uuid'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $result = $this->receivables->pay(
                tenantId: (string) $request->attributes->get('tenant_id'),
                userId: (string) $request->user()?->getAuthIdentifier(),
                receivableId: $receivable,
                amount: (string) $validated['amount'],
                method: (string) $validated['method'],
                cashAccountId: $validated['cash_account_id'] ?? null,
                reference: $validated['reference'] ?? null,
            );
        } catch (ReceivableNotFoundException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        } catch (ReceivableRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $result]);
    }

    public function writeOff(Request $request, string $receivable): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        try {
            $result = $this->receivables->writeOff(
                tenantId: (string) $request->attributes->get('tenant_id'),
                userId: (string) $request->user()?->getAuthIdentifier(),
                receivableId: $receivable,
                reason: (string) $validated['reason'],
            );
        } catch (ReceivableForbiddenException $exception) {
            return response()->json(['message' => $exception->getMessage()], 403);
        } catch (ReceivableNotFoundException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        } catch (ReceivableRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $result]);
    }
}
