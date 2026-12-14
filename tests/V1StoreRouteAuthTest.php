<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Models\User;
use App\Services\Api\v1\TimelineService;
use App\Services\Api\v1\TreeService;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Passport;
use Mockery;

/**
 * Milestone 5 / Build 2 M2: v1 store routes accept only a matching X-Api-Token.
 */
class V1StoreRouteAuthTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerMongoTopic(999999601);
        $tree = Mockery::mock(TreeService::class)->makePartial();
        $tree->shouldReceive('storeTree')->andReturn([]);
        $this->app->instance(TreeService::class, $tree);
        $tl = Mockery::mock(TimelineService::class)->makePartial();
        $tl->shouldReceive('upsertTimeline')->andReturn([]);
        $this->app->instance(TimelineService::class, $tl);
        config(['services.canonizer.api_token' => 'secret-token']);
    }

    public static function routes(): array
    {
        return [
            'tree/store' => ['/api/v1/tree/store'],
            'remove-sandbox-tree' => ['/api/v1/tree/remove-sandbox-tree'],
            'timeline/store' => ['/api/v1/timeline/store'],
        ];
    }

    private function body(): array
    {
        return ['topic_num' => 999999601, 'asofdate' => 1700000000, 'algorithm' => 'blind_popularity'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_no_credentials_401(string $uri): void
    {
        $this->json('POST', $uri, $this->body())->assertStatus(401);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_wrong_token_401(string $uri): void
    {
        $this->withHeaders(['X-Api-Token' => 'nope'])->json('POST', $uri, $this->body())->assertStatus(401);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_empty_config_rejects_any_token(string $uri): void
    {
        config(['services.canonizer.api_token' => '']);
        $this->withHeaders(['X-Api-Token' => ''])->json('POST', $uri, $this->body())->assertStatus(401);
        $this->withHeaders(['X-Api-Token' => 'anything'])->json('POST', $uri, $this->body())->assertStatus(401);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_passport_token_rejected(string $uri): void
    {
        // Build 2 M2: an ordinary user token no longer passes the service-token check.
        Passport::actingAs(User::factory()->make(['id' => 1, 'status' => 1]));
        $this->json('POST', $uri, $this->body())->assertStatus(401);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_correct_token_passes(string $uri): void
    {
        $this->withHeaders(['X-Api-Token' => 'secret-token'])->json('POST', $uri, $this->body());
        $this->assertNotSame(401, $this->withHeaders(['X-Api-Token' => 'secret-token'])->json('POST', $uri, $this->body())->status());
    }

    public function test_regeneration_routes_unchanged(): void
    {
        foreach (['api/v1/tree/all', 'api/v1/timeline/all'] as $uri) {
            $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/' . $uri, 'GET'));
            // Build 2 M2: regeneration routes need the service token or an admin.
            $this->assertSame(['api', 'auth.service.admin'], $route->gatherMiddleware(), $uri);
        }
    }
}
