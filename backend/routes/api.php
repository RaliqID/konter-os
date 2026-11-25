<?php

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::middleware(['auth:sanctum', 'tenant.resolve', 'tenant.context'])->group(function (): void {
        Route::get('/user', function (Request $request): array {
            $user = $request->user();

            return [
                'id' => $user?->getAttribute('id'),
                'tenant_id' => $request->attributes->get('tenant_id'),
                'name' => $user?->getAttribute('name'),
                'email' => $user?->getAttribute('email'),
            ];
        })->name('api.v1.user');
    });
});
