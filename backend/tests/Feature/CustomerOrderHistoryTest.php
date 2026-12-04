<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerOrderHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sees_only_orders_associated_with_their_account(): void
    {
        $customer = $this->customer('history@example.test');
        $other = $this->customer('other-history@example.test');
        $mine = $this->order($customer, 'MH-MINE12345');
        $this->order($other, 'MH-OTHER1234');
        $this->order(null, 'MH-GUEST12345');

        $this->actingAs($customer)->getJson('/account-api/orders')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.order_number', $mine->order_number);
    }

    public function test_customer_can_view_own_order_details_but_not_another_customers_order(): void
    {
        $customer = $this->customer('details@example.test');
        $other = $this->customer('other-details@example.test');
        $mine = $this->order($customer, 'MH-DETAIL123');
        $theirs = $this->order($other, 'MH-PRIVATE123');

        $mine->items()->create([
            'product_name' => 'Cotton Set',
            'variant_sku' => 'COTTON-01',
            'variant_attributes' => [['attribute' => 'المقاس', 'value' => '3 سنوات']],
            'quantity' => 2,
            'unit_price_piastres' => 5000,
            'line_total_piastres' => 10000,
        ]);

        $this->actingAs($customer)->getJson('/account-api/orders/'.$mine->id)
            ->assertOk()
            ->assertJsonPath('data.order_number', $mine->order_number)
            ->assertJsonPath('data.items.0.product_name', 'Cotton Set')
            ->assertJsonMissingPath('data.address')
            ->assertJsonMissingPath('data.phone')
            ->assertJsonMissingPath('data.customer_notes');

        $this->actingAs($customer)->getJson('/account-api/orders/'.$theirs->id)->assertNotFound();
    }

    public function test_guests_and_admins_cannot_access_customer_order_history(): void
    {
        $customer = $this->customer('guest-guard@example.test');
        $order = $this->order($customer, 'MH-GUARD12345');
        $this->getJson('/account-api/orders')->assertUnauthorized();

        $admin = User::query()->create([
            'name' => 'History Admin',
            'email' => 'history-admin@example.test',
            'password' => 'a-very-strong-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->getJson('/account-api/orders')->assertForbidden();
        $this->actingAs($admin)->getJson('/account-api/orders/'.$order->id)->assertForbidden();
    }

    private function customer(string $email): User
    {
        return User::query()->create([
            'name' => 'History Customer',
            'email' => $email,
            'password' => 'a-very-strong-password',
            'role' => 'customer',
            'is_active' => true,
        ]);
    }

    private function order(?User $customer, string $number): Order
    {
        return Order::query()->create([
            'user_id' => $customer?->id,
            'order_number' => $number,
            'customer_name' => 'Test Customer',
            'phone' => '01000000000',
            'city' => 'الغربية',
            'shipping_governorate' => 'الغربية',
            'shipping_area' => 'المحلة الكبرى',
            'address' => 'Private address',
            'customer_notes' => 'Private notes',
            'subtotal_piastres' => 10000,
            'shipping_piastres' => 2000,
            'discount_piastres' => 500,
            'total_piastres' => 11500,
            'status' => 'confirmed',
        ]);
    }
}
