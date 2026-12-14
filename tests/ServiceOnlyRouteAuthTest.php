<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use App\Models\User;
use App\Services\Api\v1\TimelineService;
use App\Services\Api\v1\TreeService;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Build 2 milestone 2: service-only routes no longer accept an ordinary Passport token.
 * Force-live and store routes take only X-Api-Token; rebuild routes also take an admin.
 */
class ServiceOnlyRouteAuthTest extends TestCase
{
    use CleansMongoTestData;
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
        Artisan::spy();
    }

    public static function serviceOnly(): array
    {
        return [
            'commit/change' => ['POST', '/api/v3/canonizer/api/commit/change'],
            'agree-to-change' => ['POST', '/api/v3/canonizer/api/agree-to-change'],
            'tree/store' => ['POST', '/api/v1/tree/store'],
            'remove-sandbox-tree' => ['POST', '/api/v1/tree/remove-sandbox-tree'],
            'timeline/store' => ['POST', '/api/v1/timeline/store'],
        ];
    }

    public static function rebuild(): array
    {
        return [
            'tree/all' => ['GET', '/api/v1/tree/all'],
            'timeline/all' => ['GET', '/api/v1/timeline/all'],
            'adding-specific-topic' => ['GET', '/api/v1/timeline/adding-specific-topic/1/blind_popularity'],
        ];
    }

    public static function all(): array
    {
        return self::serviceOnly() + self::rebuild();
    }

    private function body(): array
    {
        return ['topic_num' => 999999601, 'asofdate' => 1700000000, 'algorithm' => 'blind_popularity'];
    }

    private function actAs(string $type): void
    {
        Passport::actingAs(User::factory()->make(['id' => 1, 'status' => 1, 'type' => $type]));
    }

    #[DataProvider('all')]
    public function test_normal_user_token_is_rejected(string $method, string $uri): void
    {
        $this->actAs('user');
        $this->assertContains($this->json($method, $uri, $this->body())->status(), [401, 403]);
        Artisan::shouldNotHaveReceived('call');
    }

    #[DataProvider('all')]
    public function test_service_token_passes(string $method, string $uri): void
    {
        $status = $this->json($method, $uri, $this->body(), ['X-Api-Token' => 'secret-token'])->status();
        $this->assertNotContains($status, [401, 403]);
    }

    #[DataProvider('rebuild')]
    public function test_admin_passes_rebuild_routes(string $method, string $uri): void
    {
        $this->actAs('admin');
        $this->json($method, $uri)->assertStatus(200);
    }

    #[DataProvider('rebuild')]
    public function test_rebuild_routes_without_credentials_401(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertStatus(401);
    }

    #[DataProvider('serviceOnly')]
    public function test_admin_rejected_on_service_only_routes(string $method, string $uri): void
    {
        $this->actAs('admin');
        $this->json($method, $uri, $this->body())->assertStatus(401);
    }

    public function test_user_commit_and_agree_routes_still_accept_user_token(): void
    {
        $this->actAs('user');
        foreach (['/api/v3/commit/change', '/api/v3/agree-to-change'] as $uri) {
            $this->assertNotSame(401, $this->json('POST', $uri, [])->status(), $uri);
        }
    }
}
