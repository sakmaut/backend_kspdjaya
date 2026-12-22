<?php

use App\Http\WEB\AuthWebController;
use App\Http\WEB\CreditDetailUpdateWebController;
use App\Http\WEB\CreditWebController;
use App\Http\WEB\DashboardWebController;
use App\Http\WEB\HandleInertiaRequests;
use App\Http\WEB\MasterMenuWebController;
use App\Http\WEB\MasterProduct\MasterProductController;
use App\Http\WEB\Monitoring\CustomerLoanHistoryController;
use App\Http\WEB\Monitoring\OrderMonitoringController;
use App\Http\WEB\Settings\FormFieldSettingController;
use App\Http\WEB\UserAccessSettingController;
use App\Http\WEB\UserWebController;
use App\Http\WEB\WebAuthMiddleware;
use Illuminate\Support\Facades\Route;

Route::middleware([HandleInertiaRequests::class])->group(function () {
    Route::get('/login', [AuthWebController::class, 'showLogin'])->name('web.login');
    Route::post('/login', [AuthWebController::class, 'login'])->name('web.login.post');
    Route::post('/logout', [AuthWebController::class, 'logout'])->name('web.logout');

    Route::middleware([WebAuthMiddleware::class])->group(function () {
        Route::get('/', [DashboardWebController::class, 'index'])->name('web.dashboard');
        Route::get('/dashboard', [DashboardWebController::class, 'index'])->name('web.dashboard.alias');
        Route::post('/web/cr-api/login', [AuthWebController::class, 'loginCrApi'])->name('web.cr_api.login');
    });

    Route::middleware([WebAuthMiddleware::class . ':/credits'])->group(function () {
        Route::get('/credits', [CreditWebController::class, 'index'])->name('web.credits.index');
        Route::get('/credits/{id}', [CreditWebController::class, 'show'])->name('web.credits.show');
        Route::put('/credits/{id}', [CreditDetailUpdateWebController::class, 'updateCredit'])->name('web.credits.update');
        Route::put('/credits/{id}/customer', [CreditDetailUpdateWebController::class, 'updateCustomer'])->name('web.credits.customer.update');
        Route::put('/credits/{id}/collaterals/{collateralId}', [CreditDetailUpdateWebController::class, 'updateCollateral'])->name('web.credits.collaterals.update');
        Route::put('/credits/{id}/schedules/{scheduleId}', [CreditDetailUpdateWebController::class, 'updateSchedule'])->name('web.credits.schedules.update');
        Route::put('/credits/{id}/arrears/{arrearId}', [CreditDetailUpdateWebController::class, 'updateArrear'])->name('web.credits.arrears.update');
        Route::put('/credits/{id}/kwitansi/{kwitansiId}', [CreditDetailUpdateWebController::class, 'updateKwitansi'])->name('web.credits.kwitansi.update');
        Route::post('/credits/{id}/activate', [CreditWebController::class, 'activate'])->name('web.credits.activate');
        Route::post('/credits/{id}/deactivate', [CreditWebController::class, 'deactivate'])->name('web.credits.deactivate');
    });

    Route::middleware([WebAuthMiddleware::class . ':/web/users'])->group(function () {
        Route::get('/web/users', [UserWebController::class, 'index'])->name('web.users.index');
        Route::get('/web/users/{id}', [UserWebController::class, 'show'])->name('web.users.show');
        Route::put('/web/users/{id}', [UserWebController::class, 'update'])->name('web.users.update');
        Route::put('/web/users/{id}/access-menus', [UserWebController::class, 'updateAccessMenus'])->name('web.users.access_menus.update');
    });

    Route::middleware([WebAuthMiddleware::class . ':/web/master-menus'])->group(function () {
        Route::get('/web/master-menus', [MasterMenuWebController::class, 'index'])->name('web.menus.index');
        Route::post('/web/master-menus', [MasterMenuWebController::class, 'store'])->name('web.menus.store');
        Route::put('/web/master-menus/{id}', [MasterMenuWebController::class, 'update'])->name('web.menus.update');
        Route::delete('/web/master-menus/{id}', [MasterMenuWebController::class, 'destroy'])->name('web.menus.destroy');
    });

    Route::middleware([WebAuthMiddleware::class . ':/web/master-products'])->group(function () {
        Route::get('/web/master-products', [MasterProductController::class, 'index'])->name('web.master_products.index');
        Route::post('/web/master-products', [MasterProductController::class, 'store'])->name('web.master_products.store');
        Route::put('/web/master-products/{kategori}', [MasterProductController::class, 'update'])->name('web.master_products.update');
        Route::delete('/web/master-products/{kategori}', [MasterProductController::class, 'destroy'])->name('web.master_products.destroy');
        Route::delete('/web/master-products/ranges/{rangeId}', [MasterProductController::class, 'destroyRange'])->name('web.master_products.ranges.destroy');
    });

    Route::middleware([WebAuthMiddleware::class . ':/monitoring/orders'])->group(function () {
        Route::get('/monitoring/orders', [OrderMonitoringController::class, 'index'])->name('web.monitoring.orders.index');
        Route::get('/monitoring/orders/create', [OrderMonitoringController::class, 'create'])->name('web.monitoring.orders.create');
        Route::post('/monitoring/orders', [OrderMonitoringController::class, 'store'])->name('web.monitoring.orders.store');
        Route::get('/monitoring/orders/{order}', [OrderMonitoringController::class, 'show'])->name('web.monitoring.orders.show');
        Route::get('/monitoring/orders/{order}/edit', [OrderMonitoringController::class, 'edit'])->name('web.monitoring.orders.edit');
        Route::put('/monitoring/orders/{order}', [OrderMonitoringController::class, 'update'])->name('web.monitoring.orders.update');
        Route::delete('/monitoring/orders/{order}', [OrderMonitoringController::class, 'destroy'])->name('web.monitoring.orders.destroy');
        Route::post('/monitoring/orders/{order}/downgrade-status', [OrderMonitoringController::class, 'downgradeStatus'])->name('web.monitoring.orders.downgrade');
        Route::get('/monitoring/orders/{order}/loan-history', [CustomerLoanHistoryController::class, 'index'])->name('web.monitoring.orders.loan_history');
        Route::get('/monitoring/orders/{order}/documents/{document}', [OrderMonitoringController::class, 'streamDocument'])->name('web.monitoring.orders.document');
    });

    Route::middleware([WebAuthMiddleware::class . ':/web/settings/form-fields'])->group(function () {
        Route::get('/web/settings/form-fields', [FormFieldSettingController::class, 'index'])->name('web.settings.form_fields.index');
        Route::post('/web/settings/form-fields', [FormFieldSettingController::class, 'update'])->name('web.settings.form_fields.update');
    });

    Route::middleware([WebAuthMiddleware::class . ':SUPERADMIN'])->group(function () {
        Route::get('/web/user-access', fn () => redirect()->route('web.users.index'))->name('web.user_access.index');
        Route::post('/web/users/{id}/web-access', [UserWebController::class, 'toggleWebAccess'])->name('web.users.web_access.toggle');
    });
});
