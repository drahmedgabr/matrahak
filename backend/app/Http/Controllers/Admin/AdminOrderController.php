<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\OrderStatusHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminOrderController extends Controller
{
    private const STATUSES = [
        'pending_confirmation', 'confirmed', 'preparing',
        'out_for_delivery', 'delivered', 'cancelled',
    ];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $orders = Order::query()
            ->withCount('items')
            ->when(isset($filters['search']), fn ($query) => $query->where(function ($nested) use ($filters): void {
                $term = trim($filters['search']);
                $nested->where('order_number', 'like', '%'.$term.'%')
                    ->orWhere('phone', 'like', '%'.$term.'%')
                    ->orWhere('customer_name', 'like', '%'.$term.'%');
            }))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['from']), fn ($query) => $query->where(
                'created_at',
                '>=',
                Carbon::parse($filters['from'])->startOfDay(),
            ))
            ->when(isset($filters['to']), fn ($query) => $query->where(
                'created_at',
                '<',
                Carbon::parse($filters['to'])->startOfDay()->addDay(),
            ))
            ->latest()
            ->paginate($filters['per_page'] ?? 20)
            ->through(fn (Order $order): array => $this->present($order));

        return response()->json($orders);
    }

    public function show(Order $order): JsonResponse
    {
        $order->load(['items', 'statusHistories.changedBy:id,name']);

        return response()->json(['data' => [
            ...$this->present($order),
            'email' => $order->email,
            'shipping_governorate' => $order->shipping_governorate,
            'shipping_area' => $order->shipping_area,
            'address' => $order->address,
            'address_details' => $order->address_details,
            'customer_notes' => $order->customer_notes,
            'shipping_piastres' => $order->shipping_piastres,
            'coupon_code' => $order->coupon_code,
            'discount_piastres' => $order->discount_piastres,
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
                'note' => $history->note,
                'changed_by' => $history->changedBy?->name,
                'created_at' => $history->created_at?->toIso8601String(),
            ]),
        ]]);
    }

    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'note' => [Rule::requiredIf(fn () => $request->input('status') === 'cancelled' && in_array($order->status, ['out_for_delivery', 'delivered'], true)), 'nullable', 'string', 'max:2000'],
        ]);

        $allowed = [
            'pending_confirmation' => ['confirmed', 'cancelled'],
            'confirmed' => ['preparing', 'cancelled'],
            'preparing' => ['out_for_delivery', 'cancelled'],
            'out_for_delivery' => ['delivered', 'cancelled'],
            'delivered' => ['cancelled'],
            'cancelled' => [],
        ];

        DB::transaction(function () use ($request, $order, $validated, $allowed): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $next = $validated['status'];
            if ($next !== $lockedOrder->status && ! in_array($next, $allowed[$lockedOrder->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => ['انتقال حالة الطلب ده غير مسموح.'],
                ]);
            }

            if ($next === $lockedOrder->status) return;

            if ($next === 'cancelled') {
                // Before dispatch, reserved stock is safe to release automatically.
                // After dispatch/delivery, staff must verify the physical return before restocking.
                if (in_array($lockedOrder->status, ['pending_confirmation', 'confirmed', 'preparing'], true)) {
                foreach ($lockedOrder->items()->whereNotNull('product_variant_id')->get() as $item) {
                    $variant = ProductVariant::query()->whereKey($item->product_variant_id)->lockForUpdate()->first();
                    if (! $variant) continue;

                    $variant->increment('stock_quantity', $item->quantity);
                    InventoryMovement::query()->create([
                        'product_variant_id' => $variant->id,
                        'quantity_change' => $item->quantity,
                        'reason' => 'order_cancelled',
                        'reference_type' => Order::class,
                        'reference_id' => $lockedOrder->id,
                        'note' => 'Stock released for cancelled '.$lockedOrder->order_number,
                    ]);
                }
                }

                if ($lockedOrder->coupon_id) {
                    $coupon = Coupon::query()->whereKey($lockedOrder->coupon_id)->lockForUpdate()->first();
                    if ($coupon && $coupon->usage_count > 0) {
                        $coupon->decrement('usage_count');
                    }
                }
            }

            OrderStatusHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'from_status' => $lockedOrder->status,
                'to_status' => $next,
                'changed_by' => $request->user()->id,
                'note' => $validated['note'] ?? null,
            ]);

            $lockedOrder->update(['status' => $next]);
        });

        return response()->json(['message' => 'تم تحديث حالة الطلب.']);
    }

    private function present(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'city' => $order->city,
            'shipping_governorate' => $order->shipping_governorate,
            'shipping_area' => $order->shipping_area,
            'total_piastres' => $order->total_piastres,
            'status' => $order->status,
            'created_at' => $order->created_at?->toIso8601String(),
            'items_count' => $order->items_count ?? $order->items?->count(),
        ];
    }
}
