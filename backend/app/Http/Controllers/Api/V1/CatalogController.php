<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attribute as ProductAttribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->withCount([
                'products' => fn ($query) => $query->where('status', 'published')
                    ->when(! config('catalog.show_demo_products'), fn ($q) => $q->where('is_demo', false)),
            ])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'image_url' => $category->image_path,
                'products_count' => $category->products_count,
            ]);

        return response()->json(['data' => $categories]);
    }

    public function filters(): JsonResponse
    {
        $visibleProducts = fn ($query) => $query
            ->where('status', 'published')
            ->when(! config('catalog.show_demo_products'), fn ($nested) => $nested->where('is_demo', false));

        $brands = Brand::query()->where('is_active', true)->whereHas('products', $visibleProducts)
            ->orderBy('name')->get(['id', 'name', 'slug']);

        $attributes = ProductAttribute::query()->where('is_filterable', true)
            ->whereHas('values.variants', fn ($query) => $query->where('is_active', true)->whereHas('product', $visibleProducts))
            ->with(['values' => fn ($query) => $query->whereHas('variants', fn ($variant) => $variant->where('is_active', true)
                ->whereHas('product', $visibleProducts))->orderBy('sort_order')->orderBy('value')])
            ->orderBy('sort_order')->get()
            ->map(fn (ProductAttribute $attribute): array => [
                'name' => $attribute->name, 'slug' => $attribute->slug, 'display_type' => $attribute->display_type,
                'values' => $attribute->values->map(fn ($value): array => ['value' => $value->value, 'value_code' => $value->value_code]),
            ]);

        return response()->json(['data' => ['brands' => $brands, 'attributes' => $attributes]]);
    }
    public function products(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['sometimes', 'string', 'max:180'],
            'search' => ['sometimes', 'string', 'max:100'],
            'featured' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ]);

        $products = $this->productQuery()
            ->when(isset($validated['category']), function ($query) use ($validated): void {
                $query->whereHas('category', fn ($category) => $category
                    ->where('slug', $validated['category'])
                    ->where('is_active', true));
            })
            ->when(isset($validated['search']), function ($query) use ($validated): void {
                $term = trim($validated['search']);
                $query->where(function ($nested) use ($term): void {
                    $nested->where('name', 'like', '%'.$term.'%')
                        ->orWhere('short_description', 'like', '%'.$term.'%');
                });
            })
            ->when(isset($validated['featured']) && $validated['featured'], fn ($query) => $query->where('is_featured', true))
            ->latest()
            ->paginate($validated['per_page'] ?? 12)
            ->through(fn (Product $product): array => $this->presentProduct($product));

        return response()->json($products);
    }

    public function show(string $slug): JsonResponse
    {
        $product = $this->productQuery()
            ->where('slug', $slug)
            ->firstOrFail();

        return response()->json(['data' => $this->presentProduct($product, true)]);
    }

    private function productQuery()
    {
        return Product::query()
            ->where('status', 'published')
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->when(! config('catalog.show_demo_products'), fn ($query) => $query->where('is_demo', false))
            ->with([
                'category:id,name,slug',
                'brand' => fn ($query) => $query->where('is_active', true),
                'images',
                'variants' => fn ($query) => $query->where('is_active', true)->orderBy('price_piastres'),
                'variants.attributeValues.attribute:id,name,slug',
            ]);
    }

    private function presentProduct(Product $product, bool $includeGallery = false): array
    {
        $variants = $product->variants;
        $prices = $variants->map(fn ($variant) => $variant->sale_price_piastres ?? $variant->price_piastres);
        $primaryImage = $product->images->firstWhere('is_primary', true) ?? $product->images->first();

        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'short_description' => $product->short_description,
            'description' => $product->description,
            'is_featured' => $product->is_featured,
            'is_demo' => $product->is_demo,
            'category' => $product->category,
            'brand' => $product->brand,
            'image_url' => $primaryImage?->path,
            'price_from_piastres' => $prices->isNotEmpty() ? $prices->min() : null,
            'price_to_piastres' => $prices->isNotEmpty() ? $prices->max() : null,
            'variants' => $variants->map(fn ($variant): array => [
                'id' => $variant->id,
                'price_piastres' => $variant->price_piastres,
                'sale_price_piastres' => $variant->sale_price_piastres,
                'in_stock' => $variant->stock_quantity > 0,
                'attributes' => $variant->attributeValues->map(fn ($value): array => [
                    'attribute' => $value->attribute?->name,
                    'value' => $value->value,
                    'value_code' => $value->value_code,
                ]),
            ]),
        ];

        if ($includeGallery) {
            $data['images'] = $product->images->map(fn ($image): array => [
                'url' => $image->path,
                'alt' => $image->alt_text,
                'is_primary' => $image->is_primary,
            ]);
        }

        return $data;
    }
}
