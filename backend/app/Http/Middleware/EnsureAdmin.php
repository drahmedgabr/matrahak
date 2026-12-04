<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            return response()->json(['message' => 'غير مصرح بالوصول إلى لوحة الإدارة.'], 403);
        }

        if ($ability === 'storefront' && $user->role !== 'super_admin') {
            return response()->json(['message' => 'إعدادات المتجر متاحة للمدير العام فقط.'], 403);
        }

        if ($ability === 'orders' && ! in_array($user->role, ['super_admin', 'order_manager', 'customer_support'], true)) {
            return response()->json(['message' => 'مش مسموح لحسابك بإدارة الطلبات.'], 403);
        }

        if ($ability === 'catalog' && ! in_array($user->role, ['super_admin', 'product_manager'], true)) {
            return response()->json(['message' => 'مش مسموح لحسابك بإدارة المنتجات والأقسام.'], 403);
        }

        if ($ability === 'shipping' && ! in_array($user->role, ['super_admin', 'order_manager'], true)) {
            return response()->json(['message' => 'مش مسموح لحسابك بإدارة مناطق الشحن.'], 403);
        }

        return $next($request);
    }
}
