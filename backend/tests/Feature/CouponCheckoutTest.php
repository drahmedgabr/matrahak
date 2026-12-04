<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Events\QueryExecuted;
use Tests\TestCase;

class CouponCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_percentage_coupon_is_calculated_by_server_and_snapshotted_on_order(): void
    {
        [$variant, $zone, $coupon] = $this->fixtures();

        $this->withHeader('Idempotency-Key', '4db7e4e1-3d7c-4b5e-9a0e-000000000001')
            ->postJson('/api/v1/orders', $this->payload($variant->id, $zone->id, $coupon->code))
            ->assertCreated()
            ->assertJsonPath('data.subtotal_piastres', 10000)
            ->assertJsonPath('data.discount_piastres', 1500)
            ->assertJsonPath('data.coupon_code', 'SAVE15')
            ->assertJsonPath('data.shipping_piastres', 2000)
            ->assertJsonPath('data.total_piastres', 10500);

        $order = Order::query()->firstOrFail();
        $this->assertSame($coupon->id, $order->coupon_id);
        $this->assertSame(1500, $order->discount_piastres);
        $this->assertSame(1, $coupon->fresh()->usage_count);
    }

    public function test_coupon_preview_recalculates_subtotal_from_database_prices(): void
    {
        [$variant, , $coupon] = $this->fixtures();

        $this->postJson('/api/v1/coupons/validate', [
            'code' => 'save15',
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ])->assertOk()
            ->assertJsonPath('data.code', 'SAVE15')
            ->assertJsonPath('data.subtotal_piastres', 20000)
            ->assertJsonPath('data.discount_piastres', 3000);
    }

    public function test_coupon_usage_limit_is_enforced_under_order_transaction(): void
    {
        [$variant, $zone, $coupon] = $this->fixtures(1);

        $this->withHeader('Idempotency-Key', '4db7e4e1-3d7c-4b5e-9a0e-000000000002')
            ->postJson('/api/v1/orders', $this->payload($variant->id, $zone->id, $coupon->code))
            ->assertCreated();

        $this->withHeader('Idempotency-Key', '4db7e4e1-3d7c-4b5e-9a0e-000000000003')
            ->postJson('/api/v1/orders', $this->payload($variant->id, $zone->id, $coupon->code))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['coupon_code']);

        $this->assertSame(1, $coupon->fresh()->usage_count);
        $this->assertSame(4, $variant->fresh()->stock_quantity);
    }

    public function test_expired_or_inactive_coupon_cannot_be_applied(): void
    {
        [$variant, , $coupon] = $this->fixtures();
        $coupon->update(['is_active' => false]);

        $this->postJson('/api/v1/coupons/validate', [
            'code' => $coupon->code,
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['code']);
    }


    public function test_coupon_preview_fetches_multiple_variants_in_one_query(): void
    {
        [$variant, , $coupon] = $this->fixtures();

        $category = Category::query()->create([
            'name' => 'Boys', 'slug' => 'boys-coupon-batch-test', 'is_active' => true,
        ]);
        $product = Product::query()->create([
            'category_id' => $category->id, 'name' => 'Second Set',
            'slug' => 'second-set-coupon-batch-test', 'status' => 'published', 'is_demo' => false,
        ]);
        $secondVariant = ProductVariant::query()->create([
            'product_id' => $product->id, 'sku' => 'COUPON-BATCH-SECOND',
            'price_piastres' => 10000, 'stock_quantity' => 5, 'is_active' => true,
        ]);

        $variantQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$variantQueries): void {
            if (preg_match('/\\bproduct_variants\\b/i', $query->sql) === 1) {
                $variantQueries++;
            }
        });

        $this->postJson('/api/v1/coupons/validate', [
            'code' => $coupon->code,
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
                ['variant_id' => $secondVariant->id, 'quantity' => 1],
            ],
        ])->assertOk()
            ->assertJsonPath('data.subtotal_piastres', 20000)
            ->assertJsonPath('data.discount_piastres', 3000);

        $this->assertSame(1, $variantQueries, 'All cart variants should be fetched in one batched query.');
    }

    private function fixtures(?int $usageLimit = 20): array
    {
        $category = Category::query()->create([
            'name' => 'Girls', 'slug' => 'girls-coupon-test', 'is_active' => true,
        ]);
        $product = Product::query()->create([
            'category_id' => $category->id, 'name' => 'Cotton Set',
            'slug' => 'cotton-set-coupon-test', 'status' => 'published', 'is_demo' => false,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id, 'sku' => 'COUPON-'.uniqid(),
            'price_piastres' => 10000, 'stock_quantity' => 5, 'is_active' => true,
        ]);
        $zone = ShippingZone::query()->create([
            'governorate' => 'الغربية', 'area' => 'المحلة الكبرى',
            'fee_piastres' => 2000, 'estimated_days' => 2, 'is_active' => true,
        ]);
        $coupon = Coupon::query()->create([
            'code' => 'SAVE15', 'type' => 'percentage', 'value' => 15,
            'minimum_subtotal_piastres' => 5000, 'maximum_discount_piastres' => 3000,
            'usage_limit' => $usageLimit, 'usage_count' => 0, 'is_active' => true,
        ]);

        return [$variant, $zone, $coupon];
    }

    private function payload(int $variantId, int $zoneId, string $code): array
    {
        return [
            'customer' => ['name' => 'Test Customer', 'phone' => '01000000000', 'address' => 'Test street'],
            'shipping_zone_id' => $zoneId,
            'coupon_code' => $code,
            'items' => [['variant_id' => $variantId, 'quantity' => 1]],
        ];
    }
}
