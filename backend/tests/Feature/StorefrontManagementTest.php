<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_save_public_store_settings(): void
    {
        $admin = $this->admin('super_admin');

        $this->actingAs($admin)->putJson('/admin-api/storefront/settings', [
            'settings' => [
                'store_name' => 'مطرحك',
                'contact_phone' => '01000000000',
                'announcement_text' => 'شحن لكل المحافظات',
            ],
        ])->assertOk()->assertJsonPath('data.store_name', 'مطرحك');

        $this->assertDatabaseHas('store_settings', [
            'key' => 'announcement_text',
            'value' => 'شحن لكل المحافظات',
            'is_public' => true,
        ]);
    }

    public function test_super_admin_can_create_and_publish_banner(): void
    {
        $admin = $this->admin('super_admin');

        $this->actingAs($admin)->postJson('/admin-api/storefront/banners', [
            'title' => 'مجموعة الصيف',
            'subtitle' => 'ألوان مبهجة للصيف',
            'image_url' => 'https://example.test/summer.webp',
            'cta_label' => 'تسوقي الآن',
            'cta_url' => '/shop',
        ])->assertCreated()->assertJsonPath('data.title', 'مجموعة الصيف');

        $this->getJson('/api/v1/storefront')
            ->assertOk()
            ->assertJsonPath('data.banners.0.title', 'مجموعة الصيف');
    }

    public function test_banner_rejects_protocol_relative_and_insecure_links(): void
    {
        $admin = $this->admin('super_admin');

        $this->actingAs($admin)->postJson('/admin-api/storefront/banners', [
            'title' => 'Unsafe banner',
            'image_url' => 'http://example.test/banner.webp',
            'cta_url' => '//external.example/redirect',
        ])->assertUnprocessable()->assertJsonValidationErrors(['image_url']);

        $this->postJson('/admin-api/storefront/banners', [
            'title' => 'Unsafe CTA',
            'image_url' => 'https://example.test/banner.webp',
            'cta_url' => '//external.example/redirect',
        ])->assertUnprocessable()->assertJsonValidationErrors(['url']);
    }

    public function test_inactive_and_future_banners_are_not_public(): void
    {
        Banner::query()->create([
            'title' => 'Hidden', 'image_url' => 'https://example.test/hidden.webp',
            'is_active' => false,
        ]);
        Banner::query()->create([
            'title' => 'Future', 'image_url' => 'https://example.test/future.webp',
            'is_active' => true, 'starts_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/storefront')->assertOk()->assertJsonPath('data.banners', []);
    }

    public function test_only_super_admin_can_manage_storefront_settings(): void
    {
        $admin = $this->admin('product_manager');

        $this->actingAs($admin)->getJson('/admin-api/storefront/settings')->assertForbidden();
    }

    public function test_public_storefront_does_not_return_private_settings(): void
    {
        StoreSetting::query()->create(['key' => 'private_internal', 'value' => 'secret', 'is_public' => false]);
        StoreSetting::query()->create(['key' => 'store_name', 'value' => 'مطرحك', 'is_public' => true]);

        $this->getJson('/api/v1/storefront')
            ->assertOk()
            ->assertJsonPath('data.settings.store_name', 'مطرحك')
            ->assertJsonMissingPath('data.settings.private_internal');
    }

    private function admin(string $role): User
    {
        return User::query()->create([
            'name' => 'Store Admin',
            'email' => $role.'-storefront@example.test',
            'password' => 'a-strong-test-password',
            'role' => $role,
            'is_active' => true,
        ]);
    }
}
