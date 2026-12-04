<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\StoreSetting;
use Illuminate\Http\JsonResponse;

class StorefrontController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = StoreSetting::query()->where('is_public', true)
            ->pluck('value', 'key');

        $banners = Banner::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Banner $banner): array => [
                'id' => $banner->id,
                'title' => $banner->title,
                'subtitle' => $banner->subtitle,
                'image_url' => $banner->image_url,
                'image_alt' => $banner->image_alt,
                'cta_label' => $banner->cta_label,
                'cta_url' => $banner->cta_url,
            ]);

        return response()->json(['data' => [
            'settings' => $settings,
            'banners' => $banners,
        ]]);
    }
}
