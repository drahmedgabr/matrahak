<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCouponController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Coupon::query()->withCount('orders')->orderByDesc('created_at')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['code'] = strtoupper(trim($data['code']));
        $coupon = Coupon::query()->create($data);

        return response()->json(['data' => $coupon], 201);
    }

    public function update(Request $request, Coupon $coupon): JsonResponse
    {
        $data = $this->validated($request, $coupon);
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }
        $coupon->update($data);

        return response()->json(['data' => $coupon->fresh()]);
    }

    private function validated(Request $request, ?Coupon $coupon = null): array
    {
        if ($request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('coupons', 'code')->ignore($coupon?->id)],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => ['required', 'integer', 'min:1'],
            'minimum_subtotal_piastres' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'maximum_discount_piastres' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (($data['type'] ?? $coupon?->type) === 'percentage' && ($data['value'] ?? $coupon?->value) > 100) {
            throw ValidationException::withMessages(['value' => ['نسبة الخصم لازم تكون من 1 إلى 100.']]);
        }

        return $data;
    }
}
