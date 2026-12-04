<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShippingZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminShippingZoneController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => ShippingZone::query()
            ->withCount('orders')
            ->orderBy('governorate')
            ->orderBy('sort_order')
            ->orderBy('area')
            ->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $zone = ShippingZone::query()->create($data);

        return response()->json(['data' => $zone], 201);
    }

    public function update(Request $request, ShippingZone $shippingZone): JsonResponse
    {
        $data = $this->validated($request, $shippingZone);
        $shippingZone->update($data);

        return response()->json(['data' => $shippingZone->fresh()]);
    }

    private function validated(Request $request, ?ShippingZone $zone = null): array
    {
        $data = $request->validate([
            'governorate' => ['required', 'string', 'max:120'],
            'area' => ['required', 'string', 'max:160'],
            'fee_piastres' => ['required', 'integer', 'min:0', 'max:100000000'],
            'free_shipping_threshold_piastres' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'estimated_days' => ['required', 'integer', 'min:1', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);

        $exists = ShippingZone::query()
            ->where('governorate', $data['governorate'])
            ->where('area', $data['area'])
            ->when($zone, fn ($query) => $query->whereKeyNot($zone->id))
            ->exists();

        if ($exists) {
            throw \\Illuminate\\Validation\\ValidationException::withMessages([
                'area' => ['منطقة التوصيل دي موجودة بالفعل داخل المحافظة.'],
            ]);
        }

        return $data;
    }
}
