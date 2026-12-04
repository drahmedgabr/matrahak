<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicEndpointRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_tracking_is_limited_after_five_attempts_per_minute(): void
    {
        $payload = [
            'order_number' => 'MH-NOTFOUND123',
            'phone' => '01000000000',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/orders/track', $payload)->assertNotFound();
        }

        $this->postJson('/api/v1/orders/track', $payload)->assertTooManyRequests();
    }

    public function test_customer_login_is_limited_after_five_attempts_per_minute(): void
    {
        $payload = [
            'email' => 'unknown-customer@example.test',
            'password' => 'an-incorrect-password',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/account-api/login', $payload)->assertUnprocessable();
        }

        $this->postJson('/account-api/login', $payload)->assertTooManyRequests();
    }

    public function test_password_reset_requests_are_limited_after_three_attempts_per_minute(): void
    {
        $payload = ['email' => 'unknown-customer@example.test'];

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/account-api/password/forgot', $payload)->assertOk();
        }

        $this->postJson('/account-api/password/forgot', $payload)->assertTooManyRequests();
    }
}
