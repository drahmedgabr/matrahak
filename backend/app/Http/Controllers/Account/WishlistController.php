<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\WishlistItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = WishlistItem::query()
            ->where('user_id', $request->user()->id)
            ->whereHas('product', fn ($query) => $query->where('status', 'published')->where('is_demo', false)
                ->whereHas('category', fn ($category) => $category->where('is_active', true)))
            ->with(['product.category:id,name,slug', 'product.brand:id,name,slug', 'product.images', 'product.variants' => fn ($query) => $query->where('is_active', true)])
            ->latest()
            ->get()
            ->map(fn (WishlistItem $item): array => $this->present($item->product));

        return response()->json(['data' => $items]);
    }

    public function store(Request $request, Product $product): JsonResponse
    {
        abort_unless($product->status === 'published' && ! $product->is_demo
            && $product->category()->where('is_active', true)->exists(), 404);

        WishlistItem::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
        ]);

        return response()->json(['message' => 'اتضاف المنتج للمفضلة.'], 201);
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        WishlistItem::query()
            ->where('user_id', $request->user()->id)
            ->where('product_id', $product->id)
            ->delete();

        return response()->json(['message' => 'اتشال المنتج من المفضلة.']);
    }

    private function present(Product $product): array
    {
        $image = $product->images->firstWhere('is_primary', true) ?? $product->images->first();
        $prices = $product->variants->map(fn ($variant) => $variant->sale_price_piastres ?? $variant->price_piastres);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'short_description' => $product->short_description,
            'image_url' => $image?->path,
            'price_from_piastres' => $prices->isNotEmpty() ? $prices->min() : null,
            'category' => $product->category,
            'brand' => $product->brand,
        ];
    }
}
