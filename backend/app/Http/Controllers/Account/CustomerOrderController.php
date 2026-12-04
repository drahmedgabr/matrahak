<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->withCount('items')
            ->latest()
            ->paginate(10);

        return response()->json($orders->through(fn (Order $order): array => [
            'order_number' => $order->order_number,
            'status' => $order->status,
            'total_piastres' => $order->total_piastres,
            'created_at' => $order->created_at?->toIso8601String(),
            'items_count' => $order->items_count,
        ]));
    }

    public function show(Request $request, string $orderNumber): JsonResponse
    {
        $order = Order::query()
            ->where('user_id', $request->user()->id)
            ->where('order_number', $orderNumber)
            ->with(['items', 'statusHistories'])
            ->firstOrFail();

        return response()->json(['data' => [
            'order_number' => $order->order_number,
            'status' => $order->status,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'shipping_governorate' => $order->shipping_governorate,
            'shipping_area' => $order->shipping_area,
            'address' => $order->address,
            'subtotal_piastres' => $order->subtotal_piastres,
            'shipping_piastres' => $order->shipping_piastres,
            'discount_piastres' => $order->discount_piastres,
            'total_piastres' => $order->total_piastres,
            'created_at' => $order->created_at?->toIso8601String(),
            'items' => $order->items->map(fn ($item): array => [
                'product_name' => $item->product_name,
                'variant_sku' => $item->variant_sku,
                'variant_attributes' => $item->variant_attributes,
                'quantity' => $item->quantity,
                'unit_price_piastres' => $item->unit_price_piastres,
                'line_total_piastres' => $item->line_total_piastres,
            ]),
            'status_history' => $order->statusHistories->map(fn ($history): array => [
                'from_status' => $history->from_status,
                'to_status' => $history->to_status,
                'created_at' => $history->created_at?->toIso8601String(),
            ]),
        ]]);
    }

    public function claim(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:32'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
        ]);

        $order = Order::query()
            ->where('order_number', strtoupper(trim($data['order_number'])))
            ->where('phone', trim($data['phone']))
            ->first();

        if (! $order || ($order->user_id !== null && $order->user_id !== $request->user()->id)) {
            throw ValidationException::withMessages([
                'order_number' => ['بيانات الطلب غير صحيحة أو الطلب مرتبط بحساب آخر.'],
            ]);
        }

        if ($order->user_id === null) {
            $order->forceFill(['user_id' => $request->user()->id])->save();
        }

        return response()->json(['message' => 'تم ربط الطلب بحسابك بنجاح.']);
    }
}
