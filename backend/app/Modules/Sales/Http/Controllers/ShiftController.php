<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Exceptions\ShiftRejectedException;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shiftService) {}

    public function current(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();

        $db = DB::connection(DB::getDefaultConnection());

        // Deterministik: jangan menebak laci. Urutan resolusi:
        //  1. Shift 'open' milik user sendiri (laci mana pun).
        //  2. Cabang default punya TEPAT SATU laci aktif -> shift 'open' pada laci itu.
        //  3. Di cabang default hanya ada TEPAT SATU shift 'open' di antara laci aktif.
        //  4. Selain itu -> null.
        $shift = $db->table('cash_shifts')
            ->where('tenant_id', $tenantId)
            ->where('opened_by', $userId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        if ($shift === null) {
            $defaultBranchId = (string) $db->table('users')
                ->where('tenant_id', $tenantId)
                ->where('id', $userId)
                ->value('default_branch_id');

            if ($defaultBranchId !== '') {
                $activeTillIds = $db->table('cash_accounts')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $defaultBranchId)
                    ->where('kind', 'till')
                    ->where('is_active', true)
                    ->pluck('id')
                    ->all();

                if (count($activeTillIds) === 1) {
                    $shift = $db->table('cash_shifts')
                        ->where('tenant_id', $tenantId)
                        ->where('cash_account_id', $activeTillIds[0])
                        ->where('status', 'open')
                        ->orderByDesc('opened_at')
                        ->first();
                }

                if ($shift === null && $activeTillIds !== []) {
                    $openShifts = $db->table('cash_shifts')
                        ->where('tenant_id', $tenantId)
                        ->where('branch_id', $defaultBranchId)
                        ->whereIn('cash_account_id', $activeTillIds)
                        ->where('status', 'open')
                        ->orderByDesc('opened_at')
                        ->limit(2)
                        ->get();

                    if ($openShifts->count() === 1) {
                        $shift = $openShifts->first();
                    }
                }
            }
        }

        if ($shift === null) {
            return response()->json(['data' => null]);
        }

        $openedBy = $db->table('users')->where('id', $shift->opened_by)->first(['id', 'name']);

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
                'opened_by' => [
                    'id' => (string) ($openedBy->id ?? $shift->opened_by),
                    'name' => (string) ($openedBy->name ?? ''),
                ],
                'is_mine' => (string) $shift->opened_by === $userId,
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
            return $this->rejected($exception);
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
            return $this->rejected($exception);
        }

        return response()->json(['data' => $result]);
    }

    /**
     * Aturan bisnis shift yang ditolak = 409 (konflik keadaan), bukan 422 validasi.
     */
    private function rejected(ShiftRejectedException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'field' => $exception->field,
        ], 409);
    }
}
