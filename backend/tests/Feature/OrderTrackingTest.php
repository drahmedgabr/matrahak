<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_track_order_using_order_number_and_phone(): void
    {
        $order = Order::query()->create([
            'order_number' => 'MH-TRACK12345',
            'customer_name' => 'Test Customer',
            'phone' => '01000000000',
            'city' => 'الغربية',
            'shipping_governorate' => 'الغربية',
            'shipping_area' => 'المحلة الكبرى',
            'address' => 'Private customer address',
            'customer_notes' => 'Private note',
            'subtotal_piastres' => 10000,
            'shipping_piastres' => 2500,
            'total_piastres' => 12500,
            'status' => 'confirmed',
        ]);
        $order->items()->create([
            'product_name' => 'Cotton Set',
            'variant_sku' => 'COTTON-01',
            'variant_attributes' => [['attribute' => 'Size', 'value' => '4Y']],
            'quantity' => 1,
            'unit_price_piastres' => 10000,
            'line_total_piastres' => 10000,
        ]);
        $order->statusHistories()->create([
            'from_status' => null,
            'to_status' => 'pending_confirmation',
            'note' => 'Internal note must not be public',
        ]);
        $order->statusHistories()->create([
            'from_status' => 'pending_confirmation',
            'to_status' => 'confirmed',
            'note' => 'Internal admin note must not be public',
        ]);

        $this->postJson('/api/v1/orders/track', [
            'order_number' => 'mh-track12345',
            'phone' => '01000000000',
        ])->assertOk()
            ->assertJsonPath('data.order_number', 'MH-TRACK12345')
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.shipping_area', 'المحلة الكبرى')
            ->assertJsonPath('data.total_piastres', 12500)
            ->assertJsonMissingPath('data.address')
            ->assertJsonMissingPath('data.customer_notes')
            ->assertJsonMissingPath('data.status_history.0.note');
    }

    public function test_order_tracking_does_not_disclose_order_for_wrong_phone(): void
    {
        Order::query()->create([
            'order_number' => 'MH-TRACK54321',
            'customer_name' => 'Test Customer',
            'phone' => '01000000000',
            'city' => 'الغربية',
            'address' => 'Private customer address',
            'subtotal_piastres' => 10000,
            'shipping_piastres' => 0,
            'total_piastres' => 10000,
            'status' => 'pending_confirmation',
        ]);

        $this->postJson('/api/v1/orders/track', [
            'order_number' => 'MH-TRACK54321',
            'phone' => '01000000001',
        ])->assertNotFound()
            ->assertJsonMissingPath('data.order_number');
    }
}
