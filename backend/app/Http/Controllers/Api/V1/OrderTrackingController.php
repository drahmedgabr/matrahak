<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderTrackingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string', 'max:32'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
        ]);

        $order = Order::query()
            ->with(['items', 'statusHistories'])
            ->where('order_number', strtoupper(trim($validated['order_number'])))
            ->where('phone', trim($validated['phone']))
            ->first();

        if (! $order) {
            return response()->json(['message' => 'رقم الطلب أو رقم الموبايل غير صحيح. راجعي البيانات وحاولي تاني.'], 404);
        }

        return response()->json(['data' => [
            'order_number' => $order->order_number,
            'status' => $order->status,
            'created_at' => $order->created_at?->toIso8601String(),
            'shipping_governorate' => $order->shipping_governorate ?? $order->city,
            'shipping_area' => $order->shipping_area,
            'coupon_code' => $order->coupon_code,
            'discount_piastres' => $order->discount_piastres,
            'subtotal_piastres' => $order->subtotal_piastres,
            'shipping_piastres' => $order->shipping_piastres,
            'total_piastres' => $order->total_piastres,
            'items' => $order->items->map(fn ($item): array => [
                'product_name' => $item->product_name,
                'variant_attributes' => $item->variant_attributes,
                'quantity' => $item->quantity,
                'line_total_piastres' => $item->line_total_piastres,
            ]),
            'status_history' => $order->statusHistories->map(fn ($history): array => [
                'to_status' => $history->to_status,
                'created_at' => $history->created_at?->toIso8601String(),
            ]),
        ]]);
    }
}
