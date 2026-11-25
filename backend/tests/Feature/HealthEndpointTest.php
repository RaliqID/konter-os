<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    public function test_health_returns_ok_with_version_and_dependency_checks(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(200)
            ->assertExactJsonStructure([
                'status',
                'version',
                'timestamp',
                'checks' => [
                    'database',
                    'redis',
                ],
            ])
            ->assertJson([
                'status' => 'ok',
                'version' => config('app.version'),
                'checks' => [
                    'database' => 'ok',
                    'redis' => 'ok',
                ],
            ]);
    }

    public function test_health_returns_503_without_stack_trace_when_redis_fails(): void
    {
        Redis::shouldReceive('connection->ping')
            ->once()
            ->andThrow(new RuntimeException('Simulated internal redis socket secret'));

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(503)
            ->assertJson([
                'status' => 'degraded',
                'checks' => [
                    'database' => 'ok',
                    'redis' => 'error',
                ],
            ]);

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('Simulated internal redis socket secret', $body);
        $this->assertStringNotContainsString('trace', strtolower($body));
    }

    public function test_health_returns_503_without_stack_trace_when_database_fails(): void
    {
        DB::shouldReceive('connection')
            ->once()
            ->andThrow(new RuntimeException('Simulated SQLSTATE password leak'));

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(503)
            ->assertJson([
                'status' => 'degraded',
                'checks' => [
                    'database' => 'error',
                    'redis' => 'ok',
                ],
            ]);

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('Simulated SQLSTATE password leak', $body);
        $this->assertStringNotContainsString('trace', strtolower($body));
    }
}
