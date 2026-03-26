<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_returns_expected_payload(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'status',
                'service',
                'environment',
                'timestamp',
                'dependencies' => [
                    'database',
                    'cache',
                    'queue',
                    'storage',
                ],
                'checks' => ['live', 'ready'],
            ]);
    }

    public function test_health_liveness_endpoint_returns_ok(): void
    {
        $this->getJson('/api/v1/health/live')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('service', 'api');
    }

    public function test_health_readiness_endpoint_returns_dependency_summary(): void
    {
        $response = $this->getJson('/api/v1/health/ready');

        $response
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('dependencies.database.status', 'ok')
            ->assertJsonPath('dependencies.cache.status', 'ok')
            ->assertJsonPath('dependencies.queue.status', 'ok')
            ->assertJsonPath('dependencies.storage.status', 'ok');
    }

    public function test_api_responses_receive_security_headers(): void
    {
        $this->getJson('/api/v1/health/live')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('Cache-Control', 'no-cache, no-store, private');
    }
}
