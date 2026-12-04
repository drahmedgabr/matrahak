<?php

use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CouponController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderTrackingController;
use App\Http\Controllers\Api\V1\ShippingZoneController;
use App\Http\Controllers\Api\V1\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/storefront', [StorefrontController::class, 'show']);
    Route::get('/health', static fn () => response()->json([
        'status' => 'ok',
        'application' => 'MATRAHAK',
    ]));

    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/catalog-filters', [CatalogController::class, 'filters']);
    Route::get('/products', [CatalogController::class, 'products']);
    Route::get('/products/{slug}', [CatalogController::class, 'show']);
    Route::post('/coupons/validate', [CouponController::class, 'validateCode'])->middleware('throttle:5,1');
    Route::get('/shipping-zones', [ShippingZoneController::class, 'index']);
    Route::post('/orders/track', [OrderTrackingController::class, 'show'])->middleware('throttle:5,1');
    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:10,1');
});
