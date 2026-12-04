<?php

namespace Tests\Feature;

use App\Models\Attribute as ProductAttribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogFilteringTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_filters_by_price_brand_and_variant_attributes(): void
    {
        [$category, $brand] = $this->catalogBase();
        $size = ProductAttribute::query()->create([
            'name' => 'المقاس', 'slug' => 'size', 'display_type' => 'text',
            'is_filterable' => true, 'sort_order' => 1,
        ]);
        $small = AttributeValue::query()->create([
            'attribute_id' => $size->id, 'value' => '2-3 سنوات', 'sort_order' => 1,
        ]);
        $large = AttributeValue::query()->create([
            'attribute_id' => $size->id, 'value' => '6-7 سنوات', 'sort_order' => 2,
        ]);

        $matching = $this->product($category, $brand, 'matching-set', 25000, $small);
        $this->product($category, $brand, 'expensive-set', 65000, $large);

        $this->getJson('/api/v1/products?brand=matrahak-test')
            ->assertOk()->assertJsonPath('total', 2);
        $priceResponse = $this->getJson('/api/v1/products?min_price=20000&max_price=30000');
        $priceResponse->dump()->assertOk()->assertJsonPath('data.0.slug', $matching->slug)->assertJsonPath('total', 1);
        $this->getJson('/api/v1/products?attributes%5Bsize%5D=2-3%20%D8%B3%D9%86%D9%88%D8%A7%D8%AA')
            ->assertOk()->assertJsonPath('data.0.slug', $matching->slug)->assertJsonPath('total', 1);
    }

    public function test_catalog_can_sort_products_by_effective_variant_price(): void
    {
        [$category, $brand] = $this->catalogBase();
        $expensive = $this->product($category, $brand, 'expensive-sort', 50000);
        $cheap = $this->product($category, $brand, 'cheap-sort', 15000);

        $this->getJson('/api/v1/products?sort=price_asc')
            ->assertOk()
            ->assertJsonPath('data.0.slug', $cheap->slug);

        $this->getJson('/api/v1/products?sort=price_desc')
            ->assertOk()
            ->assertJsonPath('data.0.slug', $expensive->slug);
    }

    public function test_catalog_filter_options_only_include_values_used_by_visible_products(): void
    {
        [$category, $brand] = $this->catalogBase();
        $size = ProductAttribute::query()->create([
            'name' => 'المقاس', 'slug' => 'size', 'display_type' => 'text',
            'is_filterable' => true, 'sort_order' => 1,
        ]);
        $small = AttributeValue::query()->create([
            'attribute_id' => $size->id, 'value' => '2-3 سنوات', 'sort_order' => 1,
        ]);
        $this->product($category, $brand, 'filter-option-product', 20000, $small);

        $this->getJson('/api/v1/catalog-filters')
            ->assertOk()
            ->assertJsonPath('data.brands.0.slug', 'matrahak-test')
            ->assertJsonPath('data.attributes.0.slug', 'size')
            ->assertJsonPath('data.attributes.0.values.0.value', '2-3 سنوات');
    }

    private function catalogBase(): array
    {
        $category = Category::query()->create([
            'name' => 'ملابس أطفال', 'slug' => 'kids-filter-test', 'is_active' => true,
        ]);
        $brand = Brand::query()->create([
            'name' => 'مطرحك اختبار', 'slug' => 'matrahak-test', 'is_active' => true,
        ]);

        return [$category, $brand];
    }

    private function product(Category $category, Brand $brand, string $slug, int $price, ?AttributeValue $value = null): Product
    {
        $product = Product::query()->create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => $slug,
            'slug' => $slug,
            'status' => 'published',
            'is_demo' => false,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => strtoupper($slug).'-SKU',
            'price_piastres' => $price,
            'stock_quantity' => 5,
            'is_active' => true,
        ]);
        if ($value) {
            $variant->attributeValues()->attach($value->id);
        }

        return $product;
    }
}
