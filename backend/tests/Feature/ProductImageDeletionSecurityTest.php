<?php

namespace Tests\\Feature;

use App\\Models\\Category;
use App\\Models\\Product;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class ProductImageDeletionSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_image_url_path_traversal_cannot_delete_public_entrypoint(): void
    {
        $admin = User::query()->create([
            'name' => 'Catalog Admin',
            'email' => 'image-security@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $category = Category::query()->create([
            'name' => 'Test Category',
            'slug' => 'image-security-category',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Test Product',
            'slug' => 'image-security-product',
            'status' => 'published',
            'is_demo' => false,
        ]);

        $image = $product->images()->create([
            'path' => 'https://example.test/uploads/products/../../index.php',
            'alt_text' => 'Untrusted path',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $entrypoint = public_path('index.php');
        $this->assertFileExists($entrypoint);
        $originalContents = file_get_contents($entrypoint);

        try {
            $this->actingAs($admin)
                ->deleteJson('/admin-api/products/'.$product->id.'/images/'.$image->id)
                ->assertOk();

            $this->assertFileExists(
                $entrypoint,
                'Deleting an image with a traversal path must not remove the Laravel public entrypoint.'
            );
        } finally {
            if (! is_file($entrypoint) && is_string($originalContents)) {
                file_put_contents($entrypoint, $originalContents);
            }
        }
    }
}
