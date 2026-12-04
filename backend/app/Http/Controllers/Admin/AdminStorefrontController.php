<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\StoreSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminStorefrontController extends Controller
{
    private const SETTING_KEYS = [
        'store_name', 'store_tagline', 'contact_phone', 'whatsapp_number',
        'contact_email', 'announcement_text', 'instagram_url', 'facebook_url',
    ];

    public function settings(): JsonResponse
    {
        $settings = StoreSetting::query()->whereIn('key', self::SETTING_KEYS)
            ->pluck('value', 'key');

        return response()->json(['data' => $settings]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $rules = [];
        foreach (self::SETTING_KEYS as $key) {
            $rules['settings.'.$key] = ['sometimes', 'nullable', 'string', 'max:2048'];
        }
        $data = $request->validate(['settings' => ['required', 'array'], ...$rules]);

        if (! empty($data['settings']['contact_email'])) {
            validator(['email' => $data['settings']['contact_email']], ['email' => ['email', 'max:255']])->validate();
        }

        foreach ($data['settings'] as $key => $value) {
            if (! in_array($key, self::SETTING_KEYS, true)) continue;
            if (in_array($key, ['instagram_url', 'facebook_url'], true) && $value !== null && $value !== '') {
                validator(['url' => $value], ['url' => ['required', 'url', 'regex:/^https:\\/\\//i', 'max:2048']])->validate();
            }
            StoreSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'is_public' => true],
            );
        }

        return $this->settings();
    }

    public function banners(): JsonResponse
    {
        return response()->json(['data' => Banner::query()->orderBy('sort_order')->orderByDesc('created_at')->get()]);
    }

    public function storeBanner(Request $request): JsonResponse
    {
        $banner = Banner::query()->create($this->validatedBanner($request));

        return response()->json(['data' => $banner], 201);
    }

    public function updateBanner(Request $request, Banner $banner): JsonResponse
    {
        $banner->update($this->validatedBanner($request, $banner));

        return response()->json(['data' => $banner->fresh()]);
    }

    public function deleteBanner(Banner $banner): JsonResponse
    {
        $banner->delete();

        return response()->json(['message' => 'تم حذف البانر.']);
    }

    private function validatedBanner(Request $request, ?Banner $banner = null): array
    {
        $data = $request->validate([
            'title' => [$banner ? 'sometimes' : 'required', 'string', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'image_url' => [$banner ? 'sometimes' : 'required', 'url', 'regex:/^https:\\/\\//i', 'max:2048'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'cta_url' => ['nullable', 'string', 'max:2048'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['cta_url'])) {
            $ctaUrl = $data['cta_url'];
            $isInternalPath = str_starts_with($ctaUrl, '/')
                && ! str_starts_with($ctaUrl, '//')
                && ! str_contains($ctaUrl, '\\')
                && ! preg_match('/[\\x00-\\x1F\\x7F]/', $ctaUrl);

            if (! $isInternalPath) {
                validator(['url' => $ctaUrl], ['url' => ['required', 'url', 'regex:/^https:\\/\\//i', 'max:2048']])->validate();
            }
        }

        return $data;
    }
}
