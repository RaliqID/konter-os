<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Exceptions\ShiftRejectedException;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shiftService) {}

    public function current(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        $db = DB::connection(DB::getDefaultConnection());

        $shift = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('opened_by', $userId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        if ($shift === null) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => [
                'id' => $shift->id,
                'branch_id' => $shift->branch_id,
                'cash_account_id' => $shift->cash_account_id,
                'opening_float' => $shift->opening_float,
                'business_date' => $shift->business_date,
                'status' => $shift->status,
                'expected_cash' => $this->shiftService->expectedCash(
                    $tenantId,
                    (string) $shift->id,
                    (string) $shift->opening_float,
                ),
            ],
        ]);
    }

    public function open(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'opening_float' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'branch_id' => ['nullable', 'uuid'],
            'cash_account_id' => ['nullable', 'uuid'],
        ]);

        try {
            $shift = $this->shiftService->openShift(
                tenantId: (string) $request->attributes->get('tenant_id'),
                userId: (string) $request->user()?->getAuthIdentifier(),
                openingFloat: (string) $validated['opening_float'],
                branchId: $validated['branch_id'] ?? null,
                cashAccountId: $validated['cash_account_id'] ?? null,
            );
        } catch (ShiftRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $shift], 201);
    }

    public function close(Request $request, string $shift): JsonResponse
    {
        $validated = $request->validate([
            'cash_counted' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'variance_reason' => ['nullable', 'string', 'max:255'],
            'approver_user_id' => ['nullable', 'uuid'],
        ]);

        try {
            $result = $this->shiftService->closeShift(
                tenantId: (string) $request->attributes->get('tenant_id'),
                userId: (string) $request->user()?->getAuthIdentifier(),
                shiftId: $shift,
                cashCounted: (string) $validated['cash_counted'],
                varianceReason: $validated['variance_reason'] ?? null,
                approverUserId: $validated['approver_user_id'] ?? null,
            );
        } catch (ShiftRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $result]);
    }
}
