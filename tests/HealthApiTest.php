<?php

namespace Tests;

use DateTimeImmutable;
use Illuminate\Support\Facades\Route;

/**
 * Milestone 11: GET /api/health (port of API UI-UX-Overhaul d2a84366, #1416).
 */
class HealthApiTest extends TestCase
{
    public function test_health_returns_ok_without_auth()
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200);
        $this->assertSame('ok', $response->json('status'));
    }

    public function test_health_returns_exactly_the_four_keys()
    {
        $keys = array_keys($this->getJson('/api/health')->json());
        sort($keys);

        $this->assertSame(['app', 'framework', 'status', 'timestamp'], $keys);
    }

    public function test_health_values()
    {
        $response = $this->getJson('/api/health');

        $this->assertSame(config('app.name'), $response->json('app'));
        $this->assertSame(app()->version(), $response->json('framework'));
    }

    public function test_health_timestamp_is_iso8601()
    {
        $timestamp = $this->getJson('/api/health')->json('timestamp');

        $this->assertInstanceOf(DateTimeImmutable::class, DateTimeImmutable::createFromFormat(DATE_ATOM, $timestamp));
    }

    public function test_health_is_throttled()
    {
        $route = Route::getRoutes()->getByName('api.health');
        $this->assertNotNull($route, 'api.health route is not registered');
        $this->assertContains('throttle:60,1', $route->gatherMiddleware());

        $this->getJson('/api/health')->assertHeader('X-RateLimit-Limit', '60');
    }

    public function test_health_exposes_no_secrets()
    {
        $body = $this->getJson('/api/health')->getContent();

        foreach ([
            config('app.key'),
            config('database.connections.mysql.password'),
            config('database.connections.mysql.host'),
        ] as $secret) {
            if (is_string($secret) && $secret !== '') {
                $this->assertStringNotContainsString($secret, $body);
            }
        }
    }

    public function test_up_route_still_responds()
    {
        $this->get('/up')->assertStatus(200);
    }
}
