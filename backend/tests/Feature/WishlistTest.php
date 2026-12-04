<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WishlistTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_add_list_and_remove_a_published_product(): void
    {
        $customer = $this->customer();
        $product = $this->product();

        $this->actingAs($customer)->postJson('/account-api/wishlist/'.$product->slug)
            ->assertCreated();
        $this->actingAs($customer)->postJson('/account-api/wishlist/'.$product->slug)
            ->assertCreated();
        $this->assertDatabaseCount('wishlist_items', 1);

        $this->actingAs($customer)->getJson('/account-api/wishlist')
            ->assertOk()->assertJsonPath('data.0.slug', $product->slug);

        $this->actingAs($customer)->deleteJson('/account-api/wishlist/'.$product->slug)
            ->assertOk();
        $this->assertDatabaseCount('wishlist_items', 0);
    }

    public function test_guest_cannot_access_wishlist(): void
    {
        $this->getJson('/account-api/wishlist')->assertUnauthorized();
        $this->postJson('/account-api/wishlist/missing')->assertUnauthorized();
    }

    public function test_admin_cannot_use_customer_wishlist(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'wishlist-admin@example.test',
            'password' => 'a-very-strong-password', 'role' => 'super_admin', 'is_active' => true,
        ]);
        $this->actingAs($admin)->getJson('/account-api/wishlist')->assertForbidden();
    }

    public function test_unpublished_and_demo_products_cannot_be_saved(): void
    {
        $customer = $this->customer();
        $draft = $this->product('draft-item', 'draft', false);
        $demo = $this->product('demo-item', 'published', true);

        $this->actingAs($customer)->postJson('/account-api/wishlist/'.$draft->slug)->assertNotFound();
        $this->actingAs($customer)->postJson('/account-api/wishlist/'.$demo->slug)->assertNotFound();
        $this->assertDatabaseCount('wishlist_items', 0);
    }

    private function customer(): User
    {
        return User::query()->create([
            'name' => 'Wishlist Customer', 'email' => 'wishlist@example.test',
            'password' => 'a-very-strong-password', 'role' => 'customer', 'is_active' => true,
        ]);
    }

    private function product(string $slug = 'wishlist-product', string $status = 'published', bool $demo = false): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'wishlist-category'], [
            'name' => 'ملابس أطفال', 'is_active' => true,
        ]);
        $brand = Brand::query()->firstOrCreate(['slug' => 'wishlist-brand'], [
            'name' => 'مطرحك', 'is_active' => true,
        ]);

        return Product::query()->create([
            'category_id' => $category->id, 'brand_id' => $brand->id,
            'name' => $slug, 'slug' => $slug, 'status' => $status, 'is_demo' => $demo,
        ]);
    }
}
