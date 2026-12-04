<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->merge(['idempotency_key' => $request->header('Idempotency-Key')]);
        $validated = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'customer.name' => ['required', 'string', 'max:160'],
            'customer.phone' => ['required', 'string', 'min:8', 'max:30'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'customer.address' => ['required', 'string', 'max:500'],
            'customer.address_details' => ['nullable', 'string', 'max:500'],
            'customer.notes' => ['nullable', 'string', 'max:2000'],
            'shipping_zone_id' => ['required', 'integer', Rule::exists('shipping_zones', 'id')->where('is_active', true)],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.variant_id' => ['required', 'integer', 'distinct', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $idempotencyKey = (string) $validated['idempotency_key'];
        unset($validated['idempotency_key']);
        $fingerprintPayload = $validated;
        $fingerprintPayload['items'] = collect($validated['items'])
            ->sortBy('variant_id')->values()->all();
        $fingerprintPayload['coupon_code'] = isset($validated['coupon_code'])
            ? strtoupper(trim($validated['coupon_code']))
            : null;
        $requestHash = hash('sha256', json_encode(
            $this->canonicalize($fingerprintPayload),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        $existing = DB::table('idempotency_requests')->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $this->replayOrReject($existing, $requestHash);
        }

        try {
            $order = DB::transaction(function () use ($validated, $idempotencyKey, $requestHash, $request): Order {
            DB::table('idempotency_requests')->insert([
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'order_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $preparedItems = [];
            $subtotal = 0;

            $items = collect($validated['items'])->sortBy('variant_id')->values();
            foreach ($items as $item) {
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

            $shippingZone = ShippingZone::query()->whereKey($validated['shipping_zone_id'])->where('is_active', true)->lockForUpdate()->first();
            if (! $shippingZone) {
                throw ValidationException::withMessages(['shipping_zone_id' => ['منطقة التوصيل المختارة مش متاحة حاليًا. اختاري منطقة تانية.']]);
            }
            $shippingFee = $shippingZone->feeFor($subtotal);
            $coupon = null;
            $discount = 0;
            if (! empty($validated['coupon_code'])) {
                $coupon = Coupon::query()->where('code', strtoupper(trim($validated['coupon_code'])))->lockForUpdate()->first();
                if (! $coupon || ! $coupon->isAvailable()) {
                    throw ValidationException::withMessages(['coupon_code' => ['كود الخصم غير صحيح أو انتهت صلاحيته.']]);
                }
                if ($subtotal < $coupon->minimum_subtotal_piastres) {
                    throw ValidationException::withMessages(['coupon_code' => ['قيمة المنتجات أقل من الحد الأدنى لاستخدام الكوبون.']]);
                }
                $discount = $coupon->discountFor($subtotal);
                if ($discount < 1) {
                    throw ValidationException::withMessages(['coupon_code' => ['الكوبون مش قابل للتطبيق على الطلب ده.']]);
                }
                $coupon->increment('usage_count');
            }
            $customer = $validated['customer'];
            $order = Order::query()->create([
                'user_id' => $request->user()?->id,
                'user_id' => $request->user()?->id,
                'order_number' => 'MH-'.Str::upper(Str::random(10)),
                'customer_name' => $customer['name'],
                'phone' => $customer['phone'],
                'email' => $customer['email'] ?? null,
                'city' => $shippingZone->governorate,
                'shipping_zone_id' => $shippingZone->id,
                'shipping_governorate' => $shippingZone->governorate,
                'shipping_area' => $shippingZone->area,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'discount_piastres' => $discount,
                'address' => $customer['address'],
                'address_details' => $customer['address_details'] ?? null,
                'customer_notes' => $customer['notes'] ?? null,
                'subtotal_piastres' => $subtotal,
                'shipping_piastres' => $shippingFee,
                'total_piastres' => $subtotal - $discount + $shippingFee,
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

            DB::table('idempotency_requests')
                ->where('idempotency_key', $idempotencyKey)
                ->update(['order_id' => $order->id, 'updated_at' => now()]);

            return $order;
            });
        } catch (QueryException $exception) {
            $existing = DB::table('idempotency_requests')->where('idempotency_key', $idempotencyKey)->first();
            if (! $existing) {
                throw $exception;
            }

            return $this->replayOrReject($existing, $requestHash);
        }

        return $this->orderResponse($order, 201);
    }

    private function replayOrReject(object $record, string $requestHash): JsonResponse
    {
        if (! hash_equals($record->request_hash, $requestHash)) {
            return response()->json([
                'message' => 'مفتاح الطلب مستخدم بالفعل مع بيانات مختلفة. حدّثي الصفحة وحاولي مرة تانية.',
            ], 409);
        }

        $order = $record->order_id ? Order::query()->find($record->order_id) : null;
        if (! $order) {
            return response()->json([
                'message' => 'الطلب قيد المعالجة. حاولي تاني بعد لحظات بنفس المحاولة.',
            ], 409);
        }

        return $this->orderResponse($order, 200);
    }

    private function orderResponse(Order $order, int $status): JsonResponse
    {
        return response()->json([
            'data' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'subtotal_piastres' => $order->subtotal_piastres,
                'shipping_piastres' => $order->shipping_piastres,
                'shipping_governorate' => $order->shipping_governorate,
                'shipping_area' => $order->shipping_area,
                'coupon_code' => $order->coupon_code,
                'discount_piastres' => $order->discount_piastres,
                'total_piastres' => $order->total_piastres,
                'message' => 'تم استلام طلبك، وفريقنا هيتواصل معاكي لتأكيد التوفر ومصاريف التوصيل.',
            ],
        ], $status);
    }

    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
