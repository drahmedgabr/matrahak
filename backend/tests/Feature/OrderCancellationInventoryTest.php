<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderCancellationInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancelling_order_restores_reserved_stock_and_coupon_usage_once(): void
    {
        $category = Category::query()->create([
            'name' => 'Kids', 'slug' => 'kids-cancel-test', 'is_active' => true,
        ]);
        $product = Product::query()->create([
            'category_id' => $category->id, 'name' => 'Test Set',
            'slug' => 'test-set-cancel-test', 'status' => 'published', 'is_demo' => false,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id, 'sku' => 'CANCEL-TEST-'.uniqid(),
            'price_piastres' => 10000, 'stock_quantity' => 5, 'is_active' => true,
        ]);
        $zone = ShippingZone::query()->create([
            'governorate' => 'الغربية', 'area' => 'المحلة الكبرى',
            'fee_piastres' => 2000, 'estimated_days' => 2, 'is_active' => true,
        ]);
        $coupon = Coupon::query()->create([
            'code' => 'CANCEL10', 'type' => 'percentage', 'value' => 10,
            'minimum_subtotal_piastres' => 0, 'usage_limit' => 1,
            'usage_count' => 0, 'is_active' => true,
        ]);

        $response = $this->withHeader('Idempotency-Key', '6db7e4e1-3d7c-4b5e-9a0e-000000000001')
            ->postJson('/api/v1/orders', [
            'customer' => ['name' => 'Test Customer', 'phone' => '01000000000', 'address' => 'Test street'],
            'shipping_zone_id' => $zone->id,
            'coupon_code' => $coupon->code,
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ])->assertCreated();

        $order = Order::query()->firstOrFail();
        $this->assertSame(3, $variant->fresh()->stock_quantity);
        $this->assertSame(1, $coupon->fresh()->usage_count);

        $admin = User::query()->create([
            'name' => 'Store Admin',
            'email' => 'cancel-order-admin@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->patchJson('/admin-api/orders/'.$order->id.'/status', ['status' => 'cancelled'])
            ->assertOk();

        $this->assertSame(5, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $coupon->fresh()->usage_count);
        $this->assertSame(1, InventoryMovement::query()
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('reason', 'order_cancelled')
            ->count());

        $this->patchJson('/admin-api/orders/'.$order->id.'/status', ['status' => 'cancelled'])
            ->assertOk();

        $this->assertSame(5, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $coupon->fresh()->usage_count);
        $this->assertSame(1, InventoryMovement::query()
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('reason', 'order_cancelled')
            ->count());
    }
}
