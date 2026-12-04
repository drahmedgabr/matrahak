<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use DateTimeInterface;
use Tests\TestCase;

class ProductImageUploadSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('wasabi');
        Storage::disk('wasabi')->buildTemporaryUrlsUsing(
            fn (string $path, DateTimeInterface $expiration): string => 'https://wasabi.test/'.$path.'?expires='.$expiration->getTimestamp()
        );
    }

    public function test_catalog_admin_can_upload_a_private_product_image_and_receive_a_four_hour_url(): void
    {
        [$product] = $this->productFixture();
        $admin = $this->user('upload-valid-admin@example.test', 'super_admin');

        $response = $this->actingAs($admin)
            ->postJson('/admin-api/products/'.$product->id.'/images', [
                'image' => UploadedFile::fake()->image('shirt.jpg')->size(120),
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_primary', true);

        $image = ProductImage::query()->firstOrFail();
        $this->assertSame('wasabi', $image->storage_disk);
        $this->assertStringStartsWith('products/', $image->path);
        Storage::disk('wasabi')->assertExists($image->path);

        parse_str((string) parse_url($response->json('data.url'), PHP_URL_QUERY), $query);
        $expiresAt = (int) ($query['expires'] ?? 0);
        $this->assertGreaterThanOrEqual(now()->addMinutes(239)->timestamp, $expiresAt);
        $this->assertLessThanOrEqual(now()->addMinutes(241)->timestamp, $expiresAt);

        $catalogResponse = $this->getJson('/api/v1/products/'.$product->slug)->assertOk();
        $this->assertStringStartsWith('https://wasabi.test/products/', $catalogResponse->json('data.image_url'));
        $this->assertStringStartsWith('https://wasabi.test/products/', $catalogResponse->json('data.images.0.url'));
    }

    public function test_product_image_upload_accepts_the_five_megabyte_limit(): void
    {
        [$product] = $this->productFixture();
        $admin = $this->user('upload-boundary-admin@example.test', 'super_admin');

        $this->actingAs($admin)
            ->postJson('/admin-api/products/'.$product->id.'/images', [
                'image' => UploadedFile::fake()->image('boundary.jpg')->size(5120),
            ])
            ->assertCreated();

        $this->assertDatabaseCount('product_images', 1);
    }

    public function test_product_image_upload_rejects_files_over_five_megabytes(): void
    {
        [$product] = $this->productFixture();
        $admin = $this->user('upload-size-admin@example.test', 'super_admin');

        $this->actingAs($admin)
            ->postJson('/admin-api/products/'.$product->id.'/images', [
                'image' => UploadedFile::fake()->image('large.jpg')->size(5121),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->assertDatabaseCount('product_images', 0);
        $this->assertSame([], Storage::disk('wasabi')->allFiles('products'));
    }

    public function test_replacing_the_primary_image_keeps_the_previous_image_in_the_gallery(): void
    {
        [$product] = $this->productFixture();
        $admin = $this->user('upload-replace-admin@example.test', 'super_admin');

        $this->actingAs($admin)->postJson('/admin-api/products/'.$product->id.'/images', [
            'image' => UploadedFile::fake()->image('first.jpg'),
        ])->assertCreated();

        $first = ProductImage::query()->firstOrFail();

        $this->actingAs($admin)->postJson('/admin-api/products/'.$product->id.'/images', [
            'image' => UploadedFile::fake()->image('second.jpg'),
            'is_primary' => true,
        ])->assertCreated();

        $this->assertFalse($first->fresh()->is_primary);
        $this->assertSame(2, ProductImage::query()->count());
        $this->assertSame(1, ProductImage::query()->where('is_primary', true)->count());
    }

    public function test_deleting_a_wasabi_primary_image_removes_object_and_promotes_next_image(): void
    {
        [$product] = $this->productFixture();
        $admin = $this->user('upload-delete-admin@example.test', 'super_admin');

        $this->actingAs($admin)->postJson('/admin-api/products/'.$product->id.'/images', [
            'image' => UploadedFile::fake()->image('first.jpg'),
        ])->assertCreated();
        $first = ProductImage::query()->firstOrFail();

        $this->actingAs($admin)->postJson('/admin-api/products/'.$product->id.'/images', [
            'image' => UploadedFile::fake()->image('second.jpg'),
        ])->assertCreated();
        $second = ProductImage::query()->where('id', '!=', $first->id)->firstOrFail();

        $this->actingAs($admin)
            ->deleteJson('/admin-api/products/'.$product->id.'/images/'.$first->id)
            ->assertOk();

        Storage::disk('wasabi')->assertMissing($first->path);
        $this->assertDatabaseMissing('product_images', ['id' => $first->id]);
        $this->assertTrue($second->fresh()->is_primary);
    }

    public function test_failed_wasabi_upload_does_not_create_a_database_record(): void
    {
        [$product] = $this->productFixture();
        $admin = $this->user('upload-failed-admin@example.test', 'super_admin');
        $disk = \\Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::shouldReceive('disk')->once()->with('wasabi')->andReturn($disk);

        $this->actingAs($admin)
            ->postJson('/admin-api/products/'.$product->id.'/images', [
                'image' => UploadedFile::fake()->image('failed.jpg'),
            ])
            ->assertServerError();

        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_failed_wasabi_delete_keeps_the_image_record(): void
    {
        [$product] = $this->productFixture();
        $admin = $this->user('upload-delete-failed-admin@example.test', 'super_admin');
        $image = $product->images()->create([
            'path' => 'products/retained-image.jpg',
            'storage_disk' => 'wasabi',
            'alt_text' => 'Retained image',
            'sort_order' => 0,
            'is_primary' => true,
        ]);
        $disk = \\Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('delete')->once()->with($image->path)->andReturn(false);
        Storage::shouldReceive('disk')->once()->with('wasabi')->andReturn($disk);

        $this->actingAs($admin)
            ->deleteJson('/admin-api/products/'.$product->id.'/images/'.$image->id)
            ->assertServerError();

        $this->assertDatabaseHas('product_images', ['id' => $image->id, 'path' => $image->path]);
    }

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
