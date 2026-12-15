<?php

use App\Http\WEB\AuthWebController;
use App\Http\WEB\CreditWebController;
use App\Http\WEB\HandleInertiaRequests;
use App\Http\WEB\WebAuthMiddleware;
use Illuminate\Support\Facades\Route;

Route::middleware([HandleInertiaRequests::class])->group(function () {
    Route::get('/login', [AuthWebController::class, 'showLogin'])->name('web.login');
    Route::post('/login', [AuthWebController::class, 'login'])->name('web.login.post');
    Route::post('/logout', [AuthWebController::class, 'logout'])->name('web.logout');

    Route::middleware([WebAuthMiddleware::class])->group(function () {
        Route::get('/', [CreditWebController::class, 'index'])->name('web.credits.index');
        Route::get('/credits', [CreditWebController::class, 'index'])->name('web.credits.list');
        Route::get('/credits/{id}', [CreditWebController::class, 'show'])->name('web.credits.show');
        Route::post('/credits/{id}/activate', [CreditWebController::class, 'activate'])->name('web.credits.activate');
        Route::post('/credits/{id}/deactivate', [CreditWebController::class, 'deactivate'])->name('web.credits.deactivate');
    });
});
