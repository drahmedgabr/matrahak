<?php

namespace Tests\\Feature;

use App\\Models\\Category;
use App\\Models\\Order;
use App\\Models\\Product;
use App\\Models\\ProductVariant;
use App\\Models\\ShippingZone;
use Illuminate\\Foundation\\Testing\\DatabaseMigrations;
use Symfony\\Component\\Process\\Process;
use Tests\\TestCase;

class ConcurrentCheckoutTest extends TestCase
{
    use DatabaseMigrations;

    public function test_simultaneous_checkouts_cannot_oversell_the_last_unit_on_mysql(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Concurrent row-lock verification requires MySQL/InnoDB.');
        }

        $category = Category::query()->create([
            'name' => 'Concurrency', 'slug' => 'concurrency-test', 'is_active' => true,
        ]);
        $product = Product::query()->create([
            'category_id' => $category->id, 'name' => 'Last Unit Product',
            'slug' => 'last-unit-product-concurrency-test', 'status' => 'published', 'is_demo' => false,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id, 'sku' => 'CONCURRENCY-LAST-UNIT',
            'price_piastres' => 10000, 'stock_quantity' => 1, 'is_active' => true,
        ]);
        $zone = ShippingZone::query()->create([
            'governorate' => 'الغربية', 'area' => 'المحلة الكبرى',
            'fee_piastres' => 2000, 'estimated_days' => 2, 'is_active' => true,
        ]);

        $barrier = sys_get_temp_dir().'/matrahak-checkout-'.bin2hex(random_bytes(8));
        $worker = base_path('tests/Support/concurrent_checkout_worker.php');
        $payload = [
            'customer' => [
                'name' => 'Concurrent Customer',
                'phone' => '01000000000',
                'address' => 'Concurrency test street',
            ],
            'shipping_zone_id' => $zone->id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ];

        $processes = [
            new Process([PHP_BINARY, $worker, $barrier, '10000000-0000-4000-8000-000000000001', base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))], base_path()),
            new Process([PHP_BINARY, $worker, $barrier, '20000000-0000-4000-8000-000000000002', base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))], base_path()),
        ];

        try {
            foreach ($processes as $process) {
                $process->setTimeout(30);
                $process->start();
            }

            touch($barrier);

            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().' '.$process->getOutput());
                $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
                $results[] = json_decode(end($lines), true, 512, JSON_THROW_ON_ERROR);
            }
        } finally {
            @unlink($barrier);
        }

        $statuses = array_column($results, 'status');
        sort($statuses);

        $this->assertSame([201, 422], $statuses);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(0, $variant->fresh()->stock_quantity);
    }
}
