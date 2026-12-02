<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Modules\Catalog\Http\Controllers\ProductCatalogController;
use App\Modules\Customers\Http\Controllers\CustomerController;
use App\Modules\Customers\Http\Controllers\ReceivableController;
use App\Modules\Digital\Http\Controllers\DigitalController;
use App\Modules\Finance\Http\Controllers\DashboardController;
use App\Modules\Finance\Http\Controllers\FinanceController;
use App\Modules\Finance\Http\Controllers\ReportController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\SettingsController;
use App\Modules\Sales\Http\Controllers\SaleController;
use App\Modules\Sales\Http\Controllers\ShiftController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    // Autentikasi SPA (cookie sesi + CSRF). Tanpa token di body (D-002).
    Route::middleware('web')->group(function (): void {
        Route::post('/auth/register', [AuthController::class, 'register'])
            ->middleware('throttle:login')
            ->name('api.v1.auth.register');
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
        Route::get('/sales', [SaleController::class, 'index'])
            ->name('api.v1.sales.index');

        Route::post('/sales', [SaleController::class, 'store'])
            ->middleware('throttle:60,1')
            ->name('api.v1.sales.store');

        Route::get('/sales/{sale}', [SaleController::class, 'show'])
            ->name('api.v1.sales.show');

        Route::post('/sales/{sale}/void', [SaleController::class, 'void'])
            ->middleware('throttle:60,1')
            ->name('api.v1.sales.void');

        // Shift kasir (G3-3). Tanpa shift terbuka, penjualan ditolak.
        Route::get('/shifts/current', [ShiftController::class, 'current'])->name('api.v1.shifts.current');
        Route::post('/shifts', [ShiftController::class, 'open'])->name('api.v1.shifts.open');
        Route::post('/shifts/{shift}/close', [ShiftController::class, 'close'])->name('api.v1.shifts.close');

        // Pelanggan & Piutang pelanggan (G3-4). Pelunasan & write-off berjejak jurnal double-entry + audit.
        Route::get('/customers', [CustomerController::class, 'index'])->name('api.v1.customers.index');
        Route::post('/customers', [CustomerController::class, 'store'])->name('api.v1.customers.store');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('api.v1.customers.show');

        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('api.v1.dashboard.summary');

        Route::get('/receivables', [ReceivableController::class, 'index'])->name('api.v1.receivables.index');
        Route::get('/receivables/{receivable}', [ReceivableController::class, 'show'])->name('api.v1.receivables.show');
        Route::post('/receivables/{receivable}/pay', [ReceivableController::class, 'pay'])->name('api.v1.receivables.pay');
        Route::post('/receivables/{receivable}/write-off', [ReceivableController::class, 'writeOff'])->name('api.v1.receivables.write-off');

        // Produk Digital (G3-6). Master harga, pembelian pending, callback provider & manual settle.
        Route::get('/digital/products', [DigitalController::class, 'products'])->name('api.v1.digital.products');
        Route::post('/digital/purchase', [DigitalController::class, 'purchase'])
            ->middleware('throttle:60,1')
            ->name('api.v1.digital.purchase');
        Route::post('/digital/transactions/{digitalTransaction}/callback', [DigitalController::class, 'callback'])
            ->name('api.v1.digital.callback');
        Route::post('/digital/transactions/{digitalTransaction}/settle', [DigitalController::class, 'manualSettle'])
            ->name('api.v1.digital.settle');

        // Katalog Produk, Import CSV/XLSX & Saldo Awal (G3-8).
        Route::get('/products', [ProductCatalogController::class, 'index'])->name('api.v1.products.index');
        Route::get('/products/import/template', [ProductCatalogController::class, 'template'])->name('api.v1.products.import.template');
        Route::post('/products/import', [ProductCatalogController::class, 'import'])
            ->middleware('throttle:30,1')
            ->name('api.v1.products.import');
        Route::post('/products/opening-balance', [ProductCatalogController::class, 'openingBalance'])
            ->middleware('throttle:30,1')
            ->name('api.v1.products.opening-balance');

        // Keuangan, Laporan Harian & Pengaturan (G3-9).
        Route::get('/finance/accounts', [FinanceController::class, 'accounts'])->name('api.v1.finance.accounts');
        Route::get('/finance/journals', [FinanceController::class, 'journals'])->name('api.v1.finance.journals');
        Route::post('/finance/expenses', [FinanceController::class, 'createExpense'])
            ->middleware('throttle:60,1')
            ->name('api.v1.finance.expenses.create');

        Route::get('/reports/daily', [ReportController::class, 'daily'])->name('api.v1.reports.daily');

        Route::get('/settings', [SettingsController::class, 'index'])->name('api.v1.settings.index');
        Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('api.v1.settings.profile.update');
        Route::post('/settings/users', [SettingsController::class, 'createUser'])
            ->middleware('throttle:30,1')
            ->name('api.v1.settings.users.create');
    });
});
