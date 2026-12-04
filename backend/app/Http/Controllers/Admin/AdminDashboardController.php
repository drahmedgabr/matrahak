<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $canManageOrders = in_array($request->user()->role, ['super_admin', 'order_manager', 'customer_support'], true);\n\n        $latestOrders = $canManageOrders ? Order::query()
            ->withCount('items')
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'phone' => $order->phone,
                'total_piastres' => $order->total_piastres,
                'status' => $order->status,
                'created_at' => $order->created_at?->toIso8601String(),
                'items_count' => $order->items_count,
            ]) : collect();

        return response()->json(['data' => [
            'products_count' => Product::query()->count(),
            'orders_count' => Order::query()->count(),
            'customers_count' => User::query()->where('role', 'customer')->count(),
            // Submitted orders are not revenue. Only delivered orders count here.
            'revenue_piastres' => (int) Order::query()->where('status', 'delivered')->sum('total_piastres'),
            'latest_orders' => $latestOrders,
        ]]);
    }
}
