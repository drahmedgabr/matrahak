<?php

namespace Tests\Feature;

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
