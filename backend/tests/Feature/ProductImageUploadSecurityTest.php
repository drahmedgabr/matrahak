<?php

namespace Tests\\Feature;

use App\\Models\\Category;
use App\\Models\\Product;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Http\\UploadedFile;
use Tests\\TestCase;

class ProductImageUploadSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_upload_product_images(): void
    {
        [$product] = $this->productFixture();

        $this->postJson('/admin-api/products/'.$product->id.'/images', [
            'image' => UploadedFile::fake()->create('payload.jpg', 10, 'image/jpeg'),
        ])->assertUnauthorized();
    }

    public function test_customer_cannot_upload_product_images(): void
    {
        [$product] = $this->productFixture();
        $customer = $this->user('upload-customer@example.test', 'customer');

        $this->actingAs($customer)
            ->postJson('/admin-api/products/'.$product->id.'/images', [
                'image' => UploadedFile::fake()->create('payload.jpg', 10, 'image/jpeg'),
            ])
            ->assertForbidden();
    }

    public function test_catalog_admin_cannot_upload_a_non_image_disguised_as_jpg(): void
    {
        [$product] = $this->productFixture();
        $admin = $this->user('upload-admin@example.test', 'super_admin');

        $this->actingAs($admin)
            ->postJson('/admin-api/products/'.$product->id.'/images', [
                'image' => UploadedFile::fake()->create('payload.jpg', 10, 'text/plain'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->assertDatabaseCount('product_images', 0);
    }

    private function productFixture(): array
    {
        $category = Category::query()->create([
            'name' => 'Upload Security',
            'slug' => 'upload-security-category',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Upload Security Product',
            'slug' => 'upload-security-product',
            'status' => 'published',
            'is_demo' => false,
        ]);

        return [$product];
    }

    private function user(string $email, string $role): User
    {
        return User::query()->create([
            'name' => 'Upload Test User',
            'email' => $email,
            'password' => 'a-strong-test-password',
            'role' => $role,
            'is_active' => true,
        ]);
    }
}
