<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BillingPackageMapController;
use App\Http\Controllers\Admin\BillingRoutingRuleController;
use App\Http\Controllers\Admin\BillingTenantController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HistoryController;
use App\Http\Controllers\Admin\OdpController;
use App\Http\Controllers\Admin\OntReplacementController;
use App\Http\Controllers\Admin\OrderPhotoController;
use App\Http\Controllers\Admin\PaketController;
use App\Http\Controllers\Admin\RouterController;
use App\Http\Controllers\Admin\SaleController;
use App\Http\Controllers\Admin\SlotMonitorController;
use App\Http\Controllers\Admin\SyncCenterController;
use App\Http\Controllers\Admin\TelegramGroupController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PsbOrderController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route(Auth::user()->homeRoute())
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::middleware('psb.form')->group(function (): void {
        Route::get('/psb/create', [PsbOrderController::class, 'create'])->name('psb.create');
        Route::post('/psb/scan-ktp', [PsbOrderController::class, 'scanKtp'])
            ->middleware('throttle:20,1')
            ->name('psb.scan-ktp');
        Route::post('/psb/scan-ont', [PsbOrderController::class, 'scanOnt'])
            ->middleware('throttle:20,1')
            ->name('psb.scan-ont');
        Route::post('/psb', [PsbOrderController::class, 'store'])
            ->middleware('throttle:psb-submit')
            ->name('psb.store');
    });

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('panel')
        ->group(function (): void {
            Route::get('/', fn () => redirect()->route('admin.dashboard'));
            Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
            Route::get('/riwayat', [HistoryController::class, 'index'])->name('riwayat.index');
            Route::get('/riwayat/export', [HistoryController::class, 'export'])->name('riwayat.export');
            Route::get('/orders/{order}/photos/{field}', OrderPhotoController::class)
                ->name('orders.photo');
            Route::post('/orders/{order}/retry', [DashboardController::class, 'retryProvisioning'])
                ->name('orders.retry');
            Route::post('/orders/{order}/retry-billing', [DashboardController::class, 'retryBilling'])
                ->name('orders.retry-billing');
            Route::post('/orders/{order}/retry-gsheet', [DashboardController::class, 'retryGoogleSheet'])
                ->name('orders.retry-gsheet');
            Route::post('/orders/{order}/replace-ont', OntReplacementController::class)
                ->name('orders.replace-ont');
            Route::post('/slots/sync', [DashboardController::class, 'syncSlots'])
                ->name('slots.sync');

            Route::get('/slots', [SlotMonitorController::class, 'index'])->name('slots.index');

            Route::get('/sync', [SyncCenterController::class, 'index'])->name('sync.index');
            Route::post('/sync/all', [SyncCenterController::class, 'syncAll'])->name('sync.all');
            Route::post('/sync/mikrotik', [SyncCenterController::class, 'syncMikrotik'])->name('sync.mikrotik');
            Route::post('/sync/billing', [SyncCenterController::class, 'syncBilling'])->name('sync.billing');
            Route::post('/sync/gsheets', [SyncCenterController::class, 'syncGoogleSheets'])->name('sync.gsheets');
            Route::post('/sync/gsheets-rekap', [SyncCenterController::class, 'rebuildGoogleSheetsRekap'])->name('sync.gsheets-rekap');
            Route::post('/sync/failed-jobs', [SyncCenterController::class, 'retryFailedJobs'])->name('sync.failed-jobs');

            Route::middleware('throttle:12,1,connection-tests')->group(function (): void {
                Route::post('/routers/{router}/test-connection', [RouterController::class, 'testConnection'])
                    ->name('routers.test-connection');
                Route::post('/telegram-groups/test-connection', [TelegramGroupController::class, 'testConnection'])
                    ->name('telegram-groups.test-connection');
                Route::post('/billing-tenants/test-all', [BillingTenantController::class, 'testAllConnections'])
                    ->name('billing-tenants.test-all');
                Route::post('/billing-tenants/{billing_tenant}/test-connection', [BillingTenantController::class, 'testConnection'])
                    ->name('billing-tenants.test-connection');
                Route::post('/odps/test-gsheet', [OdpController::class, 'testGoogleSheets'])
                    ->name('odps.test-gsheet');
            });

            Route::post('/billing-tenants/import', [BillingTenantController::class, 'importCsv'])
                ->name('billing-tenants.import');
            Route::resource('billing-tenants', BillingTenantController::class)->only(['index', 'store', 'update', 'destroy']);

            Route::post('/billing-rules/import', [BillingRoutingRuleController::class, 'importCsv'])
                ->name('billing-rules.import');
            Route::resource('billing-rules', BillingRoutingRuleController::class)->only(['index', 'store', 'update', 'destroy']);

            Route::get('/billing-packages', [BillingPackageMapController::class, 'index'])->name('billing-packages.index');
            Route::put('/billing-packages', [BillingPackageMapController::class, 'update'])->name('billing-packages.update');

            Route::resource('routers', RouterController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::resource('sales', SaleController::class)->only(['index', 'store', 'update', 'destroy']);

            Route::patch('/odps/{odp}/toggle-upgrade', [OdpController::class, 'toggleUpgrade'])
                ->name('odps.toggle-upgrade');
            Route::resource('odps', OdpController::class)->only(['index', 'store', 'update', 'destroy']);

            Route::resource('pakets', PaketController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::resource('telegram-groups', TelegramGroupController::class)->only(['index', 'store', 'update', 'destroy']);

            // Admin NOC only; Admin PSB is rejected here.
            Route::middleware('admin')->group(function (): void {
                Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
                Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
                Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
            });
        });
});
