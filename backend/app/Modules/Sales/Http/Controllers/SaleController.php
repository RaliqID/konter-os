<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Exceptions\SaleForbiddenException;
use App\Modules\Sales\Exceptions\SaleNotFoundException;
use App\Modules\Sales\Exceptions\SaleRejectedException;
use App\Modules\Sales\Http\Requests\CreateSaleRequest;
use App\Modules\Sales\Http\Requests\VoidSaleRequest;
use App\Modules\Sales\Services\SalesService;
use App\Modules\Sales\Services\VoidRefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SaleController extends Controller
{
    public function __construct(
        private readonly SalesService $salesService,
        private readonly VoidRefundService $voidRefundService,
    ) {}

    public function store(CreateSaleRequest $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $cashierId = (string) $request->user()?->getAuthIdentifier();
        $idempotencyKey = (string) $request->header('Idempotency-Key', '');

        if (mb_strlen($idempotencyKey) < 8 || mb_strlen($idempotencyKey) > 190) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Header Idempotency-Key wajib diisi (8-190 karakter).'],
            ]);
        }

        try {
            $sale = $this->salesService->createSale(
                payload: $request->validated(),
                tenantId: $tenantId,
                cashierId: $cashierId,
                idempotencyKey: $idempotencyKey,
            );
        } catch (SaleRejectedException $exception) {
            throw ValidationException::withMessages([
                $exception->field => [$exception->getMessage()],
            ]);
        }

        return response()->json(['data' => $sale], 201);
    }

    public function show(Request $request, string $sale): JsonResponse
    {
        if (! Str::isUuid($sale)) {
            return response()->json(['message' => 'Transaksi tidak ditemukan.'], 404);
        }

        $tenantId = (string) $request->attributes->get('tenant_id');

        $row = DB::connection(DB::getDefaultConnection())
            ->table('transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $sale)
            ->first();

        // 404 untuk lintas tenant: jangan mengonfirmasi keberadaan ID (03-security-critique §6).
        if ($row === null) {
            return response()->json(['message' => 'Transaksi tidak ditemukan.'], 404);
        }

        $items = DB::connection(DB::getDefaultConnection())
            ->table('transaction_items')
            ->where('transaction_id', $sale)
            ->get()
            ->map(static fn (object $item): array => [
                'product_id' => $item->product_id,
                'kind' => $item->kind,
                'qty' => $item->qty,
                'unit_price' => $item->unit_price,
                'line_discount' => $item->line_discount,
                'line_total' => $item->line_total,
            ])
            ->all();

        $payments = DB::connection(DB::getDefaultConnection())
            ->table('payments')
            ->where('transaction_id', $sale)
            ->get()
            ->map(static fn (object $payment): array => [
                'method' => $payment->method,
                'amount' => $payment->amount,
            ])
            ->all();

        return response()->json([
            'data' => [
                'id' => $row->id,
                'doc_no' => $row->doc_no,
                'business_date' => $row->business_date,
                'lifecycle' => $row->lifecycle,
                'payment_status' => $row->payment_status,
                'reversal_status' => $row->reversal_status,
                'reverses_transaction_id' => $row->reverses_transaction_id,
                'void_reason' => $row->void_reason,
                'subtotal' => $row->subtotal,
                'discount_total' => $row->discount_total,
                'rounding_adjustment' => $row->rounding_adjustment,
                'total' => $row->total,
                'items' => $items,
                'payments' => $payments,
            ],
        ]);
    }

    public function void(VoidSaleRequest $request, string $sale): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $actorUserId = (string) $request->user()?->getAuthIdentifier();
        $idempotencyKey = $request->header('Idempotency-Key');

        if (is_string($idempotencyKey) && $idempotencyKey !== '' && (mb_strlen($idempotencyKey) < 8 || mb_strlen($idempotencyKey) > 190)) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Header Idempotency-Key harus 8-190 karakter bila disertakan.'],
            ]);
        }

        try {
            $result = $this->voidRefundService->reverseSale(
                saleId: $sale,
                payload: $request->validated(),
                tenantId: $tenantId,
                actorUserId: $actorUserId,
                idempotencyKey: is_string($idempotencyKey) && $idempotencyKey !== '' ? $idempotencyKey : null,
            );
        } catch (SaleNotFoundException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        } catch (SaleForbiddenException $exception) {
            return response()->json(['message' => $exception->getMessage()], 403);
        } catch (SaleRejectedException $exception) {
            throw ValidationException::withMessages([
                $exception->field => [$exception->getMessage()],
            ]);
        }

        return response()->json(['data' => $result]);
    }
}
