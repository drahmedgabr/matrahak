<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminBrandController extends Controller
{
    public function index(): JsonResponse
    {
        $brands = Brand::query()->withCount('products')->orderBy('name')->get();

        return response()->json(['data' => $brands]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:180', 'alpha_dash', 'unique:brands,slug'],
            'logo_path' => ['nullable', 'url', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $brand = Brand::query()->create($data);

        return response()->json(['data' => $brand], 201);
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $brand->update($this->validated($request, $brand));

        return response()->json(['data' => $brand->fresh()]);
    }

    public function destroy(Brand $brand): JsonResponse
    {
        if ($brand->products()->exists()) {
            throw ValidationException::withMessages([
                'brand' => ['البراند مرتبط بمنتجات. عطّليه بدل حذفه، أو انقلي المنتجات لبراند تاني الأول.'],
            ]);
        }

        $brand->delete();

        return response()->json(['message' => 'تم حذف البراند.']);
    }

    private function validated(Request $request, ?Brand $brand = null): array
    {
        return $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => ['sometimes', 'required', 'string', 'max:180', 'alpha_dash', Rule::unique('brands', 'slug')->ignore($brand?->id)],
            'logo_path' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
