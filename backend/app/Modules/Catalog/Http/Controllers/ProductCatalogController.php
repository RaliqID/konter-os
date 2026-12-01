<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Exceptions\CatalogForbiddenException;
use App\Modules\Catalog\Exceptions\CatalogRejectedException;
use App\Modules\Catalog\Services\CatalogImportService;
use App\Modules\Catalog\Services\OpeningBalanceService;
use App\Modules\Catalog\Services\SpreadsheetReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProductCatalogController extends Controller
{
    public function __construct(
        private readonly CatalogImportService $catalogImport,
        private readonly OpeningBalanceService $openingBalance,
        private readonly SpreadsheetReader $spreadsheetReader,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'uuid'],
        ]);

        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();
        $canViewCost = $this->canViewCost($tenantId, $userId);
        $search = isset($validated['search'])
            ? (string) $validated['search']
            : (isset($validated['q']) ? (string) $validated['q'] : null);

        $products = $this->catalogImport->listProducts(
            tenantId: $tenantId,
            branchId: isset($validated['branch_id']) ? (string) $validated['branch_id'] : null,
            search: $search,
            categoryId: isset($validated['category_id']) ? (string) $validated['category_id'] : null,
            includeCost: $canViewCost,
        );

        return response()->json([
            'data' => $products,
            'meta' => [
                'count' => count($products),
                'can_view_cost' => $canViewCost,
            ],
        ]);
    }

    public function template(Request $request): Response|JsonResponse
    {
        $columns = [
            'sku',
            'barcode',
            'name',
            'category',
            'kind',
            'track_serial',
            'sell_price',
            'cost_price',
            'opening_qty',
        ];

        $sampleRows = [
            [
                'sku' => 'ACC-CASE-01',
                'barcode' => '8991234560001',
                'name' => 'Softcase Clear iPhone 15',
                'category' => 'Aksesoris',
                'kind' => 'goods',
                'track_serial' => 'false',
                'sell_price' => '35000.00',
                'cost_price' => '12000.0000',
                'opening_qty' => '10.000',
            ],
            [
                'sku' => 'SRV-LCD-01',
                'barcode' => '',
                'name' => 'Jasa Ganti LCD Standar',
                'category' => 'Servis',
                'kind' => 'service',
                'track_serial' => 'false',
                'sell_price' => '150000.00',
                'cost_price' => '0.0000',
                'opening_qty' => '0.000',
            ],
        ];

        if ($request->query('format') === 'csv') {
            $stream = fopen('php://temp', 'r+b');
            if ($stream === false) {
                return response()->json(['message' => 'Gagal membuat template CSV.'], 500);
            }

            try {
                fputcsv($stream, $columns, ',', '"', '\\');
                foreach ($sampleRows as $row) {
                    fputcsv($stream, array_values($row), ',', '"', '\\');
                }
                rewind($stream);
                $csv = stream_get_contents($stream);
            } finally {
                fclose($stream);
            }

            return response($csv === false ? '' : $csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="catalog-import-template.csv"',
            ]);
        }

        return response()->json([
            'data' => [
                'columns' => $columns,
                'modes' => ['upsert', 'cost_only'],
                'sample' => $sampleRows,
            ],
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'in:upsert,cost_only'],
            'file' => ['nullable', 'file', 'mimes:csv,txt,xlsx'],
            'rows' => ['nullable', 'array'],
        ]);

        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()?->getAuthIdentifier();
        $mode = isset($validated['mode']) ? (string) $validated['mode'] : 'upsert';

        try {
            $uploadedFile = $request->file('file');

            if ($uploadedFile !== null) {
                $rows = $this->spreadsheetReader->read(
                    $uploadedFile->getRealPath(),
                    $uploadedFile->getClientOriginalExtension(),
                );
            } elseif (isset($validated['rows']) && is_array($validated['rows'])) {
                /** @var list<array<string, mixed>> $rows */
                $rows = array_values($validated['rows']);
            } else {
                throw ValidationException::withMessages([
                    'file' => ['Sertakan file .csv/.xlsx atau array rows JSON.'],
                ]);
            }

            $result = $this->catalogImport->importRows(
                tenantId: $tenantId,
                userId: $userId,
                rows: $rows,
                mode: $mode,
            );
        } catch (CatalogForbiddenException $exception) {
            return response()->json(['message' => $exception->getMessage()], 403);
        } catch (CatalogRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $result], 200);
    }

    public function openingBalance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_date' => ['required', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'uuid'],
            'cash_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'receivables_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'owner_equity_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['required_with:items', 'uuid'],
            'items.*.qty' => ['required_with:items', 'numeric', 'gt:0', 'decimal:0,3'],
            'items.*.unit_cost' => ['required_with:items', 'numeric', 'min:0', 'decimal:0,4'],
            'note' => ['nullable', 'string', 'max:500'],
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
            $result = $this->openingBalance->post(
                tenantId: $tenantId,
                userId: $userId,
                payload: $validated,
            );
        } catch (CatalogForbiddenException $exception) {
            return response()->json(['message' => $exception->getMessage()], 403);
        } catch (CatalogRejectedException $exception) {
            throw ValidationException::withMessages([$exception->field => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $result], 201);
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
