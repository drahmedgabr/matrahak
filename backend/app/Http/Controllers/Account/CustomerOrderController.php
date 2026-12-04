<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->withCount('items')
            ->latest()
            ->paginate(10)
            ->through(fn (Order $order): array => $this->present($order));

        return response()->json($orders);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id, 404);
        $order->load(['items', 'statusHistories']);

        return response()->json(['data' => [
            ...$this->present($order),
            'items' => $order->items->map(fn ($item): array => [
                'product_name' => $item->product_name,
                'variant_sku' => $item->variant_sku,
                'variant_attributes' => $item->variant_attributes,
                'quantity' => $item->quantity,
                'unit_price_piastres' => $item->unit_price_piastres,
                'line_total_piastres' => $item->line_total_piastres,
            ]),
            'status_history' => $order->statusHistories->sortBy('created_at')->map(fn ($history): array => [
                'from_status' => $history->from_status,
                'to_status' => $history->to_status,
                'created_at' => $history->created_at?->toIso8601String(),
            ])->values(),
        ]]);
    }

    private function present(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'subtotal_piastres' => $order->subtotal_piastres,
            'shipping_piastres' => $order->shipping_piastres,
            'discount_piastres' => $order->discount_piastres,
            'total_piastres' => $order->total_piastres,
            'shipping_governorate' => $order->shipping_governorate,
            'shipping_area' => $order->shipping_area,
            'created_at' => $order->created_at?->toIso8601String(),
            'items_count' => $order->items_count ?? $order->items?->count(),
        ];
    }
}
