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
            $response = $this->getJson($uri)->assertOk();
            $cacheControl = (string) $response->headers->get('Cache-Control');

            $this->assertStringContainsString('no-store', $cacheControl);
            $this->assertStringContainsString('private', $cacheControl);
            $response->assertHeader('Pragma', 'no-cache')->assertHeader('Expires', '0');
        }
    }

    public function test_public_catalog_response_is_not_forced_into_private_no_store_policy(): void
    {
        $response = $this->getJson('/api/v1/health')->assertOk();

        $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
