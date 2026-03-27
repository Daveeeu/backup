<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class MetaEndpointTest extends TestCase
{
    public function test_meta_endpoint_exposes_foundation_capabilities(): void
    {
        $response = $this->getJson('/api/v1/meta');

        $response
            ->assertOk()
            ->assertJsonPath('platform.tenant_header', config('platform.tenancy.header'))
            ->assertJsonPath('capabilities.outbound_agent', true)
            ->assertJsonPath('capabilities.s3_compatible_storage', true)
            ->assertJsonPath('capabilities.machine_api_tokens', true);
    }
}
