<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use Illuminate\Support\Facades\Route;

/**
 * Milestone 16: every state-changing route needs auth, unless it is on the documented public list
 * (docs/consolidation-audit.md, "Milestone 16: routes and auth").
 */
class RouteAuthInventoryTest extends TestCase
{
    use DatabaseTransactions;

    private const AUTH = ['auth:api', 'auth.service', 'auth.service.admin', 'admin', 'client'];

    /** URI => reason. Keep in sync with the table in docs/consolidation-audit.md. */
    public const PUBLIC_WRITES = [
        'api/v3/user/login' => 'login',
        'api/v3/register' => 'signup',
        'api/v3/client-token' => 'issues the client token',
        'api/v3/auth/passkey/login-options' => 'passkey login',
        'api/v3/auth/passkey/login-verify' => 'passkey login',
        'api/v1/tree/get' => 'read over POST',
        'api/v1/topic/getAll' => 'read over POST',
        'api/v1/timeline/get' => 'read over POST',
        'api/v3/ads' => 'read over POST',
        'api/v3/images' => 'read over POST',
        'api/v3/gravatar' => 'read over POST',
        'api/v3/meta-tags' => 'read over POST',
        'api/v3/search-filter' => 'read over POST',
        'api/v3/sitemaps' => 'read over POST',
        'api/v3/embedded-code-tracking' => 'public embed counter, must be throttled',
    ];

    public function test_every_state_changing_route_has_auth_or_is_allowlisted(): void
    {
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            if (!array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
                continue;
            }
            $mw = $route->gatherMiddleware();
            if (array_intersect(self::AUTH, $mw) || isset(self::PUBLIC_WRITES[$route->uri()])) {
                continue;
            }
            $missing[] = implode('|', $route->methods()) . ' ' . $route->uri();
        }
        $this->assertSame([], $missing);
    }

    public function test_public_write_that_stores_rows_is_throttled(): void
    {
        $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/api/v3/embedded-code-tracking', 'POST'));
        $throttled = array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'throttle'));
        $this->assertNotEmpty($throttled);
    }
}
