<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ShippingZone;
use Illuminate\Http\JsonResponse;

class ShippingZoneController extends Controller
{
    public function index(): JsonResponse
    {
        $zones = ShippingZone::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('governorate')
            ->orderBy('area')
            ->get()
            ->map(fn (ShippingZone $zone): array => [
                'id' => $zone->id,
                'governorate' => $zone->governorate,
                'area' => $zone->area,
                'fee_piastres' => $zone->fee_piastres,
                'free_shipping_threshold_piastres' => $zone->free_shipping_threshold_piastres,
                'estimated_days' => $zone->estimated_days,
            ]);

        return response()->json(['data' => $zones]);
    }
}
