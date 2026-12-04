<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\ShippingZone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_admin_api(): void
    {
        $this->getJson('/admin-api/me')->assertUnauthorized();
    }

    public function test_super_admin_can_access_dashboard(): void
    {
        $admin = User::query()->create([
            'name' => 'Store Admin',
            'email' => 'admin@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->getJson('/admin-api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.revenue_piastres', 0);
    }

    public function test_product_manager_can_access_catalog_management(): void
    {
        $admin = User::query()->create([
            'name' => 'Product Manager',
            'email' => 'catalog@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'product_manager',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->getJson('/admin-api/categories')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_super_admin_can_create_a_product_and_initial_stock(): void
    {
        $admin = User::query()->create([
            'name' => 'Store Admin',
            'email' => 'catalog-admin@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $category = Category::query()->create([
            'name' => 'Girls',
            'slug' => 'girls-test',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson('/admin-api/products', [
                'category_id' => $category->id,
                'name' => 'Cotton Set',
                'slug' => 'cotton-set-test',
                'status' => 'published',
                'variants' => [[
                    'sku' => 'TEST-COTTON-01',
                    'price_piastres' => 12500,
                    'stock_quantity' => 3,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_demo', false);

        $this->assertDatabaseHas('inventory_movements', [
            'reason' => 'initial_stock',
            'quantity_change' => 3,
        ]);
    }

    public function test_product_manager_can_create_and_manage_brands(): void
    {
        $admin = User::query()->create([
            'name' => 'Product Manager',
            'email' => 'brand-manager@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'product_manager',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson('/admin-api/brands', ['name' => 'Little Star', 'slug' => 'little-star'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Little Star');

        $brand = Brand::query()->where('slug', 'little-star')->firstOrFail();
        $this->patchJson('/admin-api/brands/'.$brand->id, ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_order_manager_cannot_manage_brands(): void
    {
        $admin = User::query()->create([
            'name' => 'Order Manager',
            'email' => 'brand-order@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'order_manager',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->getJson('/admin-api/brands')->assertForbidden();
    }

    public function test_product_manager_can_create_coupon(): void
    {
        $admin = User::query()->create([
            'name' => 'Product Manager',
            'email' => 'coupon-manager@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'product_manager',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson('/admin-api/coupons', [
                'code' => 'save10',
                'type' => 'percentage',
                'value' => 10,
                'minimum_subtotal_piastres' => 5000,
                'usage_limit' => 25,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'SAVE10');

        $this->assertDatabaseHas('coupons', ['code' => 'SAVE10', 'value' => 10]);
    }

    public function test_order_manager_cannot_manage_coupons(): void
    {
        $admin = User::query()->create([
            'name' => 'Order Manager',
            'email' => 'order-coupon@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'order_manager',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->getJson('/admin-api/coupons')->assertForbidden();
    }

    public function test_order_manager_can_manage_shipping_zones(): void
    {
        $admin = User::query()->create([
            'name' => 'Order Manager',
            'email' => 'shipping@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'order_manager',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson('/admin-api/shipping-zones', [
                'governorate' => 'الغربية',
                'area' => 'المحلة الكبرى',
                'fee_piastres' => 3500,
                'estimated_days' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('data.fee_piastres', 3500);
    }

    public function test_product_manager_cannot_access_order_management(): void
    {
        $admin = User::query()->create([
            'name' => 'Product Manager',
            'email' => 'products@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'product_manager',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->getJson('/admin-api/orders')
            ->assertForbidden();
    }
}
