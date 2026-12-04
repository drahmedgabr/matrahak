<?php

namespace Tests\\Feature;

use App\\Models\\Category;
use App\\Models\\Coupon;
use App\\Models\\Order;
use App\\Models\\Product;
use App\\Models\\ProductVariant;
use App\\Models\\ShippingZone;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class CheckoutIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_checkout_with_same_key_returns_the_original_order_without_reserving_stock_twice(): void
    {
        [$variant, $zone, $coupon] = $this->fixtures();
        $payload = $this->payload($variant->id, $zone->id);
        $key = 'a2f9f6b0-4a31-4f43-8c50-8e7a3e6d9b11';

        $first = $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/orders', $payload)
            ->assertCreated();

        $second = $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/orders', $payload)
            ->assertOk();

        $this->assertSame(
            $first->json('data.order_number'),
            $second->json('data.order_number'),
        );
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(3, $variant->fresh()->stock_quantity);
        $this->assertSame(1, $coupon->fresh()->usage_count);
    }

    public function test_reusing_checkout_key_with_different_payload_is_rejected(): void
    {
        [$variant, $zone] = $this->fixtures();
        $key = 'd3d5c6b1-8f70-4f2d-ae61-2b91c0d7e4a8';

        $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/orders', $this->payload($variant->id, $zone->id))
            ->assertCreated();

        $changedPayload = $this->payload($variant->id, $zone->id);
        $changedPayload['customer']['phone'] = '01111111111';

        $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/orders', $changedPayload)
            ->assertStatus(409);

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(3, $variant->fresh()->stock_quantity);
    }

    public function test_checkout_requires_a_valid_idempotency_key(): void
    {
        [$variant, $zone] = $this->fixtures();

        $this->postJson('/api/v1/orders', $this->payload($variant->id, $zone->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->withHeader('Idempotency-Key', 'not-a-uuid')
            ->postJson('/api/v1/orders', $this->payload($variant->id, $zone->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertSame(5, $variant->fresh()->stock_quantity);
        $this->assertSame(0, Order::query()->count());
    }

    private function fixtures(): array
    {
        $category = Category::query()->create([
            'name' => 'Girls', 'slug' => 'girls-idempotency-test', 'is_active' => true,
        ]);
        $product = Product::query()->create([
            'category_id' => $category->id, 'name' => 'Cotton Set',
            'slug' => 'cotton-set-idempotency-test', 'status' => 'published', 'is_demo' => false,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id, 'sku' => 'IDEMPOTENCY-'.uniqid(),
            'price_piastres' => 10000, 'stock_quantity' => 5, 'is_active' => true,
        ]);
        $zone = ShippingZone::query()->create([
            'governorate' => 'الغربية', 'area' => 'المحلة الكبرى',
            'fee_piastres' => 2000, 'estimated_days' => 2, 'is_active' => true,
        ]);
        $coupon = Coupon::query()->create([
            'code' => 'IDEMP10', 'type' => 'percentage', 'value' => 10,
            'minimum_subtotal_piastres' => 0, 'usage_limit' => 5,
            'usage_count' => 0, 'is_active' => true,
        ]);

        return [$variant, $zone, $coupon];
    }

    private function payload(int $variantId, int $zoneId): array
    {
        return [
            'customer' => ['name' => 'Test Customer', 'phone' => '01000000000', 'address' => 'Test street'],
            'shipping_zone_id' => $zoneId,
            'coupon_code' => 'IDEMP10',
            'items' => [['variant_id' => $variantId, 'quantity' => 2]],
        ];
    }
}
