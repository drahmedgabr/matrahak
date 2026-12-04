<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerOrderHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_claim_guest_order_using_order_number_and_checkout_phone(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = Order::query()->create([
            'order_number' => 'MH-CLAIM1234',
            'customer_name' => 'Test Customer',
            'phone' => '01012345678',
            'city' => 'Gharbia',
            'address' => 'Test address',
            'subtotal_piastres' => 10000,
            'shipping_piastres' => 2000,
            'total_piastres' => 12000,
            'status' => 'pending_confirmation',
            'payment_method' => 'cash_on_delivery',
        ]);

        $this->actingAs($customer)->postJson('/account-api/orders/claim', [
            'order_number' => $order->order_number,
            'phone' => $order->phone,
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => $customer->id]);
        $this->actingAs($customer)->getJson('/account-api/orders')
            ->assertOk()->assertJsonPath('data.0.order_number', $order->order_number);
    }

    public function test_customer_cannot_claim_an_order_with_wrong_phone_or_view_another_customers_order(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = Order::query()->create([
            'order_number' => 'MH-PRIVATE123',
            'user_id' => $owner->id,
            'customer_name' => 'Owner',
            'phone' => '01012345678',
            'city' => 'Gharbia',
            'address' => 'Private address',
            'subtotal_piastres' => 10000,
            'shipping_piastres' => 0,
            'total_piastres' => 10000,
            'status' => 'pending_confirmation',
            'payment_method' => 'cash_on_delivery',
        ]);

        $this->actingAs($other)->postJson('/account-api/orders/claim', [
            'order_number' => $order->order_number,
            'phone' => '01000000000',
        ])->assertUnprocessable();

        $this->actingAs($other)->getJson('/account-api/orders/'.$order->order_number)->assertNotFound();
    }
}
