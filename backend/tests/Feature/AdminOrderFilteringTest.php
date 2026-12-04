<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminOrderFilteringTest extends TestCase
{
    use RefreshDatabase;

    public function test_date_filters_include_the_full_selected_days_and_exclude_adjacent_days(): void
    {
        $manager = User::query()->create([
            'name' => 'Order Manager',
            'email' => 'date-filter-manager@example.test',
            'password' => 'a-strong-test-password',
            'role' => 'order_manager',
            'is_active' => true,
        ]);

        $this->createOrder('MH-BEFORE-DATE', '2026-11-13 23:59:59');
        $this->createOrder('MH-START-OF-DAY', '2026-11-14 00:00:00');
        $this->createOrder('MH-END-OF-DAY', '2026-11-14 23:59:59');
        $this->createOrder('MH-AFTER-DATE', '2026-11-15 00:00:00');

        $this->actingAs($manager)
            ->getJson('/admin-api/orders?from=2026-11-14&to=2026-11-14')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['order_number' => 'MH-START-OF-DAY'])
            ->assertJsonFragment(['order_number' => 'MH-END-OF-DAY'])
            ->assertJsonMissing(['order_number' => 'MH-BEFORE-DATE'])
            ->assertJsonMissing(['order_number' => 'MH-AFTER-DATE']);
    }

    private function createOrder(string $number, string $createdAt): Order
    {
        $timestamp = Carbon::parse($createdAt);

        $order = Order::query()->create([
            'order_number' => $number,
            'customer_name' => 'Test Customer',
            'phone' => '01000000000',
            'city' => 'الغربية',
            'address' => 'Test street',
            'subtotal_piastres' => 10000,
            'shipping_piastres' => 2000,
            'total_piastres' => 12000,
            'status' => 'pending_confirmation',
            'payment_method' => 'cash_on_delivery',
        ]);

        $order->forceFill(['created_at' => $timestamp])->saveQuietly();

        return $order;
    }
}
