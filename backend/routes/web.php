<?php

use App\\Http\\Controllers\\Admin\\AdminAuthController;
use App\\Http\\Controllers\\Admin\\AdminDashboardController;
use App\\Http\\Controllers\\Admin\\AdminOrderController;
use Illuminate\\Support\\Facades\\Route;

Route::prefix('admin-api')->group(function (): void {
    Route::get('/csrf', [AdminAuthController::class, 'csrf']);
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware(['auth', 'admin'])->group(function (): void {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
        Route::get('/dashboard', [AdminDashboardController::class, 'index']);
    });

    Route::middleware(['auth', 'admin:orders'])->group(function (): void {
        Route::get('/orders', [AdminOrderController::class, 'index']);
        Route::get('/orders/{order}', [AdminOrderController::class, 'show']);
        Route::patch('/orders/{order}/status', [AdminOrderController::class, 'updateStatus']);
    });
});
