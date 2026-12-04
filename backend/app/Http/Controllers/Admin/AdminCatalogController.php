<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AdminCatalogController extends Controller
{
    public function attributes(): JsonResponse
    {
        return response()->json(['data' => Attribute::query()->with('values:id,attribute_id,value,value_code')->orderBy('sort_order')->get()->map(fn (Attribute $attribute): array => [
            'id' => $attribute->id,
            'name' => $attribute->name,
            'values' => $attribute->values->map(fn ($value): array => ['id' => $value->id, 'value' => $value->value, 'value_code' => $value->value_code]),
        ])]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => Category::query()
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'image_path' => $category->image_path,
                'is_active' => $category->is_active,
                'sort_order' => $category->sort_order,
                'products_count' => $category->products_count,
            ])]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:180', 'alpha_dash', 'unique:categories,slug'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image_path' => ['nullable', 'url', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);

        $category = Category::query()->create($data);

        return response()->json(['data' => $category], 201);
    }

    public function updateCategory(Request $request, Category $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => ['sometimes', 'required', 'string', 'max:180', 'alpha_dash', Rule::unique('categories', 'slug')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:5000'],
            'image_path' => ['nullable', 'url', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);

        $category->update($data);

        return response()->json(['data' => $category->fresh()]);
    }

    public function deleteCategory(Category $category): JsonResponse
    {
        if ($category->children()->exists()) {
            throw ValidationException::withMessages(['category' => ['انقلي الأقسام الفرعية قبل حذف القسم ده.']]);
        }
        $category->delete();

        return response()->json(['message' => 'تم حذف القسم.']);
    }

    public function products(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $products = Product::query()
            ->with(['category:id,name', 'brand:id,name,slug,logo_path', 'images', 'variants.attributeValues.attribute'])
            ->when(isset($filters['search']), fn ($query) => $query->where(function ($nested) use ($filters): void {
                $term = trim($filters['search']);
                $nested->where('name', 'like', '%'.$term.'%')->orWhere('slug', 'like', '%'.$term.'%');
            }))
            ->when(isset($filters['category_id']), fn ($query) => $query->where('category_id', $filters['category_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest()
            ->paginate($filters['per_page'] ?? 20)
            ->through(fn (Product $product): array => $this->presentProduct($product));

        return response()->json($products);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:220', 'alpha_dash', 'unique:products,slug'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'is_featured' => ['sometimes', 'boolean'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'variants' => ['required', 'array', 'min:1', 'max:50'],
            'variants.*.sku' => ['required', 'string', 'max:100', 'distinct', 'unique:product_variants,sku'],
            'variants.*.price_piastres' => ['required', 'integer', 'min:1'],
            'variants.*.sale_price_piastres' => ['nullable', 'integer', 'min:1'],
            'variants.*.stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants.*.attribute_value_ids' => ['sometimes', 'array', 'max:10'],
            'variants.*.attribute_value_ids.*' => ['integer', 'distinct', 'exists:attribute_values,id'],
        ]);

        foreach ($data['variants'] as $variant) {
            if (($variant['sale_price_piastres'] ?? null) !== null && $variant['sale_price_piastres'] >= $variant['price_piastres']) {
                throw ValidationException::withMessages(['variants' => ['سعر التخفيض لازم يكون أقل من السعر الأصلي.']]);
            }
            $this->assertUniqueAttributeTypes($variant['attribute_value_ids'] ?? []);
        }

        $product = DB::transaction(function () use ($data): Product {
            $product = Product::query()->create([
                'category_id' => $data['category_id'],
                'brand_id' => $data['brand_id'] ?? null,
                'name' => $data['name'],
                'slug' => $data['slug'],
                'short_description' => $data['short_description'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => $data['status'],
                'is_featured' => $data['is_featured'] ?? false,
                'is_demo' => false,
            ]);

            if (! empty($data['image_url'])) {
                $product->images()->create([
                    'path' => $data['image_url'],
                    'alt_text' => $data['image_alt'] ?? $product->name,
                    'sort_order' => 0,
                    'is_primary' => true,
                ]);
            }

            foreach ($data['variants'] as $variantData) {
                $variant = $product->variants()->create([
                    'sku' => $variantData['sku'],
                    'price_piastres' => $variantData['price_piastres'],
                    'sale_price_piastres' => $variantData['sale_price_piastres'] ?? null,
                    'stock_quantity' => $variantData['stock_quantity'],
                    'is_active' => true,
                ]);

                $variant->attributeValues()->sync($variantData['attribute_value_ids'] ?? []);
                if ($variantData['stock_quantity'] > 0) {
                    InventoryMovement::query()->create([
                        'product_variant_id' => $variant->id,
                        'quantity_change' => $variantData['stock_quantity'],
                        'reason' => 'initial_stock',
                        'note' => 'Initial stock set during product creation',
                    ]);
                }
            }

            return $product;
        });

        return response()->json(['data' => $this->presentProduct(
            $product->fresh()->load(['category:id,name', 'brand:id,name,slug,logo_path', 'images', 'variants.attributeValues.attribute'])
        )], 201);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['sometimes', 'required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'brand_id' => ['sometimes', 'nullable', 'integer', Rule::exists('brands', 'id')->where('is_active', true)],
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'slug' => ['sometimes', 'required', 'string', 'max:220', 'alpha_dash', Rule::unique('products', 'slug')->ignore($product->id)],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['sometimes', 'required', Rule::in(['draft', 'published', 'archived'])],
            'is_featured' => ['sometimes', 'boolean'],
        ]);

        $product->update($data);

        return response()->json(['data' => $this->presentProduct(
            $product->fresh()->load(['category:id,name', 'images', 'variants.attributeValues.attribute'])
        )]);
    }

    public function updateVariant(Request $request, ProductVariant $variant): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('product_variants', 'sku')->ignore($variant->id)],
            'price_piastres' => ['sometimes', 'required', 'integer', 'min:1'],
            'sale_price_piastres' => ['nullable', 'integer', 'min:1'],
            'stock_delta' => ['sometimes', 'required', 'integer', 'min:-1000000', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
            'attribute_value_ids' => ['sometimes', 'array', 'max:10'],
            'attribute_value_ids.*' => ['integer', 'distinct', 'exists:attribute_values,id'],
        ]);

        if (array_key_exists('sale_price_piastres', $data)) {
            $price = $data['price_piastres'] ?? $variant->price_piastres;
            if ($data['sale_price_piastres'] !== null && $data['sale_price_piastres'] >= $price) {
                throw ValidationException::withMessages(['sale_price_piastres' => ['سعر التخفيض لازم يكون أقل من السعر الأصلي.']]);
            }
        }
        $finalPrice = $data['price_piastres'] ?? $variant->price_piastres;
        $finalSale = array_key_exists('sale_price_piastres', $data) ? $data['sale_price_piastres'] : $variant->sale_price_piastres;
        if ($finalSale !== null && $finalSale >= $finalPrice) {
            throw ValidationException::withMessages(['sale_price_piastres' => ['سعر التخفيض لازم يكون أقل من السعر الأصلي.']]);
        }

        if (array_key_exists('attribute_value_ids', $data)) {
            $this->assertUniqueAttributeTypes($data['attribute_value_ids']);
        }

        DB::transaction(function () use ($data, $variant): void {
            $locked = ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);
            $stockDelta = $data['stock_delta'] ?? null;
            $attributeIds = $data['attribute_value_ids'] ?? null;
            unset($data['attribute_value_ids'], $data['stock_delta']);

            if ($stockDelta !== null) {
                $newStock = $locked->stock_quantity + $stockDelta;
                if ($newStock < 0 || $newStock > 1000000) {
                    throw ValidationException::withMessages([
                        'stock_delta' => ['تعديل المخزون هيخلي الكمية خارج النطاق المسموح. راجعي الكمية الحالية.'],
                    ]);
                }
                $locked->stock_quantity = $newStock;
            }

            $locked->update($data);
            if ($attributeIds !== null) $locked->attributeValues()->sync($attributeIds);

            if ($stockDelta !== null && $stockDelta !== 0) {
                InventoryMovement::query()->create([
                    'product_variant_id' => $locked->id,
                    'quantity_change' => $stockDelta,
                    'reason' => 'admin_adjustment',
                    'note' => 'Stock adjusted by admin',
                ]);
            }
        });

        return response()->json(['message' => 'تم تحديث المتغير والمخزون.']);
    }

    public function uploadProductImage(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $file = $request->file('image');
        $diskName = config('wasabi.disk', 'wasabi');
        $disk = Storage::disk($diskName);
        $filename = Str::uuid()->toString().'.'.$file->extension();
        $requestedPrimary = array_key_exists('is_primary', $data) ? (bool) $data['is_primary'] : null;

        $path = $disk->putFileAs('products', $file, $filename, [
            'visibility' => 'private',
        ]);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('تعذر حفظ الصورة في التخزين الخاص.');
        }

        try {
            $image = DB::transaction(function () use ($data, $requestedPrimary, $path, $diskName, $product): ProductImage {
                $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
                $isPrimary = $requestedPrimary ?? ! $lockedProduct->images()->exists();

                if ($isPrimary) {
                    $lockedProduct->images()->update(['is_primary' => false]);
                }

                return $lockedProduct->images()->create([
                    'path' => $path,
                    'storage_disk' => $diskName,
                    'alt_text' => $data['alt_text'] ?? $product->name,
                    'sort_order' => (int) $lockedProduct->images()->max('sort_order') + 1,
                    'is_primary' => $isPrimary,
                ]);
            });
        } catch (Throwable $exception) {
            try {
                $disk->delete($path);
            } catch (Throwable $cleanupException) {
                Log::error('Failed to clean up an unreferenced Wasabi product image.', [
                    'path' => $path,
                    'exception' => $cleanupException::class,
                ]);
            }

            throw $exception;
        }

        return response()->json(['data' => [
            'id' => $image->id,
            'url' => $image->url,
            'alt_text' => $image->alt_text,
            'is_primary' => $image->is_primary,
        ]], 201);
    }

    public function deleteProductImage(Product $product, int $image): JsonResponse
    {
        DB::transaction(function () use ($product, $image): void {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $productImage = $lockedProduct->images()->lockForUpdate()->findOrFail($image);

            if ($productImage->storage_disk) {
                $deleted = Storage::disk($productImage->storage_disk)->delete($productImage->path);

                if (! $deleted) {
                    throw new RuntimeException('تعذر حذف الصورة من التخزين.');
                }
            } else {
                $this->deleteLegacyLocalProductImage($productImage->path);
            }

            $wasPrimary = $productImage->is_primary;
            $productImage->delete();

            if ($wasPrimary) {
                $nextImage = $lockedProduct->images()->orderBy('sort_order')->lockForUpdate()->first();
                $nextImage?->update(['is_primary' => true]);
            }
        });

        return response()->json(['message' => 'تم حذف الصورة.']);
    }

    private function deleteLegacyLocalProductImage(string $imageUrl): void
    {
        $path = parse_url($imageUrl, PHP_URL_PATH);

        // Keep cleanup support for old UUID-named local uploads while new uploads use Wasabi.
        if (
            is_string($path) &&
            preg_match('#^/uploads/products/[0-9a-fA-F-]{36}\\.(?:jpg|jpeg|png|webp)$#D', $path) === 1
        ) {
            $localPath = public_path(ltrim($path, '/'));

            if (is_file($localPath)) {
                File::delete($localPath);
            }
        }
    }

    public function deleteProduct(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json(['message' => 'تم إخفاء المنتج وحفظ سجل الطلبات المرتبط به.']);
    }

    private function assertUniqueAttributeTypes(array $valueIds): void
    {
        if ($valueIds === []) return;

        $attributeIds = AttributeValue::query()->whereIn('id', $valueIds)->pluck('attribute_id');
        if ($attributeIds->count() !== $attributeIds->unique()->count()) {
            throw ValidationException::withMessages([
                'variants' => ['اختاري قيمة واحدة فقط من كل نوع خاصية لكل متغير.'],
            ]);
        }
    }

    private function presentProduct(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'status' => $product->status,
            'is_featured' => $product->is_featured,
            'is_demo' => $product->is_demo,
            'category' => $product->category,
            'brand' => $product->brand,
            'image_url' => ($product->images->firstWhere('is_primary', true) ?? $product->images->first())?->url,
            'images' => $product->images->map(fn ($image): array => [
                'id' => $image->id,
                'url' => $image->url,
                'alt_text' => $image->alt_text,
                'is_primary' => $image->is_primary,
            ]),
            'variants' => $product->variants->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'price_piastres' => $variant->price_piastres,
                'sale_price_piastres' => $variant->sale_price_piastres,
                'stock_quantity' => $variant->stock_quantity,
                'is_active' => $variant->is_active,
                'attributes' => $variant->attributeValues->map(fn ($value): array => [
                    'attribute' => $value->attribute?->name,
                    'value' => $value->value,
                ]),
            ]),
        ];
    }
}
