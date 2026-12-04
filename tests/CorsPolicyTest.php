<?php

namespace Tests;

use App\Support\CorsOrigins;

/**
 * Milestone 6: api/* uses an explicit CORS allow-list instead of Laravel's default '*'.
 */
class CorsPolicyTest extends TestCase
{
    private function preflight(string $uri, string $origin)
    {
        return $this->call('OPTIONS', $uri, [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
    }

    public function test_preflight_from_allowed_origin_echoes_origin(): void
    {
        $response = $this->preflight('/api/v1/topic/getAll', 'https://canonizer.com');
        $response->assertHeader('Access-Control-Allow-Origin', 'https://canonizer.com');
        $response->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    public function test_preflight_from_disallowed_origin_gets_no_allow_origin(): void
    {
        $this->preflight('/api/v1/topic/getAll', 'https://evil.example')
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_specific_origin_is_allowed(): void
    {
        config(['cors.allowed_origins' => CorsOrigins::parse('http://localhost:4000,https://canonizer.com', ' https://staging.example ,')]);
        $this->preflight('/api/v1/topic/getAll', 'https://staging.example')
            ->assertHeader('Access-Control-Allow-Origin', 'https://staging.example');
    }

    public function test_parse_trims_dedupes_and_defaults(): void
    {
        $this->assertSame(['https://a.example', 'https://b.example'], CorsOrigins::parse(' https://a.example,,https://b.example', 'https://a.example'));
        $this->assertSame(CorsOrigins::DEFAULT, CorsOrigins::parse(null, null));
        $this->assertSame(CorsOrigins::DEFAULT, CorsOrigins::parse('', ' '));
    }

    public function test_default_allow_list_matches_env_example_origins(): void
    {
        $this->assertContains('http://localhost:4000', CorsOrigins::DEFAULT);
        $this->assertContains('https://canonizer.com', CorsOrigins::DEFAULT);
        preg_match('/^ACCESS_CONTROL_ALLOW_ORIGIN=(.*)$/m', file_get_contents(base_path('.env.example')), $m);
        foreach (CorsOrigins::parse($m[1] ?? '', null) as $origin) {
            $this->assertContains($origin, CorsOrigins::DEFAULT);
        }
    }

    public function test_cors_config_keeps_credentials_off(): void
    {
        $this->assertSame(['api/*'], config('cors.paths'));
        $this->assertFalse(config('cors.supports_credentials'));
        $this->assertSame(86400, config('cors.max_age'));
    }

    public function test_non_api_path_gets_no_cors_headers(): void
    {
        $this->preflight('/up', 'https://canonizer.com')->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
