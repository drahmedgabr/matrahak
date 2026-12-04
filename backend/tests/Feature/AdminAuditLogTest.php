<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_admin_mutations_are_audited_with_subject_and_actor(): void
    {
        $admin = User::query()->create([
            'name' => 'Product Manager',
            'email' => 'audit-product-manager@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'product_manager',
            'is_active' => true,
        ]);
        $brand = Brand::query()->create([
            'name' => 'Before Update',
            'slug' => 'before-audit-update',
        ]);

        $this->actingAs($admin)
            ->patchJson('/admin-api/brands/'.$brand->id, ['name' => 'After Update'])
            ->assertOk();

        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'PATCH',
            'route_uri' => 'admin-api/brands/{brand}',
            'subject_type' => Brand::class,
            'subject_id' => (string) $brand->id,
            'response_status' => 200,
        ]);
    }

    public function test_admin_read_requests_are_not_written_to_the_audit_log(): void
    {
        $admin = User::query()->create([
            'name' => 'Product Manager',
            'email' => 'audit-read-manager@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'product_manager',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->getJson('/admin-api/brands')->assertOk();

        $this->assertSame(0, AdminAuditLog::query()->count());
    }

    public function test_forbidden_customer_mutation_is_not_written_as_an_admin_action(): void
    {
        $customer = User::query()->create([
            'name' => 'Customer',
            'email' => 'audit-customer@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'customer',
            'is_active' => true,
        ]);

        $this->actingAs($customer)
            ->postJson('/admin-api/brands', ['name' => 'Forbidden', 'slug' => 'forbidden-audit'])
            ->assertForbidden();

        $this->assertSame(0, AdminAuditLog::query()->count());
    }
}
