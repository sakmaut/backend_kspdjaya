<?php

use App\Http\WEB\AuthWebController;
use App\Http\WEB\CreditDetailUpdateWebController;
use App\Http\WEB\CreditWebController;
use App\Http\WEB\DashboardWebController;
use App\Http\WEB\HandleInertiaRequests;
use App\Http\WEB\WebAuthMiddleware;
use Illuminate\Support\Facades\Route;

Route::middleware([HandleInertiaRequests::class])->group(function () {
    Route::get('/login', [AuthWebController::class, 'showLogin'])->name('web.login');
    Route::post('/login', [AuthWebController::class, 'login'])->name('web.login.post');
    Route::post('/logout', [AuthWebController::class, 'logout'])->name('web.logout');

    Route::middleware([WebAuthMiddleware::class])->group(function () {
        Route::get('/', [DashboardWebController::class, 'index'])->name('web.dashboard');
        Route::get('/dashboard', [DashboardWebController::class, 'index'])->name('web.dashboard.alias');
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
});
