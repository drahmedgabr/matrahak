<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShippingCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_checkout_uses_server_shipping_fee_and_preserves_zone_snapshot(): void
    {
        [$variant, $zone] = $this->makeCheckoutFixtures(2000, 15000);

        $response = $this->withHeader('Idempotency-Key', '5db7e4e1-3d7c-4b5e-9a0e-000000000001')
            ->postJson('/api/v1/orders', $this->orderPayload($variant->id, $zone->id));

        $response->assertCreated()
            ->assertJsonPath('data.subtotal_piastres', 10000)
            ->assertJsonPath('data.shipping_piastres', 2000)
            ->assertJsonPath('data.total_piastres', 12000)
            ->assertJsonPath('data.shipping_governorate', 'الغربية')
            ->assertJsonPath('data.shipping_area', 'المحلة الكبرى');

        $order = Order::query()->firstOrFail();
        $this->assertSame($zone->id, $order->shipping_zone_id);
        $this->assertSame(4, $variant->fresh()->stock_quantity);
    }

    public function test_free_shipping_threshold_is_calculated_on_the_server(): void
    {
        [$variant, $zone] = $this->makeCheckoutFixtures(2500, 10000);

        $this->withHeader('Idempotency-Key', '5db7e4e1-3d7c-4b5e-9a0e-000000000002')
            ->postJson('/api/v1/orders', $this->orderPayload($variant->id, $zone->id))
            ->assertCreated()
            ->assertJsonPath('data.shipping_piastres', 0)
            ->assertJsonPath('data.total_piastres', 10000);
    }

    public function test_inactive_shipping_zone_cannot_be_used_for_checkout(): void
    {
        [$variant, $zone] = $this->makeCheckoutFixtures(2000, null);
        $zone->update(['is_active' => false]);

        $this->postJson('/api/v1/orders', $this->orderPayload($variant->id, $zone->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['shipping_zone_id']);
    }

    private function makeCheckoutFixtures(int $fee, ?int $threshold): array
    {
        $category = Category::query()->create([
            'name' => 'Girls',
            'slug' => 'girls-shipping-test',
            'is_active' => true,
        ]);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Cotton Set',
            'slug' => 'cotton-set-shipping-test',
            'status' => 'published',
            'is_demo' => false,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SHIP-TEST-'.uniqid(),
            'price_piastres' => 10000,
            'stock_quantity' => 5,
            'is_active' => true,
        ]);
        $zone = ShippingZone::query()->create([
            'governorate' => 'الغربية',
            'area' => 'المحلة الكبرى',
            'fee_piastres' => $fee,
            'free_shipping_threshold_piastres' => $threshold,
            'estimated_days' => 2,
            'is_active' => true,
        ]);

        return [$variant, $zone];
    }

    private function orderPayload(int $variantId, int $zoneId): array
    {
        return [
            'customer' => [
                'name' => 'Test Customer',
                'phone' => '01000000000',
                'address' => 'Test street, building 1',
            ],
            'shipping_zone_id' => $zoneId,
            'items' => [['variant_id' => $variantId, 'quantity' => 1]],
        ];
    }
}
