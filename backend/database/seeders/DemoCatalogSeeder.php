<?php

namespace Database\Seeders;

use App\Models\Attribute as ProductAttribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoCatalogSeeder extends Seeder
{
    /**
     * Demo-only catalog for preview environments.
     *
     * Run explicitly with:
     * php artisan db:seed --class=DemoCatalogSeeder
     *
     * This seeder is intentionally not registered in DatabaseSeeder.
     */
    public function run(): void
    {
        $categories = [];
        foreach ([
            ['name' => 'ملابس بناتي', 'slug' => 'demo-girls'],
            ['name' => 'ملابس ولادي', 'slug' => 'demo-boys'],
            ['name' => 'ملابس بيبي', 'slug' => 'demo-baby'],
            ['name' => 'إكسسوارات أطفال', 'slug' => 'demo-accessories'],
        ] as $item) {
            $categories[$item['slug']] = Category::updateOrCreate(
                ['slug' => $item['slug']],
                ['name' => $item['name'], 'is_active' => true, 'sort_order' => count($categories) + 1]
            );
        }

        $brand = Brand::updateOrCreate(
            ['slug' => 'matrahak-demo'],
            ['name' => 'مطرحك - بيانات تجريبية', 'is_active' => true]
        );

        $size = ProductAttribute::updateOrCreate(
            ['slug' => 'demo-size'],
            ['name' => 'المقاس', 'display_type' => 'text', 'is_filterable' => true, 'sort_order' => 1]
        );

        $color = ProductAttribute::updateOrCreate(
            ['slug' => 'demo-color'],
            ['name' => 'اللون', 'display_type' => 'color', 'is_filterable' => true, 'sort_order' => 2]
        );

        $sizes = [];
        foreach (['2-3 سنوات', '4-5 سنوات', '6-7 سنوات', '8-9 سنوات'] as $index => $label) {
            $sizes[$label] = AttributeValue::updateOrCreate(
                ['attribute_id' => $size->id, 'value' => $label],
                ['sort_order' => $index + 1]
            );
        }

        $colors = [];
        foreach ([
            ['value' => 'أوف وايت', 'code' => '#F3EFE5'],
            ['value' => 'وردي', 'code' => '#E9A7B6'],
            ['value' => 'أزرق', 'code' => '#8DB6D9'],
            ['value' => 'زيتي', 'code' => '#879477'],
        ] as $index => $item) {
            $colors[$item['value']] = AttributeValue::updateOrCreate(
                ['attribute_id' => $color->id, 'value' => $item['value']],
                ['value_code' => $item['code'], 'sort_order' => $index + 1]
            );
        }

        // Public Unsplash images used only as temporary visual placeholders.
        $images = [
            'baby-flatlay' => 'https://images.unsplash.com/photo-1777397660834-67c6d0eabe15?auto=format&fit=crop&w=1200&q=80',
            'kids-outfit' => 'https://images.unsplash.com/photo-1725147874938-7904e3362841?auto=format&fit=crop&w=1200&q=80',
            'kids-store' => 'https://images.unsplash.com/photo-1670014541811-9b0ec280ed60?auto=format&fit=crop&w=1200&q=80',
        ];

        $products = [
            [
                'name' => 'طقم صيفي قطعتين',
                'slug' => 'demo-summer-two-piece-set',
                'category' => 'demo-girls',
                'description' => 'طقم صيفي تجريبي بخامة قطنية ناعمة وتصميم مريح للحركة اليومية.',
                'price' => 32500,
                'image' => 'baby-flatlay',
                'color' => 'أوف وايت',
                'featured' => true,
            ],
            [
                'name' => 'فستان أطفال كاجوال',
                'slug' => 'demo-casual-kids-dress',
                'category' => 'demo-girls',
                'description' => 'فستان تجريبي مناسب للخروجات اليومية بألوان هادئة.',
                'price' => 39500,
                'image' => 'baby-flatlay',
                'color' => 'وردي',
                'featured' => true,
            ],
            [
                'name' => 'طقم تيشيرت وبنطلون',
                'slug' => 'demo-tshirt-trousers-set',
                'category' => 'demo-boys',
                'description' => 'طقم يومي تجريبي يجمع بين الراحة وسهولة التنسيق.',
                'price' => 35000,
                'image' => 'kids-outfit',
                'color' => 'أزرق',
                'featured' => true,
            ],
            [
                'name' => 'سالوبيت بيبي',
                'slug' => 'demo-baby-romper',
                'category' => 'demo-baby',
                'description' => 'سالوبيت تجريبي ناعم للصغار، مناسب للعرض الأولي للمتجر.',
                'price' => 27500,
                'image' => 'baby-flatlay',
                'color' => 'أوف وايت',
                'featured' => false,
            ],
            [
                'name' => 'جاكيت خفيف للأطفال',
                'slug' => 'demo-light-kids-jacket',
                'category' => 'demo-boys',
                'description' => 'جاكيت تجريبي خفيف للجو المعتدل وطبقات الملابس.',
                'price' => 47500,
                'image' => 'kids-store',
                'color' => 'زيتي',
                'featured' => false,
            ],
            [
                'name' => 'طقم بيبي مريح',
                'slug' => 'demo-comfort-baby-set',
                'category' => 'demo-baby',
                'description' => 'طقم بيبي تجريبي بتصميم بسيط وعملي.',
                'price' => 29900,
                'image' => 'baby-flatlay',
                'color' => 'وردي',
                'featured' => false,
            ],
        ];

        foreach ($products as $item) {
            $product = Product::updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'category_id' => $categories[$item['category']]->id,
                    'brand_id' => $brand->id,
                    'name' => $item['name'],
                    'short_description' => 'منتج تجريبي لعرض تصميم المتجر فقط',
                    'description' => $item['description'],
                    'status' => 'published',
                    'is_featured' => $item['featured'],
                    'is_demo' => true,
                ]
            );

            ProductImage::updateOrCreate(
                ['product_id' => $product->id, 'is_primary' => true],
                [
                    'path' => $images[$item['image']],
                    'alt_text' => $item['name'].' - صورة تجريبية',
                    'sort_order' => 1,
                ]
            );

            foreach (['2-3 سنوات', '4-5 سنوات'] as $sizeIndex => $sizeLabel) {
                $sku = 'DEMO-'.Str::upper(Str::slug($item['slug'])).'-'.($sizeIndex + 1);
                $variant = ProductVariant::firstOrCreate(
                    ['sku' => $sku],
                    [
                        'product_id' => $product->id,
                        'price_piastres' => $item['price'],
                        'stock_quantity' => 8,
                        'low_stock_threshold' => 2,
                        'is_active' => true,
                    ]
                );

                $variant->attributeValues()->syncWithoutDetaching([
                    $sizes[$sizeLabel]->id,
                    $colors[$item['color']]->id,
                ]);

                if ($variant->wasRecentlyCreated) {
                    InventoryMovement::create([
                        'product_variant_id' => $variant->id,
                        'quantity_change' => 8,
                        'reason' => 'initial_demo_stock',
                        'reference_type' => 'demo_seeder',
                        'reference_id' => $product->id,
                        'note' => 'رصيد افتتاحي تجريبي - ليس مخزونًا حقيقيًا',
                    ]);
                }
            }
        }
    }
}
