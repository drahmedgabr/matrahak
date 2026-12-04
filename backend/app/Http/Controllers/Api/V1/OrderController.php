<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer.name' => ['required', 'string', 'max:160'],
            'customer.phone' => ['required', 'string', 'min:8', 'max:30'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'customer.city' => ['required', 'string', 'max:120'],
            'customer.address' => ['required', 'string', 'max:500'],
            'customer.address_details' => ['nullable', 'string', 'max:500'],
            'customer.notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.variant_id' => ['required', 'integer', 'distinct', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $order = DB::transaction(function () use ($validated): Order {
            $preparedItems = [];
            $subtotal = 0;

            foreach ($validated['items'] as $item) {
                $variant = ProductVariant::query()
                    ->with(['product.category', 'attributeValues.attribute'])
                    ->whereKey($item['variant_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $product = $variant->product;
                if (
                    ! $variant->is_active ||
                    ! $product ||
                    $product->status !== 'published' ||
                    ! $product->category?->is_active ||
                    $product->is_demo
                ) {
                    throw ValidationException::withMessages([
                        'items' => ['أحد المنتجات لم يعد متاحًا للطلب. حدّثي السلة وحاولي مرة أخرى.'],
                    ]);
                }

                $quantity = (int) $item['quantity'];
                if ($variant->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => ["الكمية المطلوبة من {$product->name} غير متاحة حاليًا."],
                    ]);
                }

                $unitPrice = (int) ($variant->sale_price_piastres ?? $variant->price_piastres);
                $lineTotal = $unitPrice * $quantity;
                $subtotal += $lineTotal;

                $preparedItems[] = [
                    'variant' => $variant,
                    'product_name' => $product->name,
                    'sku' => $variant->sku,
                    'attributes' => $variant->attributeValues->map(fn ($value): array => [
                        'attribute' => $value->attribute?->name,
                        'value' => $value->value,
                    ])->values()->all(),
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
            }

            OrderStatusHistory::query()->create([\n                'order_id' => null,\n                'from_status' => null,\n                'to_status' => 'pending_confirmation',\n                'changed_by' => null,\n                'note' => 'Order submitted by guest',\n            ]);\n\n            $customer = $validated['customer'];
            $order = Order::query()->create([
                'order_number' => 'MH-'.Str::upper(Str::random(10)),
                'customer_name' => $customer['name'],
                'phone' => $customer['phone'],
                'email' => $customer['email'] ?? null,
                'city' => $customer['city'],
                'address' => $customer['address'],
                'address_details' => $customer['address_details'] ?? null,
                'customer_notes' => $customer['notes'] ?? null,
                'subtotal_piastres' => $subtotal,
                // Delivery fee is confirmed with the customer before order acceptance.
                'shipping_piastres' => 0,
                'total_piastres' => $subtotal,
                'status' => 'pending_confirmation',
                'payment_method' => 'cash_on_delivery',
            ]);

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => 'pending_confirmation',
                'changed_by' => null,
                'note' => 'Order submitted by guest',
            ]);

            foreach ($preparedItems as $item) {
                /** @var ProductVariant $variant */
                $variant = $item['variant'];
                $order->items()->create([
                    'product_variant_id' => $variant->id,
                    'product_name' => $item['product_name'],
                    'variant_sku' => $item['sku'],
                    'variant_attributes' => $item['attributes'],
                    'quantity' => $item['quantity'],
                    'unit_price_piastres' => $item['unit_price'],
                    'line_total_piastres' => $item['line_total'],
                ]);

                $variant->decrement('stock_quantity', $item['quantity']);
                InventoryMovement::query()->create([
                    'product_variant_id' => $variant->id,
                    'quantity_change' => -$item['quantity'],
                    'reason' => 'order_reserved',
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'note' => 'Stock reserved for '.$order->order_number,
                ]);
            }

            return $order;
        });

        return response()->json([
            'data' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'subtotal_piastres' => $order->subtotal_piastres,
                'shipping_piastres' => $order->shipping_piastres,
                'total_piastres' => $order->total_piastres,
                'message' => 'تم استلام طلبك، وفريقنا هيتواصل معاكي لتأكيد التوفر ومصاريف التوصيل.',
            ],
        ], 201);
    }
}
