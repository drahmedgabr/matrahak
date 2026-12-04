<?php

namespace Tests\Feature;

use Tests\TestCase;

class GuestOrderValidationTest extends TestCase
{
    public function test_guest_order_requires_customer_and_items(): void
    {
        $this->postJson('/api/v1/orders', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'customer.name',
                'customer.phone',
                'shipping_zone_id',
                'customer.address',
                'items',
            ]);
    }
}
