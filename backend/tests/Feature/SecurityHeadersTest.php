<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_api_responses_include_baseline_security_headers(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=()');
    }

    public function test_hsts_is_not_sent_for_an_insecure_request(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeaderMissing('Strict-Transport-Security');
    }
}
