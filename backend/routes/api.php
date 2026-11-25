<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Sales\Http\Controllers\SaleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    // Autentikasi SPA (cookie sesi + CSRF). Tanpa token di body (D-002).
    Route::middleware('web')->group(function (): void {
        Route::post('/auth/login', [AuthController::class, 'login'])
            ->middleware('throttle:login')
            ->name('api.v1.auth.login');
    });

    Route::middleware(['auth:sanctum', 'tenant.resolve', 'tenant.context'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])
            ->middleware('web')
            ->name('api.v1.auth.logout');

        Route::get('/user', function (Request $request): array {
            $user = $request->user();

            return [
                'id' => $user?->getAttribute('id'),
                'tenant_id' => $request->attributes->get('tenant_id'),
                'name' => $user?->getAttribute('name'),
                'email' => $user?->getAttribute('email'),
            ];
        })->name('api.v1.user');

        // Penjualan (G3-2). Idempotency dikunci di dalam transaksi service.
        Route::post('/sales', [SaleController::class, 'store'])
            ->middleware('throttle:60,1')
            ->name('api.v1.sales.store');

        Route::get('/sales/{sale}', [SaleController::class, 'show'])
            ->name('api.v1.sales.show');
    });
});
