<?php

use App\Http\Controllers\Account\CustomerAuthController;
use App\Http\Controllers\Account\CustomerOrderController;
use App\Http\Controllers\Account\WishlistController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminBrandController;
use App\Http\Controllers\Admin\AdminCatalogController;
use App\Http\Controllers\Admin\AdminCouponController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminShippingZoneController;
use App\Http\Controllers\Admin\AdminStorefrontController;
use Illuminate\Support\Facades\Route;

Route::prefix('account-api')->group(function (): void {
    Route::get('/csrf', [CustomerAuthController::class, 'csrf']);
    Route::post('/register', [CustomerAuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [CustomerAuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/password/forgot', [CustomerAuthController::class, 'sendResetLink'])->middleware('throttle:3,1');
    Route::post('/password/reset', [CustomerAuthController::class, 'resetPassword'])->middleware('throttle:5,1');

    Route::middleware('auth')->group(function (): void {
        Route::get('/me', [CustomerAuthController::class, 'me']);
        Route::post('/logout', [CustomerAuthController::class, 'logout']);
    });

    Route::middleware(['auth', 'customer'])->group(function (): void {
        Route::get('/orders', [CustomerOrderController::class, 'index']);
        Route::get('/orders/{orderNumber}', [CustomerOrderController::class, 'show']);
        Route::post('/orders/claim', [CustomerOrderController::class, 'claim'])->middleware('throttle:5,1');\n        Route::get('/wishlist', [WishlistController::class, 'index']);
        Route::post('/wishlist/{product:slug}', [WishlistController::class, 'store']);
        Route::delete('/wishlist/{product:slug}', [WishlistController::class, 'destroy']);
    });
});

Route::prefix('admin-api')->group(function (): void {
    Route::get('/csrf', [AdminAuthController::class, 'csrf']);
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware(['auth', 'admin'])->group(function (): void {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
        Route::get('/dashboard', [AdminDashboardController::class, 'index']);
    });

    Route::middleware(['auth', 'admin:catalog'])->group(function (): void {
        Route::get('/brands', [AdminBrandController::class, 'index']);
        Route::post('/brands', [AdminBrandController::class, 'store']);
        Route::patch('/brands/{brand}', [AdminBrandController::class, 'update']);
        Route::delete('/brands/{brand}', [AdminBrandController::class, 'destroy']);
        Route::get('/coupons', [AdminCouponController::class, 'index']);
        Route::post('/coupons', [AdminCouponController::class, 'store']);
        Route::patch('/coupons/{coupon}', [AdminCouponController::class, 'update']);
        Route::get('/categories', [AdminCatalogController::class, 'categories']);
        Route::get('/attributes', [AdminCatalogController::class, 'attributes']);
        Route::post('/categories', [AdminCatalogController::class, 'storeCategory']);
        Route::patch('/categories/{category}', [AdminCatalogController::class, 'updateCategory']);
        Route::delete('/categories/{category}', [AdminCatalogController::class, 'deleteCategory']);
        Route::get('/products', [AdminCatalogController::class, 'products']);
        Route::post('/products', [AdminCatalogController::class, 'storeProduct']);
        Route::post('/products/{product}/images', [AdminCatalogController::class, 'uploadProductImage']);
        Route::delete('/products/{product}/images/{image}', [AdminCatalogController::class, 'deleteProductImage']);
        Route::patch('/products/{product}', [AdminCatalogController::class, 'updateProduct']);
        Route::patch('/variants/{variant}', [AdminCatalogController::class, 'updateVariant']);
        Route::delete('/products/{product}', [AdminCatalogController::class, 'deleteProduct']);
    });

    Route::middleware(['auth', 'admin:shipping'])->group(function (): void {
        Route::get('/shipping-zones', [AdminShippingZoneController::class, 'index']);
        Route::post('/shipping-zones', [AdminShippingZoneController::class, 'store']);
        Route::patch('/shipping-zones/{shippingZone}', [AdminShippingZoneController::class, 'update']);
    });

    Route::middleware(['auth', 'admin:storefront'])->group(function (): void {
        Route::get('/storefront/settings', [AdminStorefrontController::class, 'settings']);
        Route::put('/storefront/settings', [AdminStorefrontController::class, 'updateSettings']);
        Route::get('/storefront/banners', [AdminStorefrontController::class, 'banners']);
        Route::post('/storefront/banners', [AdminStorefrontController::class, 'storeBanner']);
        Route::patch('/storefront/banners/{banner}', [AdminStorefrontController::class, 'updateBanner']);
        Route::delete('/storefront/banners/{banner}', [AdminStorefrontController::class, 'deleteBanner']);
    });

    Route::middleware(['auth', 'admin:orders'])->group(function (): void {
        Route::get('/orders', [AdminOrderController::class, 'index']);
        Route::get('/orders/{order}', [AdminOrderController::class, 'show']);
        Route::patch('/orders/{order}/status', [AdminOrderController::class, 'updateStatus']);
    });
});
