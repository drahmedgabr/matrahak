<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SensitiveResponseCachingTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_and_admin_api_responses_are_not_cacheable(): void
    {
        foreach (['/account-api/csrf', '/admin-api/csrf'] as $uri) {
            $this->getJson($uri)
                ->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private, max-age=0')
                ->assertHeader('Pragma', 'no-cache')
                ->assertHeader('Expires', '0');
        }
    }

    public function test_public_catalog_response_is_not_forced_into_private_no_store_policy(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeaderMissing('Cache-Control');
    }
}
