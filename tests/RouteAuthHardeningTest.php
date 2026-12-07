<?php

namespace Tests;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Milestone 16: old-service callback routes and v1 batch routes need the service token or a Passport token.
 */
class RouteAuthHardeningTest extends TestCase
{
    public static function routes(): array
    {
        return [
            'commit/change' => ['POST', '/api/v3/canonizer/api/commit/change'],
            'agree-to-change' => ['POST', '/api/v3/canonizer/api/agree-to-change'],
            'tree/all' => ['GET', '/api/v1/tree/all'],
            'timeline/all' => ['GET', '/api/v1/timeline/all'],
            'adding-specific-topic' => ['GET', '/api/v1/timeline/adding-specific-topic/1/blind_popularity'],
        ];
    }

    #[DataProvider('routes')]
    public function test_unauthenticated_request_is_rejected(string $method, string $uri): void
    {
        config(['services.canonizer.api_token' => 'secret-token']);
        Artisan::spy();
        $this->json($method, $uri)->assertStatus(401);
        Artisan::shouldNotHaveReceived('call');
    }

    #[DataProvider('routes')]
    public function test_wrong_service_token_is_rejected(string $method, string $uri): void
    {
        config(['services.canonizer.api_token' => 'secret-token']);
        Artisan::spy();
        $this->json($method, $uri, [], ['X-Api-Token' => 'wrong'])->assertStatus(401);
    }

    #[DataProvider('routes')]
    public function test_empty_configured_token_rejects_everything(string $method, string $uri): void
    {
        config(['services.canonizer.api_token' => '']);
        Artisan::spy();
        $this->json($method, $uri, [], ['X-Api-Token' => ''])->assertStatus(401);
    }

    public function test_service_token_is_accepted_on_batch_route(): void
    {
        config(['services.canonizer.api_token' => 'secret-token']);
        Artisan::spy();
        $this->json('GET', '/api/v1/tree/all', [], ['X-Api-Token' => 'secret-token'])->assertStatus(200);
        Artisan::shouldHaveReceived('call')->with('tree:all');
    }

    public function test_client_bypass_flag_is_ignored_outside_testing(): void
    {
        config(['services.passport.bypass_client_credentials' => true]);
        $this->app['env'] = 'production';
        try {
            $this->json('GET', '/api/v3/get-all-namespaces')->assertStatus(403);
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
