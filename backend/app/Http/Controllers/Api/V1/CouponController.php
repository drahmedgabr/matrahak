<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CouponController extends Controller
{
    public function validateCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.variant_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $variantIds = collect($data['items'])->pluck('variant_id')->all();
        $variants = ProductVariant::query()
            ->with('product.category')
            ->whereIn('id', $variantIds)
            ->get()
            ->keyBy('id');

        if ($variants->count() !== count($variantIds)) {
            throw ValidationException::withMessages(['items' => ['فيه منتج في السلة مش متاح حاليًا.']]);
        }

        $subtotal = 0;
        foreach ($data['items'] as $item) {
            $variant = $variants->get($item['variant_id']);
            if (! $variant->is_active || ! $variant->product || $variant->product->status !== 'published'
                || ! $variant->product->category?->is_active || $variant->product->is_demo
                || $variant->stock_quantity < $item['quantity']) {
                throw ValidationException::withMessages(['items' => ['فيه منتج في السلة مش متاح حاليًا.']]);
            }
            $subtotal += (int) ($variant->sale_price_piastres ?? $variant->price_piastres) * (int) $item['quantity'];
        }

        $code = strtoupper(trim($data['code']));
        $coupon = Coupon::query()->where('code', $code)->first();

        if (! $coupon || ! $coupon->isAvailable()) {
            throw ValidationException::withMessages(['code' => ['كود الخصم غير صحيح أو انتهت صلاحيته.']]);
        }

        if ($subtotal < $coupon->minimum_subtotal_piastres) {
            throw ValidationException::withMessages(['code' => ['قيمة المنتجات أقل من الحد الأدنى لاستخدام الكوبون.']]);
        }

        $discount = $coupon->discountFor($subtotal);

        return response()->json(['data' => [
            'code' => $coupon->code,
            'discount_piastres' => $discount,
            'subtotal_piastres' => $subtotal,
            'message' => 'تم تطبيق كود الخصم بنجاح.',
        ]]);
    }
}
